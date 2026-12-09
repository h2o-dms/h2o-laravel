<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ExtractedInvoice } from '../../../types/incoming-invoice';

const props = defineProps<{
    invoice: { id: number; filename: string; type: string; status: string; issue: string | null; manual_review: boolean; revision: number };
    draft: ExtractedInvoice; types: Record<string, string>; url: string; pdf_url: string | null; post_url: string | null;
    record_url: string | null; approved_pdf_url: string | null; retry_attachment_url: string | null; originals: { label: string; url?: string; submit_url?: string }[];
    lookup: string; can_close: boolean;
}>();
const lookup = ref(props.lookup);
const original = ref('');
const active = computed(() => ['queued', 'review', 'failed'].includes(props.invoice.status));
const form = useForm({ revision: props.invoice.revision, action: 'classify', type: props.invoice.type });
const credit = useForm({
    incoming_invoice_id: props.invoice.id, incoming_invoice_revision: props.invoice.revision,
    supplier_reference: props.draft.reference ?? '', document_date: props.draft.date ?? '', reason: '',
});
watch(() => props.invoice.revision, (revision) => { form.revision = revision; form.type = props.invoice.type; credit.incoming_invoice_revision = revision; });
function update(action: string) {
    if (action === 'close' && !window.confirm('Close this invoice for manual processing?')) return;
    form.action = action;
    form.put(props.url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="invoice.filename" />
    <DealerLayout>
        <Link href="/app/manage/invoices/inbox" class="text-sm font-semibold text-h2o-800">Back to supplier invoices</Link>
        <header class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="break-all text-2xl font-bold">{{ invoice.filename }}</h1><p class="mt-1 text-sm capitalize text-slate-600">{{ invoice.status }}</p></div>
            <div class="flex flex-wrap gap-2">
                <a v-if="pdf_url" :href="pdf_url" target="_blank" rel="noopener" class="h2o-button-secondary">Open supplier PDF</a>
                <a v-if="approved_pdf_url" :href="approved_pdf_url" target="_blank" rel="noopener" class="h2o-button-secondary">Approved PDF</a>
                <Link v-if="retry_attachment_url" :href="retry_attachment_url" method="post" as="button" class="h2o-button-secondary">Retry Xero attachment</Link>
                <Link v-if="record_url" :href="record_url" class="h2o-button-primary">Open posted record</Link>
                <Link v-if="post_url" :href="post_url" class="h2o-button-primary">Review and post</Link>
            </div>
        </header>
        <p v-if="invoice.issue" class="mt-4 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status">{{ invoice.issue }}</p>
        <form v-if="active" class="mt-4 flex flex-wrap items-end gap-3 rounded-lg border bg-white p-4" @submit.prevent="update('classify')">
            <template v-if="pdf_url && !invoice.manual_review">
                <label class="block text-sm font-semibold">Document type
                    <select v-model="form.type" class="h2o-field mt-1 block w-full"><option value="">Select type</option><option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option></select>
                </label>
                <button class="h2o-button-secondary" :disabled="form.processing || !form.type">Save type</button>
                <button v-if="invoice.status === 'failed'" type="button" class="h2o-button-secondary" :disabled="form.processing" @click="update('retry')">Retry reading</button>
            </template>
            <button v-if="can_close" type="button" class="h2o-button-secondary text-red-700" :disabled="form.processing" @click="update('close')">Close for manual processing</button>
            <p v-for="error in form.errors" :key="error" class="h2o-error" role="alert">{{ error }}</p>
        </form>
        <section v-if="invoice.status === 'review' && !invoice.manual_review && (invoice.type === 'parts-credit' || invoice.type === 'vehicle-credit')" class="mt-4 space-y-4 rounded-lg border bg-white p-4">
            <h2 class="font-semibold">Find the original {{ invoice.type === 'parts-credit' ? 'parts purchase' : 'vehicle' }}</h2>
            <form class="flex flex-wrap gap-2" @submit.prevent="router.get(url, { original: lookup }, { preserveScroll: true, onSuccess: () => { original = ''; } })">
                <input v-model="lookup" class="h2o-field" :aria-label="invoice.type === 'parts-credit' ? 'Original reference or number' : 'Registration or VIN'" :placeholder="invoice.type === 'parts-credit' ? 'Original reference or number' : 'Registration or VIN'" maxlength="100">
                <button class="h2o-button-secondary">Search</button>
            </form>
            <p v-if="!originals.length" class="text-sm text-slate-500">No eligible records in the current selection.</p>
            <div v-if="invoice.type === 'parts-credit'" class="space-y-2">
                <Link v-for="record in originals" :key="record.label" :href="record.url || url" class="block text-sm font-semibold text-h2o-800 underline">{{ record.label }}</Link>
            </div>
            <form v-else-if="originals.length" class="grid gap-3 sm:grid-cols-2" @submit.prevent="credit.post(original)">
                <label class="block text-sm sm:col-span-2">Vehicle<select v-model="original" required class="h2o-field mt-1 block w-full"><option value="">Select eligible vehicle</option><option v-for="record in originals" :key="record.label" :value="record.submit_url">{{ record.label }}</option></select></label>
                <label class="block text-sm">Supplier reference<input v-model="credit.supplier_reference" required maxlength="255" class="h2o-field mt-1 block w-full"></label>
                <label class="block text-sm">Document date<input v-model="credit.document_date" type="date" required class="h2o-field mt-1 block w-full"></label>
                <label class="block text-sm sm:col-span-2">Reason<textarea v-model="credit.reason" maxlength="1000" required class="h2o-field mt-1 block w-full"></textarea></label>
                <p v-for="error in credit.errors" :key="error" class="h2o-error sm:col-span-2" role="alert">{{ error }}</p>
                <div><button :disabled="credit.processing || !original" class="h2o-button-primary">Post supplier credit note</button></div>
            </form>
        </section>
        <section v-if="Object.keys(draft).length" class="mt-4 overflow-x-auto rounded-lg border bg-white p-4">
            <h2 class="font-semibold">Extracted from the supplier PDF</h2>
            <dl class="my-3 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-slate-500">Supplier</dt><dd>{{ draft.supplier || '—' }}</dd></div>
                <div><dt class="text-slate-500">Reference</dt><dd>{{ draft.reference || '—' }}</dd></div>
                <div><dt class="text-slate-500">Date</dt><dd>{{ draft.date || '—' }}</dd></div>
                <div><dt class="text-slate-500">Total</dt><dd>{{ draft.total ?? '—' }} {{ draft.currency }}</dd></div>
            </dl>
            <p v-if="draft.registration || draft.vin" class="my-3 text-sm">{{ draft.registration }} {{ draft.make }} {{ draft.model }} · {{ draft.vin }}</p>
            <table v-if="draft.lines?.length" class="w-full text-left text-sm">
                <thead class="bg-slate-50"><tr><th class="p-2">Code</th><th class="p-2">Description</th><th class="p-2">Qty</th><th class="p-2">Unit net</th><th class="p-2">Net</th><th class="p-2">Retail</th><th class="p-2">VAT %</th></tr></thead>
                <tbody class="divide-y"><tr v-for="(line, index) in draft.lines" :key="index"><td class="p-2">{{ line.code }}</td><td class="p-2">{{ line.description }}</td><td class="p-2">{{ line.quantity }}</td><td class="p-2">{{ line.unitNet }}</td><td class="p-2">{{ line.net }}</td><td class="p-2">{{ line.retailPrice }}</td><td class="p-2">{{ line.vatRate }}</td></tr></tbody>
            </table>
        </section>
    </DealerLayout>
</template>
