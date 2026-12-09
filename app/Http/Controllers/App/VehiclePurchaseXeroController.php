<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Integrations\DealerIntegrationSettings;
use App\Integrations\PrepareVehiclePurchaseBill;
use App\Integrations\SyncXeroRecord;
use App\Integrations\VerifyVehicleSupplierInvoice;
use App\Integrations\XeroAccountingClient;
use App\Integrations\XeroAccountMappings;
use App\Integrations\XeroSyncData;
use App\Models\Vehicle;
use App\Models\VehiclePurchaseBill;
use App\Models\XeroSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class VehiclePurchaseXeroController extends Controller
{
    public function show(int $vehicle)
    {
        $vehicle = $this->vehicle($vehicle);
        $bill = VehiclePurchaseBill::query()->forCurrentDealer()->where('vehicle_id', $vehicle->id)->first();

        return response()->json($this->state($vehicle, $bill));
    }

    public function store(Request $request, int $vehicle, PrepareVehiclePurchaseBill $service)
    {
        $record = $this->vehicle($vehicle);
        abort_unless(app(DealerIntegrationSettings::class)->xeroConnection($record->dealer_id), 422, 'Xero is not active for this dealer.');
        $bill = $service->handle($vehicle, $request->user());

        return response()->json($this->state($record, $bill));
    }

    public function send(Request $request, int $vehicle, SyncXeroRecord $service)
    {
        $this->vehicle($vehicle);
        $data = $request->validate(['lines' => ['sometimes', 'array', 'max:500'], 'lines.*.account' => ['nullable', 'string', 'max:50'],
            'lines.*.tax_type' => ['nullable', 'string', 'max:50'], 'lines.*.tracking' => ['sometimes', 'array', 'max:2'], 'lines.*.tracking.*' => ['nullable', 'uuid']]);

        return response()->json(XeroSyncData::forShow($service->sendVehiclePurchase($vehicle, $request->user(), $data['lines'] ?? [])->load('attempts')));
    }

    public function inspect(Request $request, int $vehicle, SyncXeroRecord $service)
    {
        $this->vehicle($vehicle);
        $data = $request->validate(['remote_id' => ['nullable', 'uuid']]);

        return response()->json(XeroSyncData::forShow($service->inspectVehiclePurchase($vehicle, $request->user(), $data['remote_id'] ?? null)->load('attempts')));
    }

    public function catalogue(Request $request, int $vehicle, XeroAccountingClient $client)
    {
        $this->vehicle($vehicle);
        $document = VehiclePurchaseBill::query()->forCurrentDealer()->where('vehicle_id', $vehicle)->first()?->financialDocument;
        $catalogue = $client->catalogue($request->user()->dealer_id);
        $mappings = $document ? app(XeroAccountMappings::class)->forDocument($document, $catalogue['tenant']) : [];

        return response()->json(['mappings' => (object) $mappings, 'accounts' => collect($catalogue['accounts'])->map(fn ($row) => ['code' => $row['Code'] ?? '', 'name' => $row['Name'] ?? ''])->values(),
            'rates' => collect($catalogue['rates'])->map(fn ($row) => ['code' => $row['TaxType'], 'name' => $row['Name'], 'rate' => (string) ($row['EffectiveRate'] ?? $row['DisplayTaxRate'] ?? 0)])->values()]);
    }

    public function tracking(Request $request, int $vehicle, XeroAccountingClient $client)
    {
        $this->vehicle($vehicle);

        return response()->json(['categories' => $client->tracking((int) $request->user()->dealer_id)]);
    }

    public function verify(Request $request, int $vehicle, VerifyVehicleSupplierInvoice $service)
    {
        return response()->json($service->handle($this->vehicle($vehicle), $request->user()));
    }

    private function vehicle(int $id): Vehicle
    {
        $vehicle = Vehicle::query()->forCurrentDealer()->findOrFail($id);
        Gate::authorize('sendSupplierInvoiceToXero', $vehicle);

        return $vehicle;
    }

    private function state(Vehicle $vehicle, ?VehiclePurchaseBill $bill): array
    {
        $document = $bill?->financialDocument;
        $sync = $document ? XeroSync::query()->forCurrentDealer()->with('attempts')->where('entity_type', 'document')->where('entity_id', $document->id)->first() : null;

        return ['document_url' => $document ? route('app.financial-documents.show', $document) : null, 'legacy_xero_id' => $vehicle->xero_id,
            'document' => $document ? ['id' => $document->id, 'label' => $document->label(), 'currency' => $document->currency,
                'gross_total' => $document->gross_total, 'status' => $document->xero_sync_status,
                'lines' => $document->lines->map(fn ($line) => ['id' => $line->id, 'description' => $line->description_snapshot,
                    'vat_rate' => (string) $line->vat_rate, 'xero_code' => $line->xero_code_snapshot])->values()] : null,
            'sync' => $sync ? XeroSyncData::forShow($sync) : null];
    }
}
