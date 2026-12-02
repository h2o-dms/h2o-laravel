<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class InvoiceInboxController extends Controller
{
    public function edit(Request $request, Dealer $dealer): Response
    {
        abort_unless($request->user('admin')->hasAdminPermission('dealers.manage'), 403);
        $inbox = DB::table('invoice_inboxes')->where('dealer_id', $dealer->id)->first(['address', 'folder', 'enabled']);
        $slug = substr(str_replace('-', '', Str::slug($dealer->name)), 0, 40) ?: 'dealer';

        return Inertia::render('Admin/Dealers/InvoiceInbox', [
            'dealer' => ['id' => $dealer->id, 'name' => $dealer->name],
            'inbox' => $inbox ?: ['address' => "invoices.{$slug}-{$dealer->id}@h2o.ie", 'folder' => null, 'enabled' => false],
            'action' => route('admin.dealers.invoice-inbox.update', $dealer),
        ]);
    }

    public function update(Request $request, Dealer $dealer): RedirectResponse
    {
        abort_unless($request->user('admin')->hasAdminPermission('dealers.manage'), 403);
        $request->merge(['address' => strtolower(trim((string) $request->input('address')))]);
        $data = $request->validate([
            'address' => ['required', 'email:rfc', 'max:254', Rule::unique('invoice_inboxes')->ignore($dealer->id, 'dealer_id')],
            'folder' => ['nullable', 'string', 'max:191', Rule::unique('invoice_inboxes')->ignore($dealer->id, 'dealer_id')],
            'enabled' => ['required', 'boolean'],
        ]);
        DB::table('invoice_inboxes')->updateOrInsert(['dealer_id' => $dealer->id], $data);

        return back()->with('status', 'Supplier invoice inbox saved.');
    }
}
