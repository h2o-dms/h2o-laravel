<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CirclePlus, PackageSearch, ReceiptText, Save, Search, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import IncomingInvoiceNotice from '../../../Components/IncomingInvoiceNotice.vue';
import type { IncomingInvoicePrefill } from '../../../types/incoming-invoice';
import type { AppPageProps } from '../../../types/page';
import PartPurchaseCsvImport from '../../../Components/PartPurchaseCsvImport.vue';
import type { ImportedPurchasePart, PurchaseCsvLine } from '../../../types/partPurchaseCsv';

interface SupplierMatch { id: number; name: string; email: string | null; phone: string | null }
interface PartMatch { id: number; code: string; name: string; stock: string; cost_price: string; bin_number: string | null }
interface PurchaseLine {
    key: number;
    part_id: number | null;
    part_code: string;
    part_name: string;
    qty: string;
    max_qty: string | null;
    unit_cost_net: string;
    vat_rate: string;
    additional_description: string;
    credited_purchase_line_id: number | null;
    new_part?: ImportedPurchasePart | null;
    retail_price?: string | null;
}
interface Prefill {
    credited_purchase_id: number;
    document: string;
    supplier_id: number;
    supplier_name: string;
    supplier_reference: string;
    lines: Omit<PurchaseLine, 'key'>[];
}
interface FormData {
    incoming_invoice_id: number | null;
    incoming_invoice_revision: number | null;
    type: 'invoice' | 'credit_note';
    supplier_id: number | null;
    supplier_reference: string;
    document_date: string;
    credited_purchase_id: number | null;
    xero_tracking: Array<Record<string, string>>;
    lines: PurchaseLine[];
}

const props = defineProps<{
    document_type: 'invoice' | 'credit_note';
    prefill: Prefill | null;
    incoming_invoice: IncomingInvoicePrefill | null;
    initial_line: Omit<PurchaseLine, 'key'> | null;
    action: string;
    supplier_matches_url: string;
    part_matches_url: string;
    vat_rates: string[];
    csv_preview_url: string;
}>();

const page = usePage<AppPageProps>();
let nextKey = 1;
const blankLine = (): PurchaseLine => ({
    key: nextKey++, part_id: null, part_code: '', part_name: '', qty: '1.000', max_qty: null,
    unit_cost_net: '0.00', vat_rate: props.vat_rates[0] ?? '23.00', additional_description: '', credited_purchase_line_id: null,
});
const makeLine = (line: Omit<PurchaseLine, 'key'>): PurchaseLine => ({
    ...line,
    key: nextKey++,
    additional_description: line.additional_description || line.part_name,
});
const draft = props.incoming_invoice?.draft;
const sameCurrency = !draft?.currency || draft.currency === page.props.dealer?.currency;
const extractedLines = draft?.lines?.map((line): PurchaseLine => {
    const match = props.incoming_invoice?.part_matches?.[line.code?.trim().toUpperCase() ?? ''];
    return {
        ...blankLine(),
        part_id: match?.id ?? null,
        part_code: match?.code ?? line.code ?? '',
        part_name: match?.name ?? line.description ?? '',
        qty: line.quantity == null ? '' : String(line.quantity),
        unit_cost_net: !sameCurrency || line.unitNet == null ? '' : Number(line.unitNet).toFixed(2),
        vat_rate: line.vatRate == null ? '' : Number(line.vatRate).toFixed(2),
        additional_description: [line.description, line.deliveryNote ? 'Delivery note ' + line.deliveryNote : ''].filter(Boolean).join(' · '),
        retail_price: !sameCurrency || line.retailPrice == null ? null : Number(line.retailPrice).toFixed(2),
    };
}) ?? [];
const initialLines = props.prefill?.lines.map(line => makeLine({ ...line, qty: props.incoming_invoice ? '' : line.qty }))
    ?? (extractedLines.length ? extractedLines : props.initial_line ? [makeLine(props.initial_line)] : [blankLine()]);
const today = new Date().toISOString().slice(0, 10);
const form = useForm<FormData>({
    incoming_invoice_id: props.incoming_invoice?.id ?? null,
    incoming_invoice_revision: props.incoming_invoice?.revision ?? null,
    type: props.document_type,
    supplier_id: props.prefill?.supplier_id ?? null,
    supplier_reference: draft?.reference ?? '',
    document_date: draft?.date || today,
    credited_purchase_id: props.prefill?.credited_purchase_id ?? null,
    xero_tracking: [],
    lines: initialLines,
});

const supplierQuery = ref(props.prefill?.supplier_name ?? '');
const selectedSupplierName = ref(props.prefill?.supplier_name ?? '');
const supplierMatches = ref<SupplierMatch[]>([]);
const supplierOpen = ref(false);
const supplierSearching = ref(false);
const partResults = ref<Record<number, PartMatch[]>>({});
const partSearching = ref<Record<number, boolean>>({});
let supplierTimer: ReturnType<typeof setTimeout> | null = null;
const partTimers = new Map<number, ReturnType<typeof setTimeout>>();

const title = computed(() => form.type === 'credit_note' ? 'New supplier credit note' : 'Buy parts');
const netTotal = computed(() => form.lines.reduce((total, line) => total + Number(line.qty || 0) * Number(line.unit_cost_net || 0), 0));
const vatTotal = computed(() => form.lines.reduce((total, line) => {
    const net = Number(line.qty || 0) * Number(line.unit_cost_net || 0);
    return total + net * Number(line.vat_rate || 0) / 100;
}, 0));
const grossTotal = computed(() => netTotal.value + vatTotal.value);
const money = (value: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(value);
const error = (path: string): string | undefined => form.errors[path as keyof typeof form.errors];

watch(supplierQuery, (value) => {
    if (value !== selectedSupplierName.value) form.supplier_id = null;
    if (supplierTimer) clearTimeout(supplierTimer);
    if (value.trim().length < 2) { supplierMatches.value = []; supplierOpen.value = false; return; }
    supplierTimer = setTimeout(async () => {
        supplierSearching.value = true;
        try {
            const response = await fetch(`${props.supplier_matches_url}?search=${encodeURIComponent(value.trim())}`, { headers: { Accept: 'application/json' } });
            const payload = await response.json() as { suppliers: SupplierMatch[] };
            supplierMatches.value = payload.suppliers;
            supplierOpen.value = true;
        } finally { supplierSearching.value = false; }
    }, 250);
});

watch(() => form.type, (type) => {
    if (type === 'invoice') {
        form.credited_purchase_id = null;
        form.lines.forEach((line) => { line.credited_purchase_line_id = null; line.max_qty = null; });
    }
});

const chooseSupplier = (supplier: SupplierMatch): void => {
    form.supplier_id = supplier.id;
    supplierQuery.value = supplier.name;
    selectedSupplierName.value = supplier.name;
    supplierMatches.value = [];
    supplierOpen.value = false;
};

const queuePartSearch = (line: PurchaseLine): void => {
    line.part_id = null;
    if (!extractedLines.some(row => row.key === line.key)) {
        line.part_name = '';
        line.additional_description = '';
        line.retail_price = null;
    }
    line.new_part = null;
    const existingTimer = partTimers.get(line.key);
    if (existingTimer) clearTimeout(existingTimer);
    if (line.part_code.trim().length < 2) { partResults.value[line.key] = []; return; }
    partTimers.set(line.key, setTimeout(async () => {
        partSearching.value[line.key] = true;
        try {
            const response = await fetch(`${props.part_matches_url}?search=${encodeURIComponent(line.part_code.trim())}`, { headers: { Accept: 'application/json' } });
            const payload = await response.json() as { parts: PartMatch[] };
            partResults.value[line.key] = payload.parts;
        } finally { partSearching.value[line.key] = false; }
    }, 250));
};

const choosePart = (line: PurchaseLine, part: PartMatch): void => {
    line.part_id = part.id;
    line.part_code = part.code;
    line.part_name = part.name;
    if (!extractedLines.some(row => row.key === line.key)) {
        line.additional_description = part.name;
        line.unit_cost_net = part.cost_price || '0.00';
    }
    partResults.value[line.key] = [];
};

function toggleNewPart(line: PurchaseLine) {
    if (line.new_part) {
        line.new_part = null;
        return;
    }
    line.new_part = {
        code: line.part_code.trim(),
        name: (line.part_name || line.additional_description).slice(0, 255),
        retail_vat: '',
        service_vat: '',
    };
    partResults.value[line.key] = [];
}

const unresolvedParts = computed(() => form.lines.filter(line => !line.part_id && !line.new_part && line.part_code.trim()));
const addLine = (): void => { form.lines.push(blankLine()); };
const emptyInitialLine = computed(() => form.lines.length === 1 && !form.lines[0]?.part_id && !form.lines[0]?.new_part && !form.lines[0]?.part_code && !form.lines[0]?.additional_description);
const applyCsv = (lines: PurchaseCsvLine[]): void => {
    if (emptyInitialLine.value) form.lines = [];
    form.lines.push(...lines.map((line) => makeLine({ ...line, max_qty: null, credited_purchase_line_id: null })));
};
const removeLine = (index: number): void => {
    if (form.lines.length === 1) return;
    const [line] = form.lines.splice(index, 1);
    if (line) delete partResults.value[line.key];
};
const lineNet = (line: PurchaseLine): number => Number(line.qty || 0) * Number(line.unit_cost_net || 0);
const lineGross = (line: PurchaseLine): number => lineNet(line) * (1 + Number(line.vat_rate || 0) / 100);
const submit = (): void => { form.post(props.action); };
useUnsavedChanges(form);
</script>

<template>
    <Head :title="title" />
    <DealerLayout>
        <Link href="/app/parts/purchases" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to parts purchases</Link>
        <div class="mt-4">
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service / Parts Purchases</div>
            <h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1>
            <p class="mt-1 text-sm text-slate-500">Posting creates the document and stock movements together. It cannot be edited afterwards.</p>
        </div>

        <IncomingInvoiceNotice v-if="incoming_invoice" :invoice="incoming_invoice" :error="form.errors.incoming_invoice_id" />
        <p v-if="draft?.supplier && !prefill" class="mt-2 text-sm text-slate-600">Supplier on PDF · {{ draft.supplier }}</p>
        <div v-if="prefill" class="mt-5 max-w-6xl rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Crediting {{ prefill.document }} for {{ prefill.supplier_name }}. Quantities are limited to the remaining uncredited quantities.
            <p v-if="incoming_invoice">Enter the quantities on the supplier PDF and remove lines that are not being credited.</p>
        </div>

        <form class="mt-6 max-w-6xl" @submit.prevent="submit">
            <section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><ReceiptText :size="19" /></div><div><h2 class="font-bold text-slate-900">Supplier document</h2><p class="text-xs text-slate-500">Supplier, accounting date and external reference.</p></div></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                    <div>
                        <label for="purchase-type" class="h2o-label">Document type</label>
                        <select id="purchase-type" v-model="form.type" :disabled="Boolean(prefill)" class="h2o-field mt-1 w-full disabled:bg-slate-100"><option value="invoice">Purchase invoice</option><option value="credit_note">Supplier credit note</option></select>
                        <span v-if="form.errors.type" class="h2o-error">{{ form.errors.type }}</span>
                    </div>
                    <div class="relative lg:col-span-2">
                        <label for="purchase-supplier" class="h2o-label">Supplier</label>
                        <div class="relative mt-1"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input id="purchase-supplier" v-model="supplierQuery" type="text" autocomplete="off" required :disabled="Boolean(prefill)" placeholder="Search active suppliers" class="h2o-field w-full pl-9 disabled:bg-slate-100"></div>
                        <div v-if="supplierOpen && !prefill" class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="supplier in supplierMatches" :key="supplier.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseSupplier(supplier)"><span class="block text-sm font-bold text-slate-800">{{ supplier.name }}</span><span class="block text-xs text-slate-500">{{ supplier.email || supplier.phone || `Supplier #${supplier.id}` }}</span></button><div v-if="!supplierMatches.length && !supplierSearching" class="px-3 py-2 text-sm text-slate-500">No suppliers found.</div></div>
                        <a v-if="form.supplier_id" :href="`/app/contacts/${form.supplier_id}/edit`" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm font-semibold text-h2o-800 underline">Edit supplier</a><RecentContacts v-if="!prefill && !form.supplier_id" :url="supplier_matches_url" result="suppliers" label="Recent suppliers" @choose="contact => chooseSupplier(contact as SupplierMatch)" /><span v-if="form.errors.supplier_id" class="h2o-error">{{ form.errors.supplier_id }}</span>
                    </div>
                    <div>
                        <label for="purchase-date" class="h2o-label">Document date</label>
                        <input id="purchase-date" v-model="form.document_date" type="date" required class="h2o-field mt-1 w-full"><span v-if="form.errors.document_date" class="h2o-error">{{ form.errors.document_date }}</span>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <label for="purchase-reference" class="h2o-label">Supplier reference</label>
                        <input id="purchase-reference" v-model="form.supplier_reference" type="text" maxlength="255" required placeholder="Invoice or credit note number" class="h2o-field mt-1 w-full"><span v-if="form.errors.supplier_reference" class="h2o-error">{{ form.errors.supplier_reference }}</span>
                    </div>
                </div>
            </section>

            <PartPurchaseCsvImport v-if="form.type === 'invoice'" :url="csv_preview_url" :disabled="form.processing" :line-count="emptyInitialLine ? 0 : form.lines.length" @apply="applyCsv" />

            <section class="mt-5 overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-6"><div class="flex items-center gap-3"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><PackageSearch :size="19" /></div><div><h2 class="font-bold text-slate-900">Parts</h2><p class="text-xs text-slate-500">Only active parts can be posted to stock.</p></div></div><a href="/app/parts/create" target="_blank" rel="noopener" class="h2o-button-secondary"><CirclePlus :size="17" /> New part</a></div>
                <div class="space-y-4 p-4 sm:p-6">
                    <button v-if="incoming_invoice?.can_create_parts && form.type === 'invoice' && unresolvedParts.length" type="button" class="h2o-button-secondary" @click="unresolvedParts.forEach(toggleNewPart)">Create parts for all unresolved codes</button>
                    <div v-for="(line, index) in form.lines" :key="line.key" class="relative grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 lg:grid-cols-[minmax(12rem,1.1fr)_minmax(12rem,1.5fr)_7rem_9rem_7rem_9rem_2.5rem]">
                        <div class="relative">
                            <label :for="`part-code-${line.key}`" class="h2o-label">Part code</label>
                            <input :id="`part-code-${line.key}`" v-model="line.part_code" type="text" autocomplete="off" required :readonly="Boolean(line.new_part)" :disabled="Boolean(line.credited_purchase_line_id)" placeholder="Search code" class="h2o-field mt-1 w-full uppercase disabled:bg-slate-100" @input="queuePartSearch(line)">
                            <button v-if="incoming_invoice?.can_create_parts && form.type === 'invoice' && line.part_code.trim() && !line.part_id" type="button" class="mt-2 block text-sm font-semibold text-h2o-800 underline" @click="toggleNewPart(line)">{{ line.new_part ? 'Use existing part' : 'Create on posting' }}</button>
                            <span v-if="line.new_part && !incoming_invoice" class="mt-1 block text-xs text-h2o-700">New part (created on posting)</span>
                            <div v-if="line.retail_price != null && !incoming_invoice" class="mt-2 text-xs text-slate-600">Catalogue retail price: {{ money(Number(line.retail_price)) }} ex VAT.<template v-if="line.new_part"> Retail VAT {{ line.new_part.retail_vat }}% · Service VAT {{ line.new_part.service_vat }}%.</template></div>
                            <div v-if="partResults[line.key]?.length" class="absolute z-20 mt-1 max-h-56 w-80 overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="part in partResults[line.key]" :key="part.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="choosePart(line, part)"><span class="block text-sm font-bold text-slate-800">{{ part.code }} · {{ part.name }}</span><span class="block text-xs text-slate-500">Stock {{ part.stock }} · Cost {{ money(Number(part.cost_price)) }}<template v-if="part.bin_number"> · Bin {{ part.bin_number }}</template></span></button></div>
                            <span v-if="error(`lines.${index}.part_id`)" class="h2o-error">{{ error(`lines.${index}.part_id`) }}</span>
                        </div>
                        <div><label :for="`part-description-${line.key}`" class="h2o-label">Description</label><input :id="`part-description-${line.key}`" v-model="line.part_name" type="text" readonly class="h2o-field mt-1 w-full bg-slate-100" placeholder="Select an existing part"><input v-model="line.additional_description" type="text" maxlength="1000" placeholder="Additional description" class="h2o-field mt-2 w-full"><span v-if="error(`lines.${index}.additional_description`)" class="h2o-error">{{ error(`lines.${index}.additional_description`) }}</span></div>
                        <div><label :for="`part-qty-${line.key}`" class="h2o-label">Qty</label><input :id="`part-qty-${line.key}`" v-model="line.qty" type="number" min="0.001" :max="line.max_qty || undefined" step="0.001" required class="h2o-field mt-1 w-full"><div v-if="line.max_qty" class="mt-1 text-xs text-slate-500">Max {{ line.max_qty }}</div><span v-if="error(`lines.${index}.qty`)" class="h2o-error">{{ error(`lines.${index}.qty`) }}</span></div>
                        <div><label :for="`part-cost-${line.key}`" class="h2o-label">Unit cost ex VAT</label><input :id="`part-cost-${line.key}`" v-model="line.unit_cost_net" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full"><span v-if="error(`lines.${index}.unit_cost_net`)" class="h2o-error">{{ error(`lines.${index}.unit_cost_net`) }}</span></div>
                        <div><label :for="`part-vat-${line.key}`" class="h2o-label">VAT %</label><input :id="`part-vat-${line.key}`" v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" required list="purchase-vat-rates" class="h2o-field mt-1 w-full"><span v-if="error(`lines.${index}.vat_rate`)" class="h2o-error">{{ error(`lines.${index}.vat_rate`) }}</span></div>
                        <div><div class="h2o-label">Line total</div><div class="mt-2 font-bold text-slate-900">{{ money(lineGross(line)) }}</div><div class="text-xs text-slate-500">{{ money(lineNet(line)) }} net</div></div>
                        <button type="button" class="mt-6 grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50 disabled:opacity-30" title="Remove line" :disabled="form.lines.length === 1" @click="removeLine(index)"><Trash2 :size="18" /></button>
                        <div v-if="incoming_invoice && form.type === 'invoice'" class="grid gap-3 sm:grid-cols-2 lg:col-span-full lg:grid-cols-4">
                            <label v-if="line.new_part" class="text-sm">New part name<input v-model="line.new_part.name" maxlength="255" required class="h2o-field mt-1 block w-full"></label>
                            <label class="text-sm">Catalogue retail price ex VAT<input v-model="line.retail_price" type="number" min="0" step="0.01" :required="!!line.new_part" class="h2o-field mt-1 block w-full"></label>
                            <label v-if="line.new_part" class="text-sm">Retail VAT %<input v-model="line.new_part.retail_vat" type="number" min="0" max="100" step="0.01" required class="h2o-field mt-1 block w-full"></label>
                            <label v-if="line.new_part" class="text-sm">Service VAT %<input v-model="line.new_part.service_vat" type="number" min="0" max="100" step="0.01" required class="h2o-field mt-1 block w-full"></label>
                        </div>
                    </div>
                    <datalist id="purchase-vat-rates"><option v-for="rate in vat_rates" :key="rate" :value="rate" /></datalist>
                    <button type="button" class="h2o-button-secondary" @click="addLine"><CirclePlus :size="17" /> Add line</button>
                    <div v-if="form.errors.lines" class="h2o-error">{{ form.errors.lines }}</div>
                    <div v-for="(detail, path) in form.errors" :key="path" class="h2o-error"><template v-if="String(path).includes('new_part') || String(path).includes('retail_price')">{{ detail }}</template></div>
                </div>
                <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6"><dl class="grid w-full max-w-sm grid-cols-2 gap-x-6 gap-y-2 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="text-right font-semibold text-slate-800">{{ money(netTotal) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold text-slate-800">{{ money(vatTotal) }}</dd><dt class="border-t border-slate-300 pt-2 font-bold text-slate-900">Total</dt><dd class="border-t border-slate-300 pt-2 text-right text-lg font-bold text-slate-950">{{ money(grossTotal) }}</dd></dl></div>
            </section>

            <div class="mt-5 flex flex-wrap items-center gap-3"><button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Posting...' : form.type === 'credit_note' ? 'Post credit note' : 'Post purchase invoice' }}</button><Link href="/app/parts/purchases" class="h2o-button-secondary">Cancel</Link></div>
        </form>
    </DealerLayout>
</template>
