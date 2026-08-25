<?php

namespace App\DealerInfo;

use App\Models\Dealer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DealerAssetStorage
{
    /** @return array{disk:string,path:string,name:string}|null */
    public function logo(Dealer $dealer): ?array
    {
        $invoice = is_array($dealer->invoice) ? $dealer->invoice : [];

        return $this->locate($dealer, (string) ($invoice['logo'] ?? ''));
    }

    /** @return array{disk:string,path:string,name:string}|null */
    public function invoiceDetails(Dealer $dealer): ?array
    {
        return $this->locate($dealer, (string) $dealer->warranty_doc_path);
    }

    public function storeLogo(Dealer $dealer, UploadedFile $file): string
    {
        return $this->store($dealer, $file, 'logo');
    }

    public function storeInvoiceDetails(Dealer $dealer, UploadedFile $file): string
    {
        return $this->store($dealer, $file, 'invoice-details');
    }

    public function deleteManaged(Dealer $dealer, ?string $path): void
    {
        $path = trim((string) $path);
        $prefix = "dealers/{$dealer->getKey()}/dealer-info/";

        if ($path !== '' && str_starts_with($path, $prefix)) {
            Storage::disk('local')->delete($path);
        }
    }

    /** @return array{disk:string,path:string,name:string}|null */
    private function locate(Dealer $dealer, string $storedPath): ?array
    {
        $storedPath = trim(str_replace('\\', '/', $storedPath));

        if ($storedPath === '') {
            return null;
        }

        $managedPrefix = "dealers/{$dealer->getKey()}/dealer-info/";

        if (str_starts_with($storedPath, $managedPrefix)
            && Storage::disk('local')->exists($storedPath)) {
            return $this->asset('local', $storedPath);
        }

        $legacyCandidates = array_unique([
            "sys_dealers/{$dealer->getKey()}/".ltrim($storedPath, '/'),
            "sys_dealers/{$dealer->getKey()}/".basename($storedPath),
        ]);

        foreach ($legacyCandidates as $candidate) {
            if (Storage::disk('legacy_uploads')->exists($candidate)) {
                return $this->asset('legacy_uploads', $candidate);
            }
        }

        return null;
    }

    private function store(Dealer $dealer, UploadedFile $file, string $type): string
    {
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(
            $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin',
        )) ?: 'bin';
        $original = Str::limit(
            Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)),
            100,
            '',
        );
        $filename = Str::uuid().($original !== '' ? "-{$original}" : '').".{$extension}";
        $path = $file->storeAs(
            "dealers/{$dealer->getKey()}/dealer-info/{$type}",
            $filename,
            'local',
        );

        abort_unless(is_string($path), 500, 'Unable to store the dealer document.');

        return $path;
    }

    /** @return array{disk:string,path:string,name:string} */
    private function asset(string $disk, string $path): array
    {
        return [
            'disk' => $disk,
            'path' => $path,
            'name' => basename($path),
        ];
    }
}
