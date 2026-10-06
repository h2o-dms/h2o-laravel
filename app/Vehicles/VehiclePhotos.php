<?php

namespace App\Vehicles;

use App\Models\Vehicle;
use Illuminate\Support\Facades\Storage;

final class VehiclePhotos
{
    public static function names(Vehicle $vehicle): array
    {
        $images = $vehicle->extra?->images;

        return array_values(array_unique(array_filter([$vehicle->extra?->image, ...(is_array($images) ? $images : [])],
            fn ($name) => is_string($name) && trim($name) !== '')));
    }

    public static function revision(Vehicle $vehicle): string
    {
        return hash('sha256', json_encode(self::names($vehicle)));
    }

    public static function url(Vehicle $vehicle, ?string $name): ?string
    {
        if (! $name) {
            return null;
        }
        if (filter_var($name, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($name, PHP_URL_SCHEME)), ['https', 'http'], true)) {
            return $name;
        }
        if ($name !== basename($name) || ! preg_match('/\.(jpe?g|png|webp)$/i', $name)) {
            return null;
        }

        return route('app.uploader.photos.show', ['vehicle' => $vehicle->id, 'filename' => $name]);
    }

    public static function data(Vehicle $vehicle): array
    {
        return ['revision' => self::revision($vehicle), 'items' => array_map(fn ($name) => ['name' => $name, 'url' => self::url($vehicle, $name)], self::names($vehicle))];
    }

    public static function path(Vehicle $vehicle, string $filename): string
    {
        return 'vehicle-photos/'.(int) $vehicle->dealer_id.'/'.(int) $vehicle->id.'/'.$filename;
    }

    public static function managed(string $name): bool
    {
        return (bool) preg_match('/^uploader-[a-f0-9-]{36}\.(jpg|jpeg|png|webp)$/', $name);
    }

    public static function writeOrder(Vehicle $vehicle, array $names): void
    {
        $primary = array_shift($names);
        $attributes = ['image' => $primary ?? '', 'images' => array_values($names)];
        if (! $vehicle->extra) {
            $attributes = [...self::extraDefaults(), ...$attributes];
        }
        $vehicle->extra()->updateOrCreate(['id' => $vehicle->id], $attributes);
    }

    public static function extraDefaults(): array
    {
        return ['colour' => '', 'engine' => '', 'body' => '', 'fuel' => '', 'odometer' => 0,
            'odometer_type' => 'km', 'key_location' => 0, 'key_position' => 0, 'imported' => 'no'];
    }

    public static function deleteFiles(Vehicle $vehicle, array $names): void
    {
        foreach ($names as $name) {
            if (self::managed($name)) {
                Storage::disk('local')->delete(self::path($vehicle, $name));
            }
        }
    }
}
