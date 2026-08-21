<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class VehicleDocumentController extends Controller
{
    public function store(Request $request, int $vehicle): RedirectResponse
    {
        $vehicle = $this->findVehicle($vehicle);
        Gate::authorize('update', $vehicle);
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:20480'],
        ]);
        $file = $data['file'];
        $extension = preg_replace(
            '/[^a-z0-9]+/',
            '',
            strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin'),
        ) ?: 'bin';
        $storageKey = $file->storeAs(
            "dealers/{$vehicle->dealer_id}/vehicles/{$vehicle->getKey()}",
            Str::uuid().'.'.$extension,
            'local',
        );

        abort_unless(is_string($storageKey), 500, 'Unable to store the document.');

        try {
            $vehicle->vehicleDocuments()->create([
                'dealer_id' => $vehicle->dealer_id,
                'name' => $data['name'],
                'file' => $storageKey,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'created' => now(),
                'created_by_id' => $request->user()->getKey(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storageKey);

            throw $exception;
        }

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Document uploaded successfully.');
    }

    public function download(int $vehicle, int $document): StreamedResponse
    {
        $vehicle = $this->findVehicle($vehicle);
        Gate::authorize('view', $vehicle);
        $document = $this->findDocument($vehicle, $document);
        [$disk, $storageKey] = $this->storedLocation($vehicle, $document)
            ?? abort(404, 'Document file not found.');

        return Storage::disk($disk)->download(
            $storageKey,
            $this->downloadName($document),
        );
    }

    public function destroy(int $vehicle, int $document): RedirectResponse
    {
        $vehicle = $this->findVehicle($vehicle);
        Gate::authorize('update', $vehicle);
        $document = $this->findDocument($vehicle, $document);
        $location = $this->storedLocation($vehicle, $document);

        if ($location && $location[0] === 'local') {
            Storage::disk($location[0])->delete($location[1]);
        }

        $document->delete();

        return redirect()
            ->route('app.vehicles.show', $vehicle)
            ->with('status', 'Document removed successfully.');
    }

    private function findVehicle(int $vehicle): Vehicle
    {
        return Vehicle::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->findOrFail($vehicle);
    }

    private function findDocument(Vehicle $vehicle, int $document): VehicleDocument
    {
        return $vehicle->vehicleDocuments()
            ->where('dealer_id', $vehicle->dealer_id)
            ->findOrFail($document);
    }

    /** @return array{string,string}|null */
    private function storedLocation(Vehicle $vehicle, VehicleDocument $document): ?array
    {
        $file = ltrim(str_replace('\\', '/', (string) $document->file), '/');
        $localCandidates = array_unique([
            $file,
            "dealers/{$vehicle->dealer_id}/vehicles/{$vehicle->getKey()}/".basename($file),
        ]);

        foreach ($localCandidates as $storageKey) {
            if ($storageKey !== '' && Storage::disk('local')->exists($storageKey)) {
                return ['local', $storageKey];
            }
        }

        $legacyKey = "sys_dealers/{$vehicle->dealer_id}/vehicles/{$vehicle->getKey()}/".basename($file);

        return Storage::disk('legacy_uploads')->exists($legacyKey)
            ? ['legacy_uploads', $legacyKey]
            : null;
    }

    private function downloadName(VehicleDocument $document): string
    {
        $name = trim((string) $document->name) ?: basename((string) $document->file);
        $extension = pathinfo((string) $document->file, PATHINFO_EXTENSION);

        return $extension !== '' && pathinfo($name, PATHINFO_EXTENSION) === ''
            ? $name.'.'.$extension
            : $name;
    }
}
