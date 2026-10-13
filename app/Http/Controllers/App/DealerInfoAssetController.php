<?php

namespace App\Http\Controllers\App;

use App\Branding\NavigationIcons;
use App\DealerInfo\DealerAssetStorage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branding\UploadNavigationIconRequest;
use App\Http\Requests\DealerInfo\UploadDealerLogoRequest;
use App\Http\Requests\DealerInfo\UploadInvoiceDetailsRequest;
use App\Models\Dealer;
use App\Tenancy\DealerContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class DealerInfoAssetController extends Controller
{
    public function icon(DealerContext $dealerContext, NavigationIcons $icons): StreamedResponse
    {
        return $icons->response($this->dealer($dealerContext));
    }

    public function storeIcon(UploadNavigationIconRequest $request, DealerContext $dealerContext, NavigationIcons $icons): RedirectResponse
    {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $icons->replace($request->file('file'), $dealer);

        return back()->with('status', 'Dealer navigation icon updated successfully.');
    }

    public function destroyIcon(DealerContext $dealerContext, NavigationIcons $icons): RedirectResponse
    {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $icons->replace(null, $dealer);

        return back()->with('status', 'Dealer navigation icon removed successfully.');
    }

    public function logo(DealerContext $dealerContext, DealerAssetStorage $assets): StreamedResponse
    {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('view', $dealer);
        $asset = $assets->logo($dealer) ?? abort(404, 'Dealer logo not found.');

        return Storage::disk($asset['disk'])->response($asset['path'], $asset['name']);
    }

    public function storeLogo(
        UploadDealerLogoRequest $request,
        DealerContext $dealerContext,
        DealerAssetStorage $assets,
    ): RedirectResponse {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $path = $assets->storeLogo($dealer, $request->file('file'));
        $oldPath = (string) (($dealer->invoice ?? [])['logo'] ?? '');

        try {
            DB::transaction(function () use ($dealer, $path): void {
                $locked = Dealer::query()->lockForUpdate()->findOrFail($dealer->getKey());
                $invoice = is_array($locked->invoice) ? $locked->invoice : [];
                $locked->update(['invoice' => [...$invoice, 'logo' => $path]]);
            });
        } catch (Throwable $exception) {
            $assets->deleteManaged($dealer, $path);

            throw $exception;
        }

        $assets->deleteManaged($dealer, $oldPath);

        return back()->with('status', 'Dealer logo uploaded successfully.');
    }

    public function destroyLogo(DealerContext $dealerContext, DealerAssetStorage $assets): RedirectResponse
    {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $oldPath = (string) (($dealer->invoice ?? [])['logo'] ?? '');
        $invoice = is_array($dealer->invoice) ? $dealer->invoice : [];
        $dealer->update(['invoice' => [...$invoice, 'logo' => null]]);
        $assets->deleteManaged($dealer, $oldPath);

        return back()->with('status', 'Dealer logo removed successfully.');
    }

    public function invoiceDetails(
        DealerContext $dealerContext,
        DealerAssetStorage $assets,
    ): StreamedResponse {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('view', $dealer);
        $asset = $assets->invoiceDetails($dealer) ?? abort(404, 'Invoice details document not found.');

        return Storage::disk($asset['disk'])->download($asset['path'], $asset['name']);
    }

    public function storeInvoiceDetails(
        UploadInvoiceDetailsRequest $request,
        DealerContext $dealerContext,
        DealerAssetStorage $assets,
    ): RedirectResponse {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $path = $assets->storeInvoiceDetails($dealer, $request->file('file'));
        $oldPath = (string) $dealer->warranty_doc_path;

        try {
            $dealer->update(['warranty_doc_path' => $path]);
        } catch (Throwable $exception) {
            $assets->deleteManaged($dealer, $path);

            throw $exception;
        }

        $assets->deleteManaged($dealer, $oldPath);

        return back()->with('status', 'Invoice details PDF uploaded successfully.');
    }

    public function destroyInvoiceDetails(
        DealerContext $dealerContext,
        DealerAssetStorage $assets,
    ): RedirectResponse {
        $dealer = $this->dealer($dealerContext);
        Gate::authorize('update', $dealer);
        $oldPath = (string) $dealer->warranty_doc_path;
        $dealer->update(['warranty_doc_path' => null]);
        $assets->deleteManaged($dealer, $oldPath);

        return back()->with('status', 'Invoice details PDF removed successfully.');
    }

    private function dealer(DealerContext $dealerContext): Dealer
    {
        return Dealer::query()->findOrFail($dealerContext->id());
    }
}
