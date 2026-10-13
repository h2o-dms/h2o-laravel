<?php

namespace App\Branding;

use App\Models\Dealer;
use App\Models\Option;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class NavigationIcons
{
    private const SYSTEM_KEY = 'system_navigation_icon';

    public function url(?Dealer $dealer = null): ?string
    {
        $path = $this->path($dealer);
        if (! $this->validPath($path, $dealer) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return route($dealer ? 'app.dealer-info.icon' : 'branding.icon', [
            'v' => substr(hash('sha256', $path), 0, 16),
            ...($dealer ? ['dealer' => $dealer->id] : []),
        ]);
    }

    public function response(?Dealer $dealer = null): StreamedResponse
    {
        $path = $this->path($dealer);
        abort_unless($this->validPath($path, $dealer) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, basename($path), [
            'Cache-Control' => ($dealer ? 'private' : 'public').', max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function replace(?UploadedFile $file, ?Dealer $dealer = null): void
    {
        $path = null;
        if ($file) {
            $path = $file->storeAs($this->prefix($dealer), Str::uuid().'.'.$file->extension(), 'local');
            abort_unless(is_string($path), 500, 'Unable to store the icon.');
        }

        try {
            if (! $dealer) {
                Option::query()->firstOrCreate(['title' => self::SYSTEM_KEY], ['value' => null]);
            }
            $oldPath = DB::transaction(function () use ($path, $dealer): ?string {
                if ($dealer) {
                    $locked = Dealer::query()->lockForUpdate()->findOrFail($dealer->id);
                    $invoice = is_array($locked->invoice) ? $locked->invoice : [];
                    $old = $invoice['navigation_icon'] ?? null;
                    $locked->update(['invoice' => [...$invoice, 'navigation_icon' => $path]]);
                } else {
                    $option = Option::query()->where('title', self::SYSTEM_KEY)->lockForUpdate()->firstOrFail();
                    $old = $option->value;
                    $option->update(['value' => $path]);
                }

                return is_string($old) ? $old : null;
            });
        } catch (Throwable $exception) {
            $this->delete($path, $dealer);
            throw $exception;
        }
        $this->delete($oldPath, $dealer);
    }

    private function path(?Dealer $dealer): ?string
    {
        $path = $dealer ? ($dealer->invoice['navigation_icon'] ?? null)
            : (Schema::hasTable('options') ? Option::query()->where('title', self::SYSTEM_KEY)->value('value') : null);

        return is_string($path) ? $path : null;
    }

    private function prefix(?Dealer $dealer): string
    {
        return $dealer ? "dealers/{$dealer->id}/dealer-info/navigation-icon" : 'branding/system-icon';
    }

    private function validPath(?string $path, ?Dealer $dealer): bool
    {
        return is_string($path) && preg_match('#^'.preg_quote($this->prefix($dealer), '#').'/[a-f0-9-]{36}\.(png|jpg|jpeg|webp)$#D', $path) === 1;
    }

    private function delete(?string $path, ?Dealer $dealer): void
    {
        if ($this->validPath($path, $dealer)) {
            Storage::disk('local')->delete($path);
        }
    }
}
