<?php

namespace App\Http\Controllers\App;

use App\Branding\NavigationIcons;
use App\DealerInfo\DealerAssetStorage;
use App\DealerInfo\DealerWorkshopManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\DealerInfo\UpdateDealerInfoRequest;
use App\Mail\DealerMailSender;
use App\Models\Dealer;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class DealerInfoController extends Controller
{
    public function edit(
        DealerContext $dealerContext,
        DealerAssetStorage $assets,
        DealerWorkshopManager $workshop,
    ): Response {
        $dealer = Dealer::query()->with('subscription.plan')->findOrFail($dealerContext->id());
        Gate::authorize('view', $dealer);

        return Inertia::render('App/DealerInfo/Edit', [
            'dealer_info' => $this->data($dealer, $assets),
            'email_sender' => [
                'address' => config('mail.from.address'),
                'user_name' => request()->user()->name,
            ],
            'action' => route('app.dealer-info.update'),
            'asset_actions' => [
                'icon_store_url' => route('app.dealer-info.icon.store'),
                'icon_delete_url' => route('app.dealer-info.icon.destroy'),
                'logo_store_url' => route('app.dealer-info.logo.store'),
                'logo_delete_url' => route('app.dealer-info.logo.destroy'),
                'invoice_details_store_url' => route('app.dealer-info.invoice-details.store'),
                'invoice_details_delete_url' => route('app.dealer-info.invoice-details.destroy'),
            ],
            'workshop' => [
                'opening_weeks' => $workshop->openingWeeks($dealer),
                'breaks' => $workshop->breaks($dealer),
            ],
            'workshop_actions' => [
                'hours_update_url' => route('app.dealer-info.workshop.hours.update'),
                'breaks_update_url' => route('app.dealer-info.workshop.breaks.update'),
            ],
            'can_manage_system_fields' => request()->user()->isSuperAdmin(),
        ]);
    }

    public function update(UpdateDealerInfoRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $dealer = Dealer::query()->findOrFail($dealerContext->id());
        Gate::authorize('update', $dealer);
        $data = $request->validated();
        $invoice = is_array($dealer->invoice) ? $dealer->invoice : [];
        $quote = is_array($dealer->quote) ? $dealer->quote : [];

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'email_sender_mode' => $data['email_sender_mode'] ?? app(DealerMailSender::class)->mode($dealer),
            'contact_number' => $data['contact_number'],
            'address' => UpdateDealerInfoRequest::legacyAddress($data['address']),
            'multi_address' => collect($data['multi_address'] ?? [])
                ->filter(fn (array $row): bool => collect($row)->contains(fn (mixed $value): bool => filled($value)))
                ->map(fn (array $row): array => [
                    'address line 1' => $row['line_1'] ?? '', 'address line 2' => $row['line_2'] ?? '',
                    'town' => $row['town'] ?? '', 'county' => $row['county'] ?? '',
                    'postcode' => $row['postcode'] ?? '', 'country' => $row['country'] ?? '',
                    'location' => $row['location'] ?? '', 'footer' => $row['footer'] ?? '',
                    'quoteFooter' => $row['quote_footer'] ?? '',
                ])->values()->all(),
            'invoice' => [...$invoice, 'Footer Text' => $data['invoice_footer'] ?? ''],
            'quote' => [...$quote, 'Footer Text' => $data['quote_footer'] ?? ''],
            'price_check' => $data['price_check'],
            'lifts' => $data['lifts'],
            'ready_for_sale' => $request->boolean('ready_for_sale') ? 'yes' : 'no',
            'stock_balance' => $request->boolean('stock_balance') ? 'yes' : 'no',
            'currency' => $data['currency'],
            'parts_depreciation' => $this->partsDepreciation($data['parts_depreciation']),
        ];

        if ($request->user()->isSuperAdmin()) {
            $attributes += [
                'tan' => $data['tan'] ?: null,
                'active_period_start' => $data['active_period_start'] ?: null,
                'active_period_end' => $data['active_period_end'] ?: null,
                'part_sale_tolerance' => abs((int) ($data['part_sale_tolerance'] ?? 0)),
                'tech_profile_data' => $request->boolean('tech_profile_data') ? 'on' : 'off',
            ];
        }

        $dealer->update($attributes);

        return back()->with('status', 'Dealer information updated successfully.');
    }

    /** @return array<string, mixed> */
    private function data(Dealer $dealer, DealerAssetStorage $assets): array
    {
        $address = is_array($dealer->address) ? $dealer->address : [];
        $depreciation = is_array($dealer->parts_depreciation) ? $dealer->parts_depreciation : [];
        $logo = $assets->logo($dealer);
        $invoiceDetails = $assets->invoiceDetails($dealer);

        return [
            'icon_url' => app(NavigationIcons::class)->url($dealer),
            'name' => $dealer->name,
            'email' => $dealer->email,
            'email_sender_mode' => app(DealerMailSender::class)->mode($dealer),
            'contact_number' => $dealer->contact_number,
            'address' => [
                'line_1' => $address['address line 1'] ?? '', 'line_2' => $address['address line 2'] ?? '',
                'town' => $address['town'] ?? '', 'county' => $address['county'] ?? '',
                'postcode' => $address['postcode'] ?? '', 'country' => $address['country'] ?? 'Ireland',
            ],
            'multi_address' => collect(is_array($dealer->multi_address) ? $dealer->multi_address : [])->map(fn (array $row): array => [
                'line_1' => $row['address line 1'] ?? '', 'line_2' => $row['address line 2'] ?? '',
                'town' => $row['town'] ?? '', 'county' => $row['county'] ?? '',
                'postcode' => $row['postcode'] ?? '', 'country' => $row['country'] ?? '',
                'location' => $row['location'] ?? '', 'footer' => $row['footer'] ?? '',
                'quote_footer' => $row['quoteFooter'] ?? '',
            ])->values()->all(),
            'invoice_footer' => $dealer->invoice['Footer Text'] ?? '',
            'quote_footer' => $dealer->quote['Footer Text'] ?? '',
            'logo' => $logo ? [
                'name' => $logo['name'],
                'url' => route('app.dealer-info.logo'),
            ] : null,
            'invoice_details' => $invoiceDetails ? [
                'name' => $invoiceDetails['name'],
                'url' => route('app.dealer-info.invoice-details'),
            ] : null,
            'price_check' => (int) $dealer->price_check,
            'lifts' => (int) $dealer->lifts,
            'ready_for_sale' => $dealer->ready_for_sale === 'yes',
            'stock_balance' => $dealer->stock_balance === 'yes',
            'currency' => $dealer->currency ?: 'EUR',
            'parts_depreciation' => collect(range(1, 4))->map(fn (int $period): array => [
                'days' => $depreciation["Days Period {$period}"] ?? null,
                'percentage' => $depreciation["Percentage Period {$period}"] ?? null,
            ])->all(),
            'tan' => $dealer->tan,
            'active_period_start' => $dealer->active_period_start?->format('Y-m-d'),
            'active_period_end' => $dealer->active_period_end?->format('Y-m-d'),
            'part_sale_tolerance' => (int) $dealer->part_sale_tolerance,
            'tech_profile_data' => $dealer->tech_profile_data === 'on',
            'subscription' => $dealer->subscription ? [
                'status' => $dealer->subscription->status,
                'plan' => $dealer->subscription->plan?->nickname ?: $dealer->subscription->plan?->product,
                'period_end' => $dealer->subscription->period_end?->toIso8601String(),
            ] : null,
        ];
    }

    /** @param array<int, array<string, mixed>> $periods @return array<string, mixed> */
    private function partsDepreciation(array $periods): array
    {
        return collect($periods)->take(4)->values()->flatMap(fn (array $period, int $index): array => [
            'Days Period '.($index + 1) => $period['days'] ?? null,
            'Percentage Period '.($index + 1) => $period['percentage'] ?? null,
        ])->all();
    }
}
