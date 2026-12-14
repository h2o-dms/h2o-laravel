<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, FileText, Paperclip, Pencil, Printer, Trash2, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import QuoteWorkflowPanel from '../../../Components/QuoteWorkflowPanel.vue';
import type { QuoteTradeIn, QuoteWorkflow } from '../../../types/quotes';
import type { AppPageProps } from '../../../types/page';

interface QuoteLine {
    health_severity?: 'red' | 'amber' | null;
    id: number; item_type: string; item_id: number | null; item_code: string | null; description: string;
    additional_description: string; quantity: string; unit_price_net: string; discount_rate: string;
    discount_amount: string; vat_rate: string; net_amount: string; vat_amount: string; gross_amount: string;
}
interface QuoteDocument { id: number; category: string; name: string; mime: string | null; size: number | null; download_url: string; delete_url: string }
interface Quote {
    id: number; document: string; document_date: string; lead: string; lead_id: number; lead_url: string;
    type: 'sales' | 'service'; trade_in: QuoteTradeIn | null;
    lead_address: Record<string, string>; lead_email: string | null; lead_phone: string | null;
    status: string; reference: string | null; net_total: string; vat_total: string; gross_total: string;
    salesperson: string; note: string; currency_code: string; version: number;
    apr: { name: string; periods: Record<string, number | string> } | null;
    lines: QuoteLine[]; documents: QuoteDocument[];
}

const props = defineProps<{
    quote: Quote;
    workflow: QuoteWorkflow;
    actions: { edit_url: string | null; document_upload_url: string | null; print_url: string; copy_url: string | null };
}>();
const page = usePage<AppPageProps>();
const fileInput = ref<HTMLInputElement | null>(null);
const upload = useForm<{ category: 'attachment' | 'second_page' | 'image'; file: File | null }>({ category: 'attachment', file: null });
const money = (value: string | number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: props.quote.currency_code || page.props.dealer?.currency || 'EUR',
}).format(Number(value));
const date = (value: string): string => new Intl.DateTimeFormat('en-IE', {
    day: '2-digit', month: 'long', year: 'numeric',
}).format(new Date(`${value}T12:00:00Z`));
const address = computed(() => Object.values(props.quote.lead_address).filter(Boolean).join(', '));
const financePayments = computed(() => Object.entries(props.quote.apr?.periods || {}).map(([term, rate]) => ({
    term, payment: Number(props.quote.gross_total) / 1000 * Number(rate || 0),
})));
const categoryLabel = (category: string): string => ({ attachment: 'Attachment', second_page: 'Second page', image: 'Quote image' }[category] || category);
const fileSize = (size: number | null): string => size ? `${(size / 1024 / 1024).toFixed(2)} MB` : '';
const selectFile = (event: Event): void => { upload.file = (event.target as HTMLInputElement).files?.[0] || null; };
const uploadDocument = (): void => {
    if (!props.actions.document_upload_url || !upload.file) return;
    upload.post(props.actions.document_upload_url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { upload.reset('file'); if (fileInput.value) fileInput.value.value = ''; },
    });
};
</script>

<template>
    <Head :title="quote.document" />
    <DealerLayout>
        <Link href="/app/quotes" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to quotes</Link>
        <div class="mt-3 flex items-center justify-between gap-3"><span class="text-xs font-bold uppercase text-h2o-700">{{ quote.type === 'service' ? 'Service quote' : 'Sales quote' }}</span><Link v-if="actions.copy_url" :href="actions.copy_url" method="post" as="button" class="h2o-button-secondary">Create new version</Link></div>
        <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales / Quote</div><h1 class="text-2xl font-bold text-slate-950">{{ quote.document }}</h1><p class="mt-1 text-sm text-slate-500">For <Link :href="quote.lead_url" class="font-semibold text-h2o-800 hover:underline">{{ quote.lead }}</Link> · {{ date(quote.document_date) }}</p></div>
            <div class="flex flex-wrap gap-2"><a :href="actions.print_url" target="_blank" rel="noopener" class="h2o-button-secondary"><Printer :size="17" /> Print / PDF</a><Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-primary"><Pencil :size="17" /> Edit quote</Link></div>
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-slate-900">Quotation lines</h2><p class="text-xs text-slate-500">Values stored when the quote was last saved.</p></div><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="quote.status === 'draft' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'">{{ quote.status === 'draft' ? 'Draft' : 'Issued' }}</span></div>
                    <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500"><tr><th class="px-5 py-3">Description</th><th class="px-4 py-3 text-right">Qty</th><th class="px-4 py-3 text-right">Unit ex VAT</th><th class="px-4 py-3 text-right">Discount</th><th class="px-4 py-3 text-right">VAT</th><th class="px-5 py-3 text-right">Gross</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="line in quote.lines" :key="line.id"><td class="px-5 py-4"><div class="font-bold text-slate-900">{{ line.description }} <span v-if="line.health_severity" class="ml-1 rounded px-2 py-0.5 text-xs capitalize" :class="line.health_severity === 'red' ? 'bg-red-100 text-red-900' : 'bg-amber-100 text-amber-950'">{{ line.health_severity }}</span></div><div v-if="line.item_code" class="text-xs font-semibold uppercase text-h2o-700">{{ line.item_code }}</div><div v-if="line.additional_description" class="mt-1 whitespace-pre-line text-xs text-slate-500">{{ line.additional_description }}</div><div class="mt-1 text-[11px] font-bold uppercase text-slate-400">{{ line.item_type }}</div></td><td class="px-4 py-4 text-right">{{ line.quantity }}</td><td class="px-4 py-4 text-right">{{ money(line.unit_price_net) }}</td><td class="px-4 py-4 text-right">{{ line.discount_rate }}%</td><td class="px-4 py-4 text-right">{{ line.vat_rate }}%</td><td class="px-5 py-4 text-right font-bold">{{ money(line.gross_amount) }}</td></tr></tbody></table></div>
                    <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4"><dl class="grid w-full max-w-xs grid-cols-2 gap-x-5 gap-y-2 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="text-right font-semibold">{{ money(quote.net_total) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold">{{ money(quote.vat_total) }}</dd><dt class="border-t border-slate-300 pt-2 font-bold">Total</dt><dd class="border-t border-slate-300 pt-2 text-right text-lg font-bold">{{ money(quote.gross_total) }}</dd></dl></div>
                </section>

                <section v-if="quote.note || quote.apr" class="grid gap-5 md:grid-cols-2">
                    <div v-if="quote.note" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-900">Note</h2><p class="mt-3 whitespace-pre-line text-sm text-slate-600">{{ quote.note }}</p></div>
                    <div v-if="quote.apr" class="rounded-lg border border-sky-200 bg-sky-50 p-5"><div class="text-xs font-bold uppercase text-sky-800">Hire purchase · {{ quote.apr.name }}</div><div class="mt-3 grid gap-2 sm:grid-cols-3 md:grid-cols-1 xl:grid-cols-3"><div v-for="payment in financePayments" :key="payment.term"><div class="text-xs text-slate-500">{{ payment.term }}</div><div class="font-bold text-slate-950">{{ money(payment.payment) }} / month</div></div></div></div>
                </section>
            </div>

            <aside class="space-y-5">
                <QuoteWorkflowPanel :workflow="workflow" :has-trade-in="Boolean(quote.trade_in)" />
                <section v-if="quote.trade_in" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-900">Trade-in</h2><div class="mt-3 text-sm font-bold">{{ quote.trade_in.reg }} · {{ quote.trade_in.make }} {{ quote.trade_in.model }}</div><p class="mt-1 text-sm text-slate-600">{{ quote.trade_in.derivative }}</p></section>
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-900">Lead snapshot</h2><Link :href="quote.lead_url" class="mt-3 block font-bold text-h2o-800 hover:underline">{{ quote.lead }}</Link><div v-if="address" class="mt-2 text-sm text-slate-600">{{ address }}</div><div v-if="quote.lead_email" class="mt-2 text-sm text-slate-600">{{ quote.lead_email }}</div><div v-if="quote.lead_phone" class="text-sm text-slate-600">{{ quote.lead_phone }}</div><dl class="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-4 text-xs"><dt class="text-slate-500">Salesperson</dt><dd class="text-right font-semibold text-slate-800">{{ quote.salesperson }}</dd><dt class="text-slate-500">Reference</dt><dd class="text-right font-semibold text-slate-800">{{ quote.reference || 'None' }}</dd><dt class="text-slate-500">Version</dt><dd class="text-right font-semibold text-slate-800">{{ quote.version }}</dd></dl></section>

                <section class="rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><Paperclip :size="18" class="text-h2o-800" /><div><h2 class="font-bold text-slate-900">Documents</h2><p class="text-xs text-slate-500">Private quote attachments.</p></div></div><div class="divide-y divide-slate-100"><div v-for="document in quote.documents" :key="document.id" class="flex items-center gap-3 px-5 py-3"><FileText :size="18" class="shrink-0 text-slate-400" /><div class="min-w-0 flex-1"><div class="truncate text-sm font-semibold text-slate-800">{{ document.name }}</div><div class="text-xs text-slate-500">{{ categoryLabel(document.category) }}<template v-if="document.size"> · {{ fileSize(document.size) }}</template></div></div><a :href="document.download_url" class="grid size-9 place-items-center rounded-md text-h2o-800 hover:bg-h2o-50" title="Download document"><Download :size="17" /></a><Link v-if="actions.document_upload_url" :href="document.delete_url" method="delete" as="button" preserve-scroll class="grid size-9 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Remove document"><Trash2 :size="17" /></Link></div><div v-if="!quote.documents.length" class="px-5 py-6 text-center text-sm text-slate-500">No documents attached.</div></div>
                    <form v-if="actions.document_upload_url" class="space-y-3 border-t border-slate-200 bg-slate-50 p-4" @submit.prevent="uploadDocument"><select v-model="upload.category" class="h2o-field w-full" aria-label="Document category"><option value="attachment">Attachment</option><option value="second_page">Second page PDF / image</option><option value="image">Quote image</option></select><input ref="fileInput" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-white file:px-3 file:py-2 file:font-semibold file:text-h2o-800" @change="selectFile"><button type="submit" class="h2o-button-secondary w-full" :disabled="upload.processing || !upload.file"><Upload :size="17" /> {{ upload.processing ? 'Uploading...' : 'Upload document' }}</button><span v-if="upload.errors.file" class="h2o-error">{{ upload.errors.file }}</span></form>
                </section>
            </aside>
        </div>
    </DealerLayout>
</template>
