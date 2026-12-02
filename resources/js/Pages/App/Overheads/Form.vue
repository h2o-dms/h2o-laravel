<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CirclePlus, Paperclip, ReceiptText, Save, Search, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import OverheadVehicleAllocation, { type VehicleAllocation } from '../../../Components/OverheadVehicleAllocation.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import IncomingInvoiceNotice from '../../../Components/IncomingInvoiceNotice.vue';
import type { IncomingInvoicePrefill } from '../../../types/incoming-invoice';
import type { AppPageProps } from '../../../types/page';

interface Supplier { id: number; name: string; email: string | null; phone: string | null }
interface CostOption { id: number; name: string; default_amount: string; vat_type_id: number | null; vat_rate: string; xero_code: string | null }
interface VatRate { id: number; name: string; rate: string }
interface Line { key: number; overhead_id: number | null; overhead_name: string; description: string; quantity: string; max_quantity: string | null; unit_amount_net: string; vat_type_id: number | null; vat_rate: string; credited_transaction_line_id: number | null }
interface Prefill { transaction_type: 'purchase' | 'sales'; credited_transaction_id: number; document: string; supplier_id: number; supplier_name: string; reference: string; lines: Omit<Line, 'key'>[] }
interface FormData { incoming_invoice_id: number | null; incoming_invoice_revision: number | null; transaction_type: 'purchase' | 'sales'; type: 'invoice' | 'credit_note'; supplier_id: number | null; reference: string; document_date: string; credited_transaction_id: number | null; xero_tracking: Array<Record<string, string>>; lines: Line[]; documents: File[]; vehicle_allocations: VehicleAllocation[] }

const props = defineProps<{ document_type: 'invoice' | 'credit_note'; prefill: Prefill | null; incoming_invoice: IncomingInvoicePrefill | null; action: string; supplier_matches_url: string; overhead_options: CostOption[]; vat_rates: VatRate[]; vehicle_matches_url: string; vehicle_costs: { id: number; name: string; category: string }[] }>();
const page = usePage<AppPageProps>();
let nextKey = 1;
const blankLine = (): Line => ({ key: nextKey++, overhead_id: null, overhead_name: '', description: '', quantity: '1.000', max_quantity: null, unit_amount_net: '0.00', vat_type_id: props.vat_rates[0]?.id ?? null, vat_rate: props.vat_rates[0]?.rate ?? '0.00', credited_transaction_line_id: null });
const draft = props.incoming_invoice?.draft;
const sameCurrency = !draft?.currency || draft.currency === page.props.dealer?.currency;
const extractedLines = draft?.lines?.map((line): Line => ({
    ...blankLine(), description: line.description ?? '',
    quantity: line.quantity == null ? '' : String(line.quantity),
    unit_amount_net: !sameCurrency || line.unitNet == null ? '' : Number(line.unitNet).toFixed(2),
    vat_type_id: line.vatRate == null ? null : props.vat_rates.find(vat => Number(vat.rate) === Number(line.vatRate))?.id ?? null,
    vat_rate: line.vatRate == null ? '' : String(line.vatRate),
})) ?? [];
const form = useForm<FormData>({
    incoming_invoice_id: props.incoming_invoice?.id ?? null, incoming_invoice_revision: props.incoming_invoice?.revision ?? null,
    transaction_type: props.prefill?.transaction_type ?? 'purchase', type: props.document_type, supplier_id: props.prefill?.supplier_id ?? null,
    reference: draft?.reference ?? '', document_date: draft?.date || new Date().toISOString().slice(0, 10),
    credited_transaction_id: props.prefill?.credited_transaction_id ?? null, xero_tracking: [],
    lines: props.prefill?.lines.map((line) => ({ ...line, key: nextKey++ })) ?? (extractedLines.length ? extractedLines : [blankLine()]),
    documents: [], vehicle_allocations: [],
});
watch(() => form.transaction_type, () => { form.supplier_id = null; supplierQuery.value = ''; selectedSupplierName.value = ''; suppliers.value = []; });
const supplierQuery = ref(props.prefill?.supplier_name ?? '');
const selectedSupplierName = ref(props.prefill?.supplier_name ?? '');
const suppliers = ref<Supplier[]>([]);
const supplierOpen = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
const title = computed(() => form.type === 'credit_note' ? 'New transaction credit note' : 'New transaction invoice');
const lineNetCents = (line: Line): number => Math.round(Math.round(Number(line.unit_amount_net || 0) * 100) * Math.round(Number(line.quantity || 0) * 1000) / 1000);
const netTotal = computed(() => form.lines.reduce((sum, line) => sum + lineNetCents(line), 0) / 100);
const vatTotal = computed(() => form.lines.reduce((sum, line) => sum + Math.round(lineNetCents(line) * Math.round(Number(line.vat_rate || 0) * 100) / 10000), 0) / 100);
const grossTotal = computed(() => netTotal.value + vatTotal.value);
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(value);
const fieldError = (path: string): string | undefined => form.errors[path as keyof typeof form.errors];

watch(supplierQuery, (value) => {
    if (value !== selectedSupplierName.value) form.supplier_id = null;
    if (timer) clearTimeout(timer);
    if (value.trim().length < 2 || props.prefill) { suppliers.value = []; supplierOpen.value = false; return; }
    timer = setTimeout(async () => { const response = await fetch(`${props.supplier_matches_url}?transaction_type=${form.transaction_type}&search=${encodeURIComponent(value.trim())}`, { headers: { Accept: 'application/json' } }); const data = await response.json() as { suppliers: Supplier[] }; suppliers.value = data.suppliers; supplierOpen.value = true; }, 250);
});
const chooseSupplier = (supplier: Supplier): void => { form.supplier_id = supplier.id; supplierQuery.value = supplier.name; selectedSupplierName.value = supplier.name; supplierOpen.value = false; };
const chooseCost = (line: Line): void => { const cost = props.overhead_options.find((option) => option.id === Number(line.overhead_id)); if (!cost) return; line.overhead_name = cost.name; if (extractedLines.some(row => row.key === line.key)) return; line.unit_amount_net = cost.default_amount || '0.00'; const vat = props.vat_rates.find((rate) => rate.id === Number(cost.vat_type_id)) ?? props.vat_rates.find((rate) => Number(rate.rate) === Number(cost.vat_rate)) ?? props.vat_rates[0]; line.vat_type_id = vat?.id ?? null; line.vat_rate = vat?.rate ?? '0.00'; };
const chooseVat = (line: Line): void => { line.vat_rate = props.vat_rates.find((vat) => vat.id === Number(line.vat_type_id))?.rate ?? '0.00'; };
const addLine = (): void => { form.lines.push(blankLine()); };
const removeLine = (index: number): void => { if (form.lines.length > 1) form.lines.splice(index, 1); };
const selectFiles = (event: Event): void => { form.documents = Array.from((event.target as HTMLInputElement).files ?? []); };
const allocating = ref(false);
const addVehicle = (): void => { form.vehicle_allocations.push({ key: nextKey++, vehicle_id: null, vehicle_label: '', cost_id: null, vat_type_id: props.vat_rates[0]?.id ?? null, net_amount: Math.max(0, netTotal.value - allocatedNet.value).toFixed(2) }); };
const allocatedNet = computed(() => form.vehicle_allocations.reduce((sum, row) => sum + Math.round(Number(row.net_amount || 0) * 100), 0) / 100);
const allocatedGross = computed(() => form.vehicle_allocations.reduce((sum, row) => { const net = Math.round(Number(row.net_amount || 0) * 100); const rate = Number(props.vat_rates.find(vat => vat.id === row.vat_type_id)?.rate || 0); return sum + net + Math.round(net * rate / 100); }, 0) / 100);
watch(allocating, value => { if (value && !form.vehicle_allocations.length) addVehicle(); });
const submit = (): void => form.transform(data => ({ ...data, vehicle_allocations: allocating.value ? data.vehicle_allocations : [] })).post(props.action, { forceFormData: true });
useUnsavedChanges(form);
</script>
<template>
    <Head :title="title" /><DealerLayout>
        <Link href="/app/manage/overheads" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back to transactions</Link>
        <div class="mt-4"><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / Transactions</div><h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1><p class="mt-1 text-sm text-slate-500">Posting captures an immutable supplier and VAT snapshot. Corrections use a credit note.</p></div>
        <IncomingInvoiceNotice v-if="incoming_invoice" :invoice="incoming_invoice" :error="form.errors.incoming_invoice_id" />
        <p v-if="draft?.supplier" class="mt-2 text-sm text-slate-600">Supplier on PDF · {{ draft.supplier }}</p>
        <div v-if="prefill" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Crediting {{ prefill.document }} for {{ prefill.supplier_name }}. Values are copied from the original invoice.</div>
        <div v-if="!vat_rates.length && !prefill" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">Create an active Transactions VAT rate before posting an invoice.</div>
        <div v-if="form.hasErrors" role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-bold">The document could not be posted. Please correct the following errors.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5"><li v-for="(message, path) in form.errors" :key="path">{{ message }}</li></ul>
        </div>
        <label v-if="!prefill && !incoming_invoice" class="mt-5 block text-sm font-semibold">Transaction type<select v-model="form.transaction_type" class="h2o-field ml-3"><option value="purchase">Purchase</option><option value="sales">Sales</option></select></label>
        <form class="mt-6 max-w-7xl" @submit.prevent="submit"><section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><ReceiptText :size="19" class="text-h2o-800" /><h2 class="font-bold text-slate-900">Supplier document</h2></div><div class="grid gap-5 p-5 md:grid-cols-2 xl:grid-cols-4"><div><label class="h2o-label">Document type</label><select v-model="form.type" disabled class="h2o-field mt-1 w-full bg-slate-100"><option value="invoice">Supplier invoice</option><option value="credit_note">Supplier credit note</option></select></div><div class="relative xl:col-span-2"><label class="h2o-label">Supplier *</label><div class="relative mt-1"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input v-model="supplierQuery" required :disabled="Boolean(prefill)" autocomplete="off" class="h2o-field w-full pl-9 disabled:bg-slate-100" placeholder="Search active suppliers"></div><div v-if="supplierOpen" class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="supplier in suppliers" :key="supplier.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseSupplier(supplier)"><span class="block font-bold">{{ supplier.name }}</span><span class="text-xs text-slate-500">{{ supplier.email || supplier.phone }}</span></button></div><a v-if="form.supplier_id" :href="`/app/contacts/${form.supplier_id}/edit`" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm font-semibold text-h2o-800 underline">Edit supplier</a><RecentContacts v-if="!prefill && !form.supplier_id" :url="supplier_matches_url + '?transaction_type=' + form.transaction_type" result="suppliers" label="Recent contacts" @choose="contact => chooseSupplier(contact as Supplier)" /><span v-if="form.errors.supplier_id" class="h2o-error">{{ form.errors.supplier_id }}</span></div><div><label class="h2o-label">Document date *</label><input v-model="form.document_date" required type="date" class="h2o-field mt-1 w-full"><span v-if="form.errors.document_date" class="h2o-error">{{ form.errors.document_date }}</span></div><div class="md:col-span-2 xl:col-span-4"><label class="h2o-label">Supplier reference *</label><input v-model="form.reference" required maxlength="255" class="h2o-field mt-1 w-full" placeholder="Invoice or credit note number"><span v-if="form.errors.reference" class="h2o-error">{{ form.errors.reference }}</span></div></div></section>
            <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-slate-900">Expense lines</h2><p class="text-xs text-slate-500">Choose active costs from the Overheads category.</p></div><button v-if="!prefill" type="button" class="h2o-button-secondary" @click="addLine"><CirclePlus :size="17" /> Add line</button></div><div class="space-y-4 p-5"><div v-for="(line, index) in form.lines" :key="line.key" class="grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 lg:grid-cols-[minmax(12rem,1fr)_minmax(13rem,1.5fr)_7rem_9rem_9rem_9rem_2.5rem]"><div><label class="h2o-label">Overhead cost</label><select v-model="line.overhead_id" required :disabled="Boolean(line.credited_transaction_line_id)" class="h2o-field mt-1 w-full disabled:bg-slate-100" @change="chooseCost(line)"><option :value="null">Select cost</option><option v-for="cost in overhead_options" :key="cost.id" :value="cost.id">{{ cost.name }}</option></select><span v-if="fieldError(`lines.${index}.overhead_id`)" class="h2o-error">{{ fieldError(`lines.${index}.overhead_id`) }}</span></div><div><label class="h2o-label">Description</label><input v-model="line.description" maxlength="2000" :readonly="Boolean(line.credited_transaction_line_id)" class="h2o-field mt-1 w-full read-only:bg-slate-100"></div><div><label class="h2o-label">Qty</label><input v-model="line.quantity" type="number" min="0.001" :max="line.max_quantity || undefined" step="0.001" required class="h2o-field mt-1 w-full"><div v-if="line.max_quantity" class="text-xs text-slate-500">Max {{ line.max_quantity }}</div><span v-if="fieldError(`lines.${index}.quantity`)" class="h2o-error">{{ fieldError(`lines.${index}.quantity`) }}</span></div><div><label class="h2o-label">Unit net</label><input v-model="line.unit_amount_net" type="number" min="0" step="0.01" required :readonly="Boolean(line.credited_transaction_line_id)" class="h2o-field mt-1 w-full read-only:bg-slate-100"></div><div><label class="h2o-label">VAT</label><select v-model="line.vat_type_id" required :disabled="Boolean(line.credited_transaction_line_id)" class="h2o-field mt-1 w-full disabled:bg-slate-100" @change="chooseVat(line)"><option v-for="vat in vat_rates" :key="vat.id" :value="vat.id">{{ vat.name }} · {{ vat.rate }}%</option><option v-if="line.credited_transaction_line_id && !line.vat_type_id" :value="null">Legacy · {{ line.vat_rate }}%</option></select></div><div><div class="h2o-label">Gross</div><div class="mt-2 font-bold">{{ money((lineNetCents(line) + Math.round(lineNetCents(line) * Math.round(Number(line.vat_rate || 0) * 100) / 10000)) / 100) }}</div><div class="text-xs text-slate-500">{{ line.vat_rate }}% VAT</div></div><button v-if="!prefill" type="button" class="mt-6 grid size-10 place-items-center text-red-600 disabled:opacity-30" :disabled="form.lines.length === 1" @click="removeLine(index)"><Trash2 :size="18" /></button></div><span v-if="form.errors.lines" class="h2o-error">{{ form.errors.lines }}</span></div><div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4"><dl class="grid w-full max-w-sm grid-cols-2 gap-2 text-sm"><dt class="text-slate-500">Net</dt><dd class="text-right font-semibold">{{ money(netTotal) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold">{{ money(vatTotal) }}</dd><dt class="border-t pt-2 font-bold">Gross</dt><dd class="border-t pt-2 text-right text-lg font-bold">{{ money(grossTotal) }}</dd></dl></div></section>
            <section v-if="!prefill" class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <label class="flex items-center gap-3 font-bold"><input v-model="allocating" type="checkbox"> Allocate transaction to vehicles</label>
                <div v-if="allocating" class="mt-4 space-y-3">
                    <p class="text-sm text-slate-600">Distribute the complete transaction across one or more vehicles. Both totals must match before posting.</p>
                    <OverheadVehicleAllocation v-for="(row, index) in form.vehicle_allocations" :key="row.key" v-model="form.vehicle_allocations[index]!" :search-url="vehicle_matches_url" :costs="vehicle_costs" :rates="vat_rates" @remove="form.vehicle_allocations.splice(index, 1)" />
                    <div class="flex flex-wrap items-center justify-between gap-3"><button type="button" class="h2o-button-secondary" @click="addVehicle"><CirclePlus :size="17" /> Add vehicle</button><p class="text-sm font-semibold">Remaining: {{ money(netTotal - allocatedNet) }} ex VAT / {{ money(grossTotal - allocatedGross) }} including VAT</p></div>
                    <p v-for="(message, path) in form.errors" :key="path" v-show="String(path).startsWith('vehicle_allocations')" role="alert" class="text-sm text-red-700">{{ message }}</p>
                </div>
            </section>
            <section v-if="!prefill" class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><label class="flex cursor-pointer items-center gap-3"><Paperclip :size="19" class="text-h2o-800" /><span><span class="block font-bold text-slate-900">Supporting documents</span><span class="text-xs text-slate-500">PDF, image or Office document, up to 25 MB each.</span></span><input multiple type="file" class="ml-auto max-w-sm text-sm" @change="selectFiles"></label><span v-if="form.errors.documents" class="h2o-error">{{ form.errors.documents }}</span></section>
            <div class="mt-5 flex gap-3"><button class="h2o-button-primary" :disabled="form.processing || (!vat_rates.length && !prefill) || (allocating && !form.vehicle_allocations.length)"><Save :size="18" /> {{ form.processing ? 'Posting...' : form.type === 'credit_note' ? 'Post credit note' : 'Post invoice' }}</button><Link href="/app/manage/overheads" class="h2o-button-secondary">Cancel</Link></div>
        </form>
    </DealerLayout>
</template>
