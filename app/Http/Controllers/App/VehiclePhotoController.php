<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\VehiclePhotosRequest;
use App\Models\Vehicle;
use App\Vehicles\VehiclePhotos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class VehiclePhotoController extends Controller
{
    public function store(VehiclePhotosRequest $request, int $vehicle)
    {
        $model = Vehicle::query()->forCurrentDealer()->findOrFail($vehicle);
        $stored = [];
        try {
            foreach ($request->file('photos') as $file) {
                $name = 'uploader-'.Str::uuid().'.'.$file->extension();
                $path = VehiclePhotos::path($model, $name);
                if (! Storage::disk('local')->putFileAs(dirname($path), $file, $name)) {
                    throw new \RuntimeException('Unable to store vehicle photo.');
                }
                $stored[] = $name;
            }
            DB::transaction(function () use ($vehicle, $stored): void {
                $model = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle);
                Gate::authorize('manageUploader', $model);
                $names = [...VehiclePhotos::names($model), ...$stored];
                if (count($names) > 100) {
                    throw ValidationException::withMessages(['photos' => 'A vehicle can have at most 100 photos.']);
                }
                VehiclePhotos::writeOrder($model, $names);
            });
        } catch (Throwable $exception) {
            VehiclePhotos::deleteFiles($model, $stored);
            throw $exception;
        }

        return back()->with('status', 'Vehicle photos uploaded.');
    }

    public function update(VehiclePhotosRequest $request, int $vehicle)
    {
        [$model, $removed] = DB::transaction(function () use ($request, $vehicle): array {
            $model = Vehicle::query()->forCurrentDealer()->with('extra')->lockForUpdate()->findOrFail($vehicle);
            Gate::authorize('manageUploader', $model);
            $data = $request->validated();
            $existing = VehiclePhotos::names($model);
            if (! hash_equals(VehiclePhotos::revision($model), $data['revision'])) {
                throw ValidationException::withMessages(['names' => 'The photos have changed. Reload this page before trying again.']);
            }
            if (array_diff($data['names'], $existing) || ($data['operation'] === 'order' && array_diff($existing, $data['names']))) {
                throw ValidationException::withMessages(['names' => 'Choose only the photos currently attached to this vehicle.']);
            }
            $removed = $data['operation'] === 'remove' ? $data['names'] : [];
            $names = $removed ? array_values(array_diff($existing, $removed)) : ($data['operation'] === 'order' ? $data['names'] : $existing);
            VehiclePhotos::writeOrder($model, $names);

            return [$model, $removed];
        });
        VehiclePhotos::deleteFiles($model, $removed);

        return back()->with('status', $removed ? 'Vehicle photos removed.' : 'Photo order saved.');
    }

    public function show(int $vehicle, string $filename)
    {
        $model = Vehicle::query()->forCurrentDealer()->with('extra')->findOrFail($vehicle);
        Gate::authorize('view', $model);
        abort_unless($filename === basename($filename) && preg_match('/\.(jpe?g|png|webp)$/i', $filename)
            && in_array($filename, VehiclePhotos::names($model), true), 404);
        if (VehiclePhotos::managed($filename)) {
            $disk = 'local';
            $path = VehiclePhotos::path($model, $filename);
        } else {
            $disk = 'legacy_uploads';
            $path = 'sys_dealers/'.(int) $model->dealer_id.'/cars/'.(int) $model->id.'/'.$filename;
        }
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, $filename, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
