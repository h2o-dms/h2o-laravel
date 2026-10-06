<?php

namespace App\Contacts;

use App\Models\Contact;
use Illuminate\Support\Facades\Gate;

final class ContactWorkspaceData
{
    public static function forShow(Contact $contact): array
    {
        $dealerId = (int) $contact->dealer_id;
        $history = collect();
        foreach (['sales' => ['app.vehicle-sales.show', 'Sale'], 'jobCards' => ['app.job-cards.show', 'Job card'], 'partSales' => ['app.part-sales.show', 'Parts sale'], 'partPurchases' => ['app.part-purchases.show', 'Parts purchase']] as $relation => [$route, $label]) {
            foreach ($contact->$relation()->where('dealer_id', $dealerId)->orderByDesc('id')->limit(100)->get() as $record) {
                if (Gate::allows('view', $record)) {
                    $history->push(['id' => $label.'-'.$record->id, 'label' => $label.' #'.($record->number ?: $record->id), 'url' => route($route, $record->id), 'status' => $record->status, 'registration' => $record->registration]);
                }
            }
        }
        $sales = $contact->sales()->where('dealer_id', $dealerId)->with([
            'vehicle' => fn ($query) => $query->forDealer($dealerId)->with(['appliedCosts' => fn ($query) => $query->forDealer($dealerId)->where('status', 'active')->where('cost_category_key_snapshot', 'warranty')->orderByDesc('date_applied')]),
            'extra',
        ])->orderByDesc('id')->limit(100)->get();

        return [
            'notes' => $contact->notes()->where('dealer_id', $dealerId)->where('status', 'active')->orderByDesc('id')->paginate(15, ['*'], 'notes_page')->through(fn ($note) => [
                'id' => $note->id, 'content' => $note->content, 'author' => $note->author_name, 'date' => $note->created_at?->toIso8601String(),
            ]),
            'links' => $contact->links()->where('dealer_id', $dealerId)->with('vehicle')->orderByDesc('id')->paginate(15, ['*'], 'links_page')->through(fn ($link) => [
                'id' => $link->id, 'registration' => $link->registration, 'make' => $link->make, 'model' => $link->model, 'trim' => $link->trim, 'vin' => $link->vin,
                'status' => $link->status, 'date' => $link->saved?->toIso8601String(), 'previous_registration' => $link->previous_registration,
                'url' => $link->vehicle && $link->vehicle->belongsToDealer($dealerId) && Gate::allows('view', $link->vehicle) ? route('app.vehicles.show', $link->vehicle_id) : null,
            ]),
            'vehicles' => $sales->filter(fn ($sale) => Gate::allows('view', $sale))->map(fn ($sale) => [
                'id' => $sale->id, 'registration' => $sale->vehicle?->registration, 'description' => trim($sale->vehicle?->make_name.' '.$sale->vehicle?->model_name.' '.$sale->vehicle?->trim),
                'date' => $sale->date?->format('Y-m-d'), 'warranty' => $sale->extra?->warranty_expiry?->format('d/m/Y'), 'url' => route('app.vehicle-sales.show', $sale->id),
                'warranty_costs' => $sale->vehicle?->appliedCosts->map(fn ($cost) => ['description' => $cost->cost_name_snapshot ?: $cost->description_line, 'amount' => $cost->gross_amount, 'date' => $cost->date_applied?->format('d/m/Y')])->all() ?? [],
            ])->values(),
            'history' => $history,
            'can_edit' => Gate::allows('update', $contact), 'can_merge' => Gate::allows('merge', $contact),
            'merged_into' => $contact->merged_into_contact_id ? ['id' => $contact->merged_into_contact_id, 'url' => route('app.contacts.show', $contact->merged_into_contact_id)] : null,
        ];
    }
}
