<?php

namespace App\Http\Controllers\App;

use App\Contacts\ContactActivity;
use App\Documents\VehicleSalePdf;
use App\Http\Controllers\Controller;
use App\Mail\DealerMailSender;
use App\Mail\EmailMessage;
use App\Mail\SimiFormMail;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

final class VehicleSaleDocumentController extends Controller
{
    public function salesSheet(int $sale, VehicleSalePdf $pdf): Response
    {
        $sale = $this->sale($sale);
        Gate::authorize('printSalesSheet', $sale);

        return $this->pdfResponse($pdf->salesSheet($sale), "sales-sheet-{$sale->id}.pdf");
    }

    public function simi(int $sale, VehicleSalePdf $pdf): Response
    {
        $sale = $this->sale($sale);
        Gate::authorize('printSimi', $sale);

        return $this->pdfResponse($pdf->simi($sale), "simi-{$sale->vehicle_id}.pdf");
    }

    public function emailSimi(Request $request, int $sale, VehicleSalePdf $pdf, DealerMailSender $senders, ContactActivity $activity): RedirectResponse
    {
        $sale = $this->sale($sale);
        Gate::authorize('printSimi', $sale);
        $data = $request->validate([
            'recipient' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:100000'],
            ...EmailMessage::attachmentRules(),
        ]);

        Mail::to($data['recipient'])->send(new SimiFormMail(
            $sale->dealer,
            $data['subject'],
            EmailMessage::content($data['message'], 'message'),
            $pdf->simi($sale),
            "simi-{$sale->vehicle_id}.pdf",
            $senders->address($sale->dealer, $request->user()),
            $request->file('attachments', []),
        ));
        $activity->recordEmail($sale->dealer_id, $data['recipient']);

        return back()->with('status', 'SIMI form emailed successfully.');
    }

    private function sale(int $id): Sale
    {
        return Sale::query()->forCurrentDealer()
            ->with(['dealer', 'vehicle.extra', 'customer', 'salesperson', 'extra.tradeVehicle.extra', 'paymentPartner', 'financial', 'financialDocument', 'charges'])
            ->findOrFail($id);
    }

    private function pdfResponse(string $content, string $filename): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
