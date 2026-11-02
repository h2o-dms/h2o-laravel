<script setup lang="ts">
import InvoiceActions from "../../../Components/InvoiceActions.vue";
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import { ArrowLeft, BadgePoundSterling, Link2, ReceiptText, Undo2, UserRound } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface SaleLine {
    id: number; part_id: number; part_url: string; part_code: string; description: string;
    additional_description: string | null; quantity: string; unit_price_net: string;
    unit_price_after_discount_net: string; discount_rate: string; discount_amount: string;
    vat_rate: string; net_amount: string; vat_amount: string; gross_amount: string;
    unit_cost_net: string | null; xero_code: string | null;
}
interface SaleDetail {
    id: number; document: string; type: 'invoice' | 'credit_note' | 'quote'; type_label: string;
    status: string; customer: string; customer_id: number | null; customer_email: string | null;
    customer_phone: string | null; customer_address: Record<string, string>; reference: string | null;
    document_date: string; net_total: string; vat_total: string; gross_total: string;
    xero_status: string; xero_id: string | null; posted_at: string | null; posted_by: string | null;
    credited_sale: { id: number; document: string; url: string } | null; lines: SaleLine[];
    credit_notes: { id:number; document:string; gross_total:string; url:string }[];
    legacy_document_number: string | null; legacy_xero_reference: string | null;
}
const props = defineProps<{ sale: SaleDetail; actions: { credit_note_url: string | null; approve_url: string | null } }>();
const approval = useForm({ confirmed: true });
const confirmApproval = ref(false);
const approve = (): void => { if (props.actions.approve_url) approval.post(props.actions.approve_url, { preserveScroll: true, onSuccess: () => { confirmApproval.value = false; }, onError: () => { confirmApproval.value = false; } }); };
const page = usePage<AppPageProps>();
const money = (value: string | null): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(Number(value || 0));
const date = (value: string): string => new Intl.DateTimeFormat('en-IE', { dateStyle: 'long' }).format(new Date(`${value}T12:00:00Z`));
const address = Object.values(props.sale.customer_address).filter(Boolean).join(', ');
</script>

<template>
    <Head :title="sale.document" />
    <DealerLayout>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Link href="/app/parts/sales" class="mb-2 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Parts sales</Link>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-2xl font-bold text-slate-950">{{ sale.document }}</h1><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="sale.type === 'credit_note' ? 'border-amber-200 bg-amber-50 text-amber-800' : sale.type === 'quote' ? 'border-slate-200 bg-slate-100 text-slate-700' : 'border-sky-200 bg-sky-50 text-sky-800'">{{ sale.type_label }}</span></div>
                <p class="mt-1 text-sm text-slate-500">{{ date(sale.document_date) }} · Posted by {{ sale.posted_by || 'Legacy system' }}</p>
            </div>
            <Link v-if="sale.credit_notes.length" :href="sale.credit_notes[sale.credit_notes.length - 1].url" class="h2o-button-primary">View credit note</Link>
            <Link v-if="actions.credit_note_url" :href="actions.credit_note_url" :class="sale.credit_notes.length ? 'h2o-button-secondary' : 'h2o-button-primary'"><Undo2 :size="18" /> {{ sale.credit_notes.length ? 'Create another credit note' : 'Create customer credit note' }}</Link>
        </div>

        <div v-if="sale.credited_sale" class="mt-5 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm">This credit note was generated from <Link :href="sale.credited_sale.url" class="font-semibold underline">{{ sale.credited_sale.document }}</Link>.</div>
        <div v-if="sale.credit_notes.length" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm"><p class="font-semibold">This sale has credit notes:</p><Link v-for="credit in sale.credit_notes" :key="credit.id" :href="credit.url" class="mt-1 block underline">{{ credit.document }} · {{ money(credit.gross_total) }}</Link></div>

        <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-slate-900">Parts</h2><p class="text-xs text-slate-500">Stored fiscal and inventory snapshot</p></div><ReceiptText :size="19" class="text-slate-400" /></div>
                    <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-left text-sm"><thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><th class="px-5 py-3">Part</th><th class="px-5 py-3 text-right">Qty</th><th class="px-5 py-3 text-right">Unit net</th><th class="px-5 py-3 text-right">Discount</th><th class="px-5 py-3 text-right">VAT</th><th class="px-5 py-3 text-right">Gross</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="line in sale.lines" :key="line.id"><td class="px-5 py-4"><Link :href="line.part_url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ line.part_code }}</Link><div class="text-slate-700">{{ line.description }}</div><div v-if="line.additional_description" class="mt-0.5 text-xs text-slate-500">{{ line.additional_description }}</div></td><td class="whitespace-nowrap px-5 py-4 text-right font-semibold">{{ line.quantity }}</td><td class="whitespace-nowrap px-5 py-4 text-right">{{ money(line.unit_price_net) }}</td><td class="whitespace-nowrap px-5 py-4 text-right">{{ line.discount_rate }}%<div class="text-xs text-slate-500">{{ money(line.discount_amount) }}</div></td><td class="whitespace-nowrap px-5 py-4 text-right">{{ line.vat_rate }}%<div class="text-xs text-slate-500">{{ money(line.vat_amount) }}</div></td><td class="whitespace-nowrap px-5 py-4 text-right font-bold">{{ money(line.gross_amount) }}</td></tr></tbody></table></div>
                    <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4"><dl class="grid w-full max-w-sm grid-cols-2 gap-x-6 gap-y-2 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="text-right font-semibold">{{ money(sale.net_total) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold">{{ money(sale.vat_total) }}</dd><dt class="border-t border-slate-300 pt-2 font-bold">Total</dt><dd class="border-t border-slate-300 pt-2 text-right text-lg font-bold">{{ money(sale.gross_total) }}</dd></dl></div>
                </section>
            </div>

            <aside class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-2 border-b border-slate-200 px-5 py-4"><UserRound :size="18" class="text-h2o-800" /><h2 class="font-bold text-slate-900">Customer</h2></div><dl class="space-y-3 p-5 text-sm"><div><dt class="text-xs font-bold uppercase text-slate-500">Name</dt><dd class="mt-1 font-semibold text-slate-900"><Link v-if="sale.customer_id" :href="`/app/contacts/${sale.customer_id}`" class="text-h2o-800 hover:text-h2o-950">{{ sale.customer }}</Link><span v-else>{{ sale.customer }}</span></dd></div><div v-if="sale.customer_email"><dt class="text-xs font-bold uppercase text-slate-500">Email</dt><dd class="mt-1 break-all text-slate-700">{{ sale.customer_email }}</dd></div><div v-if="sale.customer_phone"><dt class="text-xs font-bold uppercase text-slate-500">Phone</dt><dd class="mt-1 text-slate-700">{{ sale.customer_phone }}</dd></div><div v-if="address"><dt class="text-xs font-bold uppercase text-slate-500">Address</dt><dd class="mt-1 text-slate-700">{{ address }}</dd></div></dl></section>
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-2 border-b border-slate-200 px-5 py-4"><BadgePoundSterling :size="18" class="text-h2o-800" /><h2 class="font-bold text-slate-900">Document details</h2></div><dl class="space-y-3 p-5 text-sm"><div><dt class="text-xs font-bold uppercase text-slate-500">Reference</dt><dd class="mt-1 text-slate-700">{{ sale.reference || '-' }}</dd></div><div><dt class="text-xs font-bold uppercase text-slate-500">Xero</dt><dd class="mt-1 text-slate-700">{{ sale.xero_id ? 'Synced' : 'Not synced' }}</dd></div><div v-if="sale.credited_sale"><dt class="text-xs font-bold uppercase text-slate-500">Credits invoice</dt><dd class="mt-1"><Link :href="sale.credited_sale.url" class="inline-flex items-center gap-1 font-semibold text-h2o-800 hover:text-h2o-950"><Link2 :size="15" /> {{ sale.credited_sale.document }}</Link></dd></div><div v-if="sale.legacy_document_number"><dt class="text-xs font-bold uppercase text-slate-500">Legacy document</dt><dd class="mt-1 text-slate-700">{{ sale.legacy_document_number }}</dd></div></dl></section>
            </aside>
        </div>
    <section v-if="actions.approve_url" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4"><p class="text-sm text-amber-950">Approve this quote to issue its invoice and deduct the parts from stock. The quote date and agreed prices are retained.</p><button type="button" class="h2o-button-primary mt-3" :disabled="approval.processing" @click="confirmApproval = true">Approve quote</button><p v-for="error in approval.errors" :key="error" role="alert" class="h2o-error mt-2">{{ error }}</p></section>
    <ConfirmDialog :open="confirmApproval" title="Approve parts quote?" description="This issues the invoice and updates stock. Review the lines and quantities before continuing." confirm-label="Approve quote" :processing="approval.processing" @close="confirmApproval = false" @confirm="approve" />
    <InvoiceActions type="part_sale" :id="sale.id" :available="sale.type !== 'quote'" />
    </DealerLayout>
</template>
