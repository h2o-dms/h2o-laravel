<script setup lang="ts">
import InvoiceActions from "../../../Components/InvoiceActions.vue";
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Building2, CalendarDays, CirclePoundSterling, FileMinus2, ReceiptText } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface PurchaseLine {
    id: number;
    part_id: number | null;
    part_url: string | null;
    part_code: string;
    description: string;
    additional_description: string | null;
    bin_number: string | null;
    qty: string;
    unit_cost_net: string;
    vat_rate: string;
    vat_amount: string;
    net_amount: string;
    gross_amount: string;
    xero_code: string | null;
}
interface Purchase {
    id: number;
    document: string;
    type: 'invoice' | 'credit_note';
    type_label: string;
    supplier: string;
    supplier_id: number | null;
    supplier_reference: string | null;
    supplier_address: Record<string, string>;
    supplier_email: string | null;
    supplier_phone: string | null;
    document_date: string;
    net_total: string;
    vat_total: string;
    gross_total: string;
    line_count: number;
    xero_status: 'synced' | 'not_synced';
    xero_id: string | null;
    legacy_xero_reference: string | null;
    status: string;
    posted_at: string | null;
    posted_by: string | null;
    credited_purchase: { id: number; document: string; url: string } | null;
    lines: PurchaseLine[];
}

const props = defineProps<{
    purchase: Purchase;
    actions: { credit_note_url: string | null };
}>();
const page = usePage<AppPageProps>();
const money = (value: string): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(Number(value));
const date = (value: string): string => new Intl.DateTimeFormat('en-IE', {
    day: '2-digit', month: 'long', year: 'numeric',
}).format(new Date(`${value}T12:00:00Z`));
const address = Object.values(props.purchase.supplier_address).filter(Boolean).join(', ');
</script>

<template>
    <Head :title="purchase.document" />
    <DealerLayout>
        <Link href="/app/parts/purchases" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to parts purchases</Link>
        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service / Parts Purchases</div>
                <div class="flex flex-wrap items-center gap-3"><h1 class="text-2xl font-bold text-slate-950">{{ purchase.document }}</h1><span class="rounded-full border px-2.5 py-1 text-xs font-bold" :class="purchase.type === 'credit_note' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-sky-200 bg-sky-50 text-sky-800'">{{ purchase.type_label }}</span></div>
                <p class="mt-1 text-sm text-slate-500">Posted documents are immutable. Corrections are recorded as supplier credit notes.</p>
            </div>
            <Link v-if="actions.credit_note_url" :href="actions.credit_note_url" class="h2o-button-primary"><FileMinus2 :size="18" /> Create credit note</Link>
        </div>

        <div v-if="purchase.credited_purchase" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">This credit note is linked to <Link :href="purchase.credited_purchase.url" class="font-bold underline">{{ purchase.credited_purchase.document }}</Link>.</div>

        <div class="mt-6 grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><ReceiptText :size="19" /></div><div><h2 class="font-bold text-slate-900">Document details</h2><p class="text-xs text-slate-500">Supplier and posting snapshot.</p></div></div>
                <dl class="grid gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-2 sm:p-6">
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Supplier</dt><dd class="mt-1 font-semibold text-slate-900"><Link v-if="purchase.supplier_id" :href="`/app/contacts/${purchase.supplier_id}`" class="text-h2o-800 hover:underline">{{ purchase.supplier }}</Link><span v-else>{{ purchase.supplier }}</span></dd><dd v-if="address" class="mt-1 text-slate-500">{{ address }}</dd><dd v-if="purchase.supplier_email" class="text-slate-500">{{ purchase.supplier_email }}</dd><dd v-if="purchase.supplier_phone" class="text-slate-500">{{ purchase.supplier_phone }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Supplier reference</dt><dd class="mt-1 font-semibold text-slate-900">{{ purchase.supplier_reference || 'Not provided' }}</dd></div>
                    <div><dt class="flex items-center gap-1.5 text-xs font-bold uppercase text-slate-500"><CalendarDays :size="14" /> Document date</dt><dd class="mt-1 font-semibold text-slate-900">{{ date(purchase.document_date) }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Posted by</dt><dd class="mt-1 font-semibold text-slate-900">{{ purchase.posted_by || 'Legacy import' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Xero</dt><dd class="mt-1 font-semibold" :class="purchase.xero_id ? 'text-emerald-700' : 'text-slate-600'">{{ purchase.xero_id ? 'Synced' : 'Not synced' }}</dd><dd v-if="purchase.xero_id" class="mt-1 break-all font-mono text-xs text-slate-500">{{ purchase.xero_id }}</dd><dd v-else-if="purchase.legacy_xero_reference" class="mt-1 text-xs text-slate-500">Legacy reference: {{ purchase.legacy_xero_reference }}</dd></div>
                </dl>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><CirclePoundSterling :size="16" /> Document totals</div>
                <dl class="mt-5 space-y-3 text-sm"><div class="flex justify-between gap-4"><dt class="text-slate-500">Net</dt><dd class="font-semibold text-slate-900">{{ money(purchase.net_total) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-slate-500">VAT</dt><dd class="font-semibold text-slate-900">{{ money(purchase.vat_total) }}</dd></div><div class="flex justify-between gap-4 border-t border-slate-200 pt-3"><dt class="font-bold text-slate-900">Gross total</dt><dd class="text-lg font-bold text-slate-950">{{ money(purchase.gross_total) }}</dd></div></dl>
            </section>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-slate-900">Parts</h2><p class="text-xs text-slate-500">{{ purchase.line_count }} posted line{{ purchase.line_count === 1 ? '' : 's' }}</p></div><Building2 :size="19" class="text-slate-400" /></div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500"><tr><th class="px-5 py-3">Part</th><th class="px-4 py-3 text-right">Qty</th><th class="px-4 py-3 text-right">Unit cost</th><th class="px-4 py-3 text-right">VAT</th><th class="px-5 py-3 text-right">Gross</th></tr></thead>
                    <tbody class="divide-y divide-slate-100"><tr v-for="line in purchase.lines" :key="line.id"><td class="px-5 py-3"><Link v-if="line.part_url" :href="line.part_url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ line.part_code }}</Link><span v-else class="font-bold text-slate-800">{{ line.part_code }}</span><div class="text-slate-600">{{ line.description }}</div><div v-if="line.additional_description" class="mt-0.5 text-xs text-slate-500">{{ line.additional_description }}</div><div v-if="line.bin_number" class="mt-0.5 text-xs text-slate-400">Bin {{ line.bin_number }}</div></td><td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-800">{{ line.qty }}</td><td class="whitespace-nowrap px-4 py-3 text-right text-slate-700">{{ money(line.unit_cost_net) }}</td><td class="whitespace-nowrap px-4 py-3 text-right text-slate-700">{{ line.vat_rate }}%<div class="text-xs text-slate-500">{{ money(line.vat_amount) }}</div></td><td class="whitespace-nowrap px-5 py-3 text-right font-bold text-slate-900">{{ money(line.gross_amount) }}</td></tr></tbody>
                </table>
            </div>
        </section>
    <InvoiceActions type="part_purchase" :id="purchase.id" :available="true" />
    </DealerLayout>
</template>
