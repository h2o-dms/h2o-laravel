<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\WorkshopHealthChecks;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkshopHealthCheckSettingsController extends Controller
{
    public function __construct(private readonly WorkshopHealthChecks $checks) {}

    public function index(Request $request, DealerContext $context): Response
    {
        $dealer = $this->authorizeDealer($request, $context);

        return $this->settings($dealer, false);
    }

    public function globalIndex(Request $request): Response
    {
        abort_unless($request->user('admin')->hasAdminPermission('dealers.manage'), 403);

        return $this->settings(0, true);
    }

    public function storeItem(Request $request, DealerContext $context, ?int $item = null): RedirectResponse
    {
        return $this->saveItem($request, $this->authorizeDealer($request, $context), $item);
    }

    public function storeGlobalItem(Request $request, ?int $item = null): RedirectResponse
    {
        abort_unless($request->user('admin')->hasAdminPermission('dealers.manage'), 403);

        return $this->saveItem($request, 0, $item);
    }

    public function storeCheck(Request $request, DealerContext $context, ?int $check = null): RedirectResponse
    {
        $dealer = $this->authorizeDealer($request, $context);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:active,inactive'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['required', 'integer', 'distinct', Rule::exists('health_items', 'id')
                ->where(fn ($query) => $query->whereIn('dealer_id', [0, $dealer])->where('status', 'active'))],
        ]);
        $query = DB::table('health_checks')->where('dealer_id', $dealer);
        $data['items'] = json_encode(array_values($data['items']), JSON_THROW_ON_ERROR);
        if ($check === null) {
            $query->insert($data + ['dealer_id' => $dealer]);
        } else {
            abort_unless((clone $query)->where('id', $check)->exists(), 404);
            $query->where('id', $check)->update($data);
        }

        return back()->with('status', 'Health check saved.');
    }

    private function saveItem(Request $request, int $dealer, ?int $item): RedirectResponse
    {
        $archiving = $item !== null && $request->input('status') === 'deleted';
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'section' => ['nullable', 'string', 'max:100'],
            'display_order' => ['required', 'integer', 'between:0,10000'],
            'quote_info' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'cost_id' => [Rule::excludeIf($archiving), 'nullable', $dealer ? 'integer' : 'prohibited', Rule::exists('costs', 'id')->where(
                fn ($query) => $query->where('dealer_id', $dealer)->where('status', 'active')->where('category_key', 'service_aftersales')
                    ->whereIn('sales_vat_type_id', fn ($rates) => $rates->select('id')->from('vat_types')->where('dealer_id', $dealer)
                        ->where('type', 'sales')->where('status', 'active')),
            )],
            'cost_quantity' => [Rule::excludeIf($archiving), 'required_with:cost_id', 'nullable', 'decimal:0,2', 'between:0.01,999.99'],
            'status' => ['required', Rule::in($item === null ? ['active', 'inactive'] : ['active', 'inactive', 'deleted'])],
        ]);
        $data['section'] ??= '';
        if (array_key_exists('cost_id', $data)) {
            $data['cost_quantity'] = $data['cost_id'] ? $data['cost_quantity'] : 1;
        }
        $query = DB::table('health_items')->where('dealer_id', $dealer);
        if ($item === null) {
            $query->insert($data + ['dealer_id' => $dealer]);
        } else {
            abort_unless((clone $query)->where('id', $item)->exists(), 404);
            $query->where('id', $item)->update($data);
        }

        return back()->with('status', $data['status'] === 'deleted' ? 'Health check item archived.' : 'Health check item saved.');
    }

    private function settings(int $dealer, bool $global): Response
    {
        $checks = $global ? [] : DB::table('health_checks')->where('dealer_id', $dealer)->where('status', '!=', 'deleted')
            ->orderBy('name')->get()->map(fn (object $row) => [
                'id' => $row->id, 'name' => $row->name, 'status' => $row->status, 'items' => $this->checks->itemIds($row->items),
            ]);
        $items = DB::table('health_items')->whereIn('dealer_id', [0, $dealer])->where('status', '!=', 'deleted')
            ->orderBy('section')->orderBy('display_order')->orderBy('id')->get()->map(fn (object $row) => [
                'id' => $row->id, 'title' => $row->title, 'section' => $row->section, 'display_order' => $row->display_order,
                'status' => $row->status, 'editable' => (int) $row->dealer_id === $dealer,
                'quote_info' => $row->quote_info ?? '', 'cost_id' => ($row->cost_id ?? 0) ?: null,
                'cost_quantity' => $row->cost_quantity ?? '1.00',
            ]);

        return Inertia::render('App/WorkshopHealthChecks/Settings', [
            'items' => $items, 'checks' => $checks, 'global' => $global,
            'service_costs' => $global ? [] : DB::table('costs')->where('dealer_id', $dealer)
                ->where('status', 'active')->where('category_key', 'service_aftersales')
                ->whereIn('sales_vat_type_id', fn ($rates) => $rates->select('id')->from('vat_types')->where('dealer_id', $dealer)
                    ->where('type', 'sales')->where('status', 'active'))->orderBy('name')->get(['id', 'name']),
            'item_url' => route($global ? 'admin.health-check-items.store' : 'app.health-check-items.store'),
            'check_url' => $global ? null : route('app.health-checks.store'),
        ]);
    }

    private function authorizeDealer(Request $request, DealerContext $context): int
    {
        abort_unless($context->dealer()->health_check_enabled
            && $request->user()->hasOperationalPermission(['service advisor', 'service manager']), 403);

        return $context->id();
    }
}
