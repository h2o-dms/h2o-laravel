<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CirclePlus, PackageSearch, Save, Search, Trash2, Undo2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface CustomerMatch { id: number; name: string; email: string | null; phone: string | null }
interface PartMatch { id: number; code: string; name: string; stock: string; unit_price_net: string; vat_rate: string; bin_number: string | null }
interface SaleLine {
    key: string; part_id: number | null; part_code: string; part_name: string; quantity: string;
    max_quantity: string | null; max_unit_price_net?: string | null; unit_price_net: string; discount_rate: string; vat_rate: string;
    additional_description: string; credited_part_sale_line_id: number | null;
}
interface Prefill { credited_sale_id: number; document: string; customer_id: number; customer_name: string; lines: Omit<SaleLine, 'key'>[] }

const props = defineProps<{
    document_type: 'invoice' | 'credit_note';
    prefill: Prefill | null;
    initial_line: Omit<SaleLine, 'key'> | null;
    action: string;
    customer_matches_url: string;
    part_matches_url: string;
    vat_rates: string[];
    document_date: string;
}>();
const page = usePage<AppPageProps>();
const makeLine = (line?: Partial<SaleLine>): SaleLine => {
    const value = {
        key: crypto.randomUUID(), part_id: null, part_code: '', part_name: '', quantity: '1.000', max_quantity: null,
        unit_price_net: '0.00', discount_rate: '0.00', vat_rate: props.vat_rates[0] || '23.00',
        additional_description: '', credited_part_sale_line_id: null, ...line,
    };

    value.additional_description ||= value.part_name;

    return value;
};
const startingLines = props.prefill
    ? props.prefill.lines.map((line) => makeLine(line))
    : [makeLine(props.initial_line || undefined)];
const form = useForm({
    type: props.document_type,
    customer_id: props.prefill?.customer_id || null as number | null,
    document_date: props.document_date,
    reference: '',
    credited_sale_id: props.prefill?.credited_sale_id || null as number | null,
    lines: startingLines,
});
const customerQuery = ref(props.prefill?.customer_name || '');
const customerMatches = ref<CustomerMatch[]>([]);
const customerOpen = ref(false);
const customerSearching = ref(false);
const partResults = reactive<Record<string, PartMatch[]>>({});
const partTimers = new Map<string, number>();
let customerTimer: number | undefined;

watch(customerQuery, (value) => {
    if (props.prefill || form.customer_id) return;
    window.clearTimeout(customerTimer);
    if (value.trim().length < 2) { customerMatches.value = []; customerOpen.value = false; return; }
    customerTimer = window.setTimeout(async () => {
        customerSearching.value = true;
        const response = await fetch(`${props.customer_matches_url}?search=${encodeURIComponent(value.trim())}`);
        customerMatches.value = (await response.json()).customers;
        customerSearching.value = false;
        customerOpen.value = true;
    }, 220);
});
const chooseCustomer = (customer: CustomerMatch): void => {
    form.customer_id = customer.id; customerQuery.value = customer.name; customerOpen.value = false;
};
const invalidateCustomer = (): void => { if (!props.prefill) form.customer_id = null; };
const queuePartSearch = (line: SaleLine): void => {
    line.part_id = null; line.part_name = ''; line.additional_description = '';
    window.clearTimeout(partTimers.get(line.key));
    if (line.part_code.trim().length < 2) { partResults[line.key] = []; return; }
    partTimers.set(line.key, window.setTimeout(async () => {
        const response = await fetch(`${props.part_matches_url}?search=${encodeURIComponent(line.part_code.trim())}`);
        partResults[line.key] = (await response.json()).parts;
    }, 220));
};
const choosePart = (line: SaleLine, part: PartMatch): void => {
    line.part_id = part.id; line.part_code = part.code; line.part_name = part.name; line.additional_description = part.name;
    line.unit_price_net = part.unit_price_net; line.vat_rate = part.vat_rate; partResults[line.key] = [];
};
const addLine = (): void => { form.lines.push(makeLine()); };
const removeLine = (index: number): void => { if (form.lines.length > 1) form.lines.splice(index, 1); };
const lineNet = (line: SaleLine): number => Number(line.quantity || 0) * Number(line.unit_price_net || 0) * (1 - Number(line.discount_rate || 0) / 100);
const lineVat = (line: SaleLine): number => lineNet(line) * Number(line.vat_rate || 0) / 100;
const netTotal = computed(() => form.lines.reduce((total, line) => total + lineNet(line), 0));
const vatTotal = computed(() => form.lines.reduce((total, line) => total + lineVat(line), 0));
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(value);
const error = (key: string): string | undefined => form.errors[key as keyof typeof form.errors];
const submit = (): void => {
    if (form.processing) return;
    if (props.document_type === 'credit_note' && !window.confirm('Post this credit note and return the selected quantities to stock?')) return;
    const preview = props.document_type === 'credit_note' ? window.open('about:blank', '_blank') : null;
    if (preview) preview.opener = null;
    let posted = false;
    form.post(props.action, {
        onSuccess: (page) => {
            posted = true;
            const id = (page.props.sale as { id: number } | undefined)?.id;
            if (preview && id) preview.location.replace(`/app/invoice-pdf/part_sale/${id}`);
            else preview?.close();
        },
        onFinish: () => { if (!posted) preview?.close(); },
    });
};
useUnsavedChanges(form);
</script>

<template>
    <Head :title="document_type === 'credit_note' ? 'Customer Credit Note' : 'Sell Parts'" />
    <DealerLayout>
        <Link href="/app/parts/sales" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to parts sales</Link>
        <div class="mt-3"><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service / Parts Sales</div><h1 class="text-2xl font-bold text-slate-950">{{ document_type === 'credit_note' ? 'Customer Credit Note' : 'Sell Parts' }}</h1><p class="mt-1 text-sm text-slate-500">{{ document_type === 'credit_note' ? `Return items from ${prefill?.document || 'the original invoice'} to stock.` : 'Post an immutable counter invoice and update inventory.' }}</p></div>

        <div v-if="document_type === 'credit_note' && !form.lines.length" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-900">Every line on this invoice has already been fully credited.</div>
        <form v-else class="mt-6" @submit.prevent="submit">
            <section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><component :is="document_type === 'credit_note' ? Undo2 : Save" :size="19" /></div><div><h2 class="font-bold text-slate-900">Document</h2><p class="text-xs text-slate-500">Customer and fiscal date are captured as a snapshot.</p></div></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                    <div class="relative lg:col-span-2">
                        <label for="sale-customer" class="h2o-label">Customer</label>
                        <div class="relative mt-1"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input id="sale-customer" v-model="customerQuery" type="text" autocomplete="off" required :disabled="Boolean(prefill)" placeholder="Search active customers" class="h2o-field w-full pl-9 disabled:bg-slate-100" @input="invalidateCustomer"></div>
                        <div v-if="customerOpen && !prefill" class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="customer in customerMatches" :key="customer.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseCustomer(customer)"><span class="block text-sm font-bold text-slate-800">{{ customer.name }}</span><span class="block text-xs text-slate-500">{{ customer.email || customer.phone || `Customer #${customer.id}` }}</span></button><div v-if="!customerMatches.length && !customerSearching" class="px-3 py-2 text-sm text-slate-500">No customers found.</div></div>
                        <a v-if="form.customer_id" :href="`/app/contacts/${form.customer_id}/edit`" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm font-semibold text-h2o-800 underline">Edit customer</a><RecentContacts v-if="!form.customer_id" :url="customer_matches_url" result="customers" label="Recent customers" @choose="contact => chooseCustomer(contact as CustomerMatch)" /><span v-if="form.errors.customer_id" class="h2o-error">{{ form.errors.customer_id }}</span>
                    </div>
                    <div><label for="sale-date" class="h2o-label">Document date</label><input id="sale-date" v-model="form.document_date" type="date" required class="h2o-field mt-1 w-full"><span v-if="form.errors.document_date" class="h2o-error">{{ form.errors.document_date }}</span></div>
                    <div><label for="sale-reference" class="h2o-label">Reference</label><input id="sale-reference" v-model="form.reference" type="text" maxlength="255" placeholder="Optional customer reference" class="h2o-field mt-1 w-full"><span v-if="form.errors.reference" class="h2o-error">{{ form.errors.reference }}</span></div>
                </div>
            </section>

            <section class="mt-5 overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-6"><div class="flex items-center gap-3"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><PackageSearch :size="19" /></div><div><h2 class="font-bold text-slate-900">Parts</h2><p class="text-xs text-slate-500">Price, discount and VAT are calculated and stored per line.</p></div></div></div>
                <div class="space-y-4 p-4 sm:p-6">
                    <div v-for="(line, index) in form.lines" :key="line.key" class="relative grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 xl:grid-cols-[minmax(10rem,1fr)_minmax(12rem,1.4fr)_7rem_9rem_7rem_7rem_9rem_2.5rem]">
                        <div class="relative"><label :for="`sale-part-${line.key}`" class="h2o-label">Part code</label><input :id="`sale-part-${line.key}`" v-model="line.part_code" type="text" required autocomplete="off" :disabled="Boolean(line.credited_part_sale_line_id)" class="h2o-field mt-1 w-full uppercase disabled:bg-slate-100" placeholder="Search code" @input="queuePartSearch(line)"><div v-if="partResults[line.key]?.length" class="absolute z-20 mt-1 max-h-56 w-80 overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="part in partResults[line.key]" :key="part.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="choosePart(line, part)"><span class="block text-sm font-bold text-slate-800">{{ part.code }} · {{ part.name }}</span><span class="block text-xs text-slate-500">Stock {{ part.stock }} · {{ money(Number(part.unit_price_net)) }} ex VAT</span></button></div><span v-if="error(`lines.${index}.part_id`)" class="h2o-error">{{ error(`lines.${index}.part_id`) }}</span></div>
                        <div><label :for="`sale-description-${line.key}`" class="h2o-label">Description</label><input :id="`sale-description-${line.key}`" v-model="line.part_name" readonly class="h2o-field mt-1 w-full bg-slate-100" placeholder="Select an existing part"><input v-model="line.additional_description" type="text" maxlength="1000" placeholder="Additional description" class="h2o-field mt-2 w-full"></div>
                        <div><label :for="`sale-qty-${line.key}`" class="h2o-label">Qty</label><input :id="`sale-qty-${line.key}`" v-model="line.quantity" type="number" min="0.001" :max="line.max_quantity || undefined" step="0.001" required class="h2o-field mt-1 w-full"><div v-if="line.max_quantity" class="mt-1 text-xs text-slate-500">Max {{ line.max_quantity }}</div><span v-if="error(`lines.${index}.quantity`)" class="h2o-error">{{ error(`lines.${index}.quantity`) }}</span></div>
                        <div><label :for="`sale-price-${line.key}`" class="h2o-label">Unit ex VAT</label><input :id="`sale-price-${line.key}`" v-model="line.unit_price_net" type="number" min="0" :max="line.max_unit_price_net || undefined" step="0.01" required class="h2o-field mt-1 w-full"><span v-if="error(`lines.${index}.unit_price_net`)" class="h2o-error">{{ error(`lines.${index}.unit_price_net`) }}</span></div>
                        <div><label :for="`sale-discount-${line.key}`" class="h2o-label">Discount %</label><input :id="`sale-discount-${line.key}`" v-model="line.discount_rate" type="number" min="0" max="100" step="0.01" required :disabled="document_type === 'credit_note'" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                        <div><label :for="`sale-vat-${line.key}`" class="h2o-label">VAT %</label><input :id="`sale-vat-${line.key}`" v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" required :disabled="document_type === 'credit_note'" list="sale-vat-rates" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                        <div><div class="h2o-label">Line total</div><div class="mt-2 font-bold text-slate-900">{{ money(lineNet(line) + lineVat(line)) }}</div><div class="text-xs text-slate-500">{{ money(lineNet(line)) }} net</div></div>
                        <button type="button" class="mt-6 grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50 disabled:opacity-30" title="Remove line" :disabled="form.lines.length === 1" @click="removeLine(index)"><Trash2 :size="18" /></button>
                    </div>
                    <datalist id="sale-vat-rates"><option v-for="rate in vat_rates" :key="rate" :value="rate" /></datalist>
                    <button v-if="document_type === 'invoice'" type="button" class="h2o-button-secondary" @click="addLine"><CirclePlus :size="17" /> Add line</button>
                    <div v-if="form.errors.lines" class="h2o-error">{{ form.errors.lines }}</div>
                </div>
                <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6"><dl class="grid w-full max-w-sm grid-cols-2 gap-x-6 gap-y-2 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="text-right font-semibold text-slate-800">{{ money(netTotal) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold text-slate-800">{{ money(vatTotal) }}</dd><dt class="border-t border-slate-300 pt-2 font-bold text-slate-900">Total</dt><dd class="border-t border-slate-300 pt-2 text-right text-lg font-bold text-slate-950">{{ money(netTotal + vatTotal) }}</dd></dl></div>
            </section>
            <div class="mt-5 flex flex-wrap items-center gap-3"><button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Posting...' : document_type === 'credit_note' ? 'Post customer credit note' : 'Post parts invoice' }}</button><Link href="/app/parts/sales" class="h2o-button-secondary">Cancel</Link></div>
        </form>
    </DealerLayout>
</template>
