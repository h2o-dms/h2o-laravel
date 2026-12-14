<script setup lang="ts">
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Calculator, CirclePlus, FileText, Save, Search, Trash2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import QuoteTradeInForm from '../../../Components/QuoteTradeIn.vue';
import type { QuoteTradeIn } from '../../../types/quotes';
import type { AppPageProps } from '../../../types/page';

type LineType = 'stock' | 'part' | 'cost' | 'freetype';
interface LeadMatch { id: number; name: string; email: string | null; phone: string | null }
interface ItemMatch {
    id: number; code: string; description: string; additional_description: string;
    unit_price_net: string; vat_type_id: number | null; vat_rate: string; meta: string;
}
interface QuoteLine {
    key: string; item_search: string; item_type: LineType; item_id: number | null; item_code: string;
    description: string; additional_description: string; quantity: string; unit_price_net: string;
    discount_rate: string; vat_type_id: number | null; vat_rate: string; health_severity?: 'amber' | 'red' | null;
}
interface StoredLine extends Omit<QuoteLine, 'key' | 'item_search'> {}
interface QuoteFormData {
    id: number; document: string; lead_id: number; lead_name: string; document_date: string;
    type: 'sales' | 'service'; trade_in: QuoteTradeIn | null;
    reference: string; note: string; apr_id: number | null; lines: StoredLine[];
}
interface AprOption { id: number; name: string; periods: Record<string, number | string> }
interface QuoteTemplate { id: number; title: string; lines: StoredLine[]; delete_url: string }

const props = defineProps<{
    mode: 'create' | 'edit'; quote: QuoteFormData | null; initial_lead: LeadMatch | null; initial_contact: Pick<LeadMatch, 'id' | 'name'> | null; initial_lines: StoredLine[]; health_check: { job_id: number; contact_id: number; contact_name: string } | null; action: string;
    lead_matches_url: string; customer_matches_url: string; item_matches_url: string;
    line_types: { value: LineType; label: string }[]; default_vat_rate: string; document_date: string;
    aprs: AprOption[]; templates: QuoteTemplate[]; template_store_url: string;
    motorcheck: { enabled: boolean; lookup_url: string };
}>();
const page = usePage<AppPageProps>();
const makeLine = (line?: Partial<StoredLine>): QuoteLine => ({
    key: crypto.randomUUID(),
    item_search: line?.description || '',
    item_type: line?.item_type || 'stock',
    item_id: line?.item_id || null,
    item_code: line?.item_code || '',
    description: line?.description || '',
    additional_description: line?.additional_description || '',
    quantity: line?.quantity || '1.000',
    unit_price_net: line?.unit_price_net || '0.00',
    discount_rate: line?.discount_rate || '0.00',
    vat_type_id: line?.vat_type_id || null,
    vat_rate: line?.vat_rate || props.default_vat_rate,
    health_severity: line?.health_severity ?? null,
});
const form = useForm({
    type: props.quote?.type || (props.health_check ? 'service' : 'sales') as 'sales' | 'service',
    health_check_job_id: props.health_check?.job_id ?? null,
    trade_in: props.quote?.trade_in ? { ...props.quote.trade_in } : null as QuoteTradeIn | null,
    lead_id: props.quote?.lead_id || props.initial_lead?.id || null as number | null,
    contact_id: props.health_check?.contact_id ?? props.initial_contact?.id ?? null as number | null,
    document_date: props.quote?.document_date || props.document_date,
    reference: props.quote?.reference || '',
    note: props.quote?.note || '',
    apr_id: props.quote?.apr_id || null as number | null,
    lines: props.quote?.lines.length
        ? props.quote.lines.map(makeLine)
        : props.initial_lines.length
            ? props.initial_lines.map(makeLine)
            : [makeLine()],
});
const existingTradeLine = form.lines.find((line) => line.item_code.trim().toLowerCase() === 'trade in');
if (form.trade_in) form.trade_in.value = String(Math.abs(Number(existingTradeLine?.unit_price_net || form.trade_in.value || 0)).toFixed(2));
form.lines = form.lines.filter((line) => line.item_code.trim().toLowerCase() !== 'trade in');
if (!form.lines.length) form.lines = [makeLine()];
form.defaults();
const allowedLineTypes = computed(() => props.line_types.filter((line) =>
    (form.type === 'sales' ? line.value !== 'part' : line.value !== 'stock') || props.quote?.lines.some((stored) => stored.item_type === line.value)));
const changeQuoteType = (): void => {
    if (form.type === 'service') { form.trade_in = null; form.apr_id = null; }
    form.lines = form.lines.filter((line) => allowedLineTypes.value.some((type) => type.value === line.item_type));
    if (!form.lines.length) form.lines = [makeLine({ item_type: form.type === 'service' ? 'cost' : 'stock' })];
};
const recipientType = ref<'lead' | 'customer'>(props.health_check || props.initial_contact ? 'customer' : 'lead');
const leadQuery = ref(props.quote?.lead_name || props.initial_lead?.name || props.health_check?.contact_name || props.initial_contact?.name || '');
const leadMatches = ref<LeadMatch[]>([]);
const leadOpen = ref(false);
const itemResults = reactive<Record<string, ItemMatch[]>>({});
const itemTimers = new Map<string, number>();
const templateId = ref<number | null>(null);
const templateTitle = ref('');
let leadTimer: number | undefined;

watch(leadQuery, (value) => {
    window.clearTimeout(leadTimer);
    if (value.trim().length < 2) { leadMatches.value = []; leadOpen.value = false; return; }
    leadTimer = window.setTimeout(async () => {
        const response = await fetch(`${recipientType.value === 'lead' ? props.lead_matches_url : props.customer_matches_url}?search=${encodeURIComponent(value.trim())}`);
        const data = await response.json();
        leadMatches.value = data.leads || data.contacts;
        leadOpen.value = true;
    }, 220);
});
const invalidateLead = (): void => { form.lead_id = null; form.contact_id = null; };
watch(recipientType, () => { invalidateLead(); leadQuery.value = ''; leadMatches.value = []; });
const chooseLead = (lead: LeadMatch): void => {
    form.lead_id = recipientType.value === 'lead' ? lead.id : null;
    form.contact_id = recipientType.value === 'customer' ? lead.id : null;
    leadQuery.value = lead.name; leadOpen.value = false;
};
const lineLabel = (type: LineType): string => props.line_types.find((option) => option.value === type)?.label || type;
const changeLineType = (line: QuoteLine): void => {
    line.item_id = null; line.item_code = ''; line.description = ''; line.additional_description = '';
    line.item_search = line.item_type === 'freetype' ? 'Free Type' : '';
    line.unit_price_net = '0.00'; line.discount_rate = '0.00'; line.vat_type_id = null; line.vat_rate = props.default_vat_rate;
    itemResults[line.key] = [];
};
const queueItemSearch = (line: QuoteLine): void => {
    line.item_id = null; line.item_code = ''; line.description = '';
    window.clearTimeout(itemTimers.get(line.key));
    if (line.item_type === 'freetype' || line.item_search.trim().length < 2) { itemResults[line.key] = []; return; }
    itemTimers.set(line.key, window.setTimeout(async () => {
        const url = `${props.item_matches_url}?type=${line.item_type}&search=${encodeURIComponent(line.item_search.trim())}`;
        const response = await fetch(url);
        itemResults[line.key] = (await response.json()).items;
    }, 220));
};
const chooseItem = (line: QuoteLine, item: ItemMatch): void => {
    line.item_id = item.id; line.item_code = item.code; line.item_search = item.description;
    line.description = item.description; line.additional_description = item.additional_description || '';
    line.unit_price_net = item.unit_price_net; line.vat_type_id = item.vat_type_id; line.vat_rate = item.vat_rate; itemResults[line.key] = [];
};
const addLine = (): void => { form.lines.push(makeLine({ item_type: form.type === 'service' ? 'cost' : 'stock' })); };
const removeLine = (index: number): void => { if (form.lines.length > 1) form.lines.splice(index, 1); };
const lineNet = (line: QuoteLine): number => Number(line.quantity || 0) * Number(line.unit_price_net || 0) * (1 - Number(line.discount_rate || 0) / 100);
const lineVat = (line: QuoteLine): number => lineNet(line) * Number(line.vat_rate || 0) / 100;
const netTotal = computed(() => form.lines.reduce((total, line) => total + lineNet(line), 0) - Number(form.trade_in?.value || 0));
const vatTotal = computed(() => form.lines.reduce((total, line) => total + lineVat(line), 0));
const grossTotal = computed(() => netTotal.value + vatTotal.value);
const money = (value: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(value);
const selectedApr = computed(() => props.aprs.find((apr) => apr.id === Number(form.apr_id)) || null);
const financePayments = computed(() => Object.entries(selectedApr.value?.periods || {}).map(([term, rate]) => ({
    term, payment: grossTotal.value / 1000 * Number(rate || 0),
})));
const error = (key: string): string | undefined => form.errors[key as keyof typeof form.errors];
const serializedLines = (): StoredLine[] => [...form.lines.map((line) => ({
    item_type: line.item_type, item_id: line.item_id, item_code: line.item_code,
    description: line.description, additional_description: line.additional_description,
    quantity: String(line.quantity), unit_price_net: String(line.unit_price_net),
    discount_rate: String(line.discount_rate), vat_type_id: line.vat_type_id, vat_rate: String(line.vat_rate),
})), ...(form.type === 'sales' && form.trade_in && Number(form.trade_in.value) > 0 ? [{
    item_type: 'freetype' as LineType, item_id: null, item_code: 'Trade In', description: `Trade In ${form.trade_in.reg}`,
    additional_description: '', quantity: '1.000', unit_price_net: (-Number(form.trade_in.value)).toFixed(2),
    discount_rate: '0.00', vat_type_id: null, vat_rate: '0.00',
}] : [])];
const submit = (): void => {
    form.transform((data) => ({ ...data, lines: serializedLines() }));
    if (props.mode === 'edit') form.put(props.action);
    else form.post(props.action);
};
const applyTemplate = (): void => {
    const template = props.templates.find((item) => item.id === Number(templateId.value));
    if (template) form.lines = template.lines.filter((line) => allowedLineTypes.value.some((type) => type.value === line.item_type)).map(makeLine);
};
const saveTemplate = (): void => {
    if (!templateTitle.value.trim()) return;
    router.post(props.template_store_url, { title: templateTitle.value.trim(), lines: serializedLines() }, {
        preserveScroll: true,
        onSuccess: () => { templateTitle.value = ''; },
    });
};
const deleteTemplate = (template: QuoteTemplate): void => {
    if (window.confirm(`Archive template "${template.title}"?`)) router.delete(template.delete_url, { preserveScroll: true });
};
const deleteSelectedTemplate = (): void => {
    const template = props.templates.find((item) => item.id === Number(templateId.value));
    if (template) deleteTemplate(template);
};
useUnsavedChanges(form);
</script>

<template>
    <Head :title="mode === 'edit' ? `Edit ${quote?.document}` : 'New Quote'" />
    <DealerLayout>
        <Link :href="quote ? `/app/quotes/${quote.id}` : '/app/quotes'" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> {{ quote ? 'Back to quote' : 'Back to quotes' }}</Link>
        <div class="mt-3"><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales / Lead Stream</div><h1 class="text-2xl font-bold text-slate-950">{{ mode === 'edit' ? `Edit ${quote?.document}` : 'New Quote' }}</h1><p class="mt-1 text-sm text-slate-500">{{ mode === 'edit' ? 'Saving keeps the existing quote number and version.' : 'Build a lead quotation from stock, parts, costs and free-type lines.' }}</p></div>

        <form class="mt-6" @submit.prevent="submit">
            <section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><FileText :size="19" /></div><div><h2 class="font-bold text-slate-900">Quote details</h2><p class="text-xs text-slate-500">Every quote belongs to one lead.</p></div></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                    <div><label for="quote-document-type" class="h2o-label">Quote type</label><select id="quote-document-type" v-model="form.type" :disabled="mode === 'edit' || !!health_check" class="h2o-field mt-1 w-full" @change="changeQuoteType"><option value="sales">Sales</option><option value="service">Service</option></select><span v-if="form.errors.type" class="h2o-error">{{ form.errors.type }}</span></div>
                    <div class="relative lg:col-span-2">
                        <label for="quote-recipient-type" class="h2o-label">Quote for</label>
                        <select id="quote-recipient-type" v-model="recipientType" :disabled="!!health_check" class="h2o-field mt-1 mb-2 w-full"><option value="lead">Lead</option><option value="customer">Existing customer</option></select>
                        <label for="quote-lead" class="h2o-label">{{ recipientType === 'lead' ? 'Lead' : 'Customer' }}</label>
                        <div class="relative mt-1"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input id="quote-lead" v-model="leadQuery" :readonly="!!health_check" type="text" autocomplete="off" required :placeholder="recipientType === 'lead' ? 'Search open leads' : 'Search existing customers'" class="h2o-field w-full pl-9" @input="invalidateLead"></div>
                        <div v-if="leadOpen" class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="lead in leadMatches" :key="lead.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseLead(lead)"><span class="block text-sm font-bold text-slate-800">{{ lead.name }}</span><span class="block text-xs text-slate-500">{{ lead.email || lead.phone || `Lead #${lead.id}` }}</span></button><div v-if="!leadMatches.length" class="px-3 py-2 text-sm text-slate-500">No matches found.</div></div>
                        <span v-if="form.errors.lead_id || form.errors.contact_id" class="h2o-error">{{ form.errors.lead_id || form.errors.contact_id }}</span>
                        <p v-if="form.errors.health_check_job_id" class="h2o-error">{{ form.errors.health_check_job_id }}</p>
                    </div>
                    <div><label for="quote-date" class="h2o-label">Quote date</label><input id="quote-date" v-model="form.document_date" type="date" required class="h2o-field mt-1 w-full"><span v-if="form.errors.document_date" class="h2o-error">{{ form.errors.document_date }}</span></div>
                    <div><label for="quote-reference" class="h2o-label">Reference</label><input id="quote-reference" v-model="form.reference" type="text" maxlength="255" placeholder="Optional reference" class="h2o-field mt-1 w-full"></div>
                </div>
            </section>

            <QuoteTradeInForm v-if="form.type === 'sales'" v-model="form.trade_in" :motorcheck="motorcheck" :errors="form.errors" />
            <section class="mt-5 overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div class="flex items-center gap-3"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><Calculator :size="19" /></div><div><h2 class="font-bold text-slate-900">Quote lines</h2><p class="text-xs text-slate-500">Server calculations are authoritative when saved.</p></div></div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select v-model="templateId" class="h2o-field min-w-48" aria-label="Quote template" @change="applyTemplate"><option :value="null">Choose template</option><option v-for="template in templates" :key="template.id" :value="template.id">{{ template.title }}</option></select>
                        <button v-if="templateId" type="button" class="grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Archive selected template" @click="deleteSelectedTemplate"><Trash2 :size="17" /></button>
                    </div>
                </div>
                <div class="space-y-4 p-4 sm:p-6">
                    <div v-for="(line, index) in form.lines" :key="line.key" class="relative grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 xl:grid-cols-[10rem_minmax(12rem,1fr)_minmax(12rem,1.2fr)_6.5rem_8rem_7rem_7rem_8rem_2.5rem]">
                        <div><label :for="`quote-type-${line.key}`" class="h2o-label">Type</label><select :id="`quote-type-${line.key}`" v-model="line.item_type" class="h2o-field mt-1 w-full" @change="changeLineType(line)"><option v-for="type in allowedLineTypes" :key="type.value" :value="type.value">{{ type.label }}</option></select></div>
                        <div class="relative"><label :for="`quote-item-${line.key}`" class="h2o-label">{{ line.item_type === 'freetype' ? 'Line type' : lineLabel(line.item_type) }}</label><input :id="`quote-item-${line.key}`" v-model="line.item_search" type="text" required autocomplete="off" :readonly="line.item_type === 'freetype'" class="h2o-field mt-1 w-full" :class="line.item_type === 'freetype' ? 'bg-slate-100' : ''" :placeholder="line.item_type === 'freetype' ? 'Free Type' : 'Search item'" @input="queueItemSearch(line)"><div v-if="itemResults[line.key]?.length" class="absolute z-20 mt-1 max-h-60 w-[26rem] overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="item in itemResults[line.key]" :key="item.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseItem(line, item)"><span class="block text-sm font-bold text-slate-800">{{ item.code ? `${item.code} · ` : '' }}{{ item.description }}</span><span class="block text-xs text-slate-500">{{ item.meta }} · {{ money(Number(item.unit_price_net)) }} ex VAT</span></button></div><span v-if="error(`lines.${index}.item_id`)" class="h2o-error">{{ error(`lines.${index}.item_id`) }}</span></div>
                        <div><label :for="`quote-description-${line.key}`" class="h2o-label">Description</label><input :id="`quote-description-${line.key}`" v-model="line.description" type="text" required maxlength="1000" class="h2o-field mt-1 w-full" :readonly="line.item_type !== 'freetype'" :class="line.item_type !== 'freetype' ? 'bg-slate-100' : ''"><input v-model="line.additional_description" type="text" maxlength="10000" placeholder="Additional description" class="h2o-field mt-2 w-full"></div>
                        <div><label :for="`quote-qty-${line.key}`" class="h2o-label">Qty</label><input :id="`quote-qty-${line.key}`" v-model="line.quantity" type="number" min="0.001" step="0.001" required class="h2o-field mt-1 w-full"></div>
                        <div><label :for="`quote-price-${line.key}`" class="h2o-label">Unit ex VAT</label><input :id="`quote-price-${line.key}`" v-model="line.unit_price_net" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full"></div>
                        <div><label :for="`quote-discount-${line.key}`" class="h2o-label">Discount %</label><input :id="`quote-discount-${line.key}`" v-model="line.discount_rate" type="number" min="0" max="100" step="0.01" required class="h2o-field mt-1 w-full"></div>
                        <div><label :for="`quote-vat-${line.key}`" class="h2o-label">VAT %</label><input :id="`quote-vat-${line.key}`" v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" required class="h2o-field mt-1 w-full" @input="line.vat_type_id = null"><span v-if="error(`lines.${index}.vat_type_id`)" class="h2o-error">{{ error(`lines.${index}.vat_type_id`) }}</span></div>
                        <div><div class="h2o-label">Line total</div><div class="mt-2 font-bold text-slate-900">{{ money(lineNet(line) + lineVat(line)) }}</div><div class="text-xs text-slate-500">{{ money(lineNet(line)) }} net</div></div>
                        <button type="button" class="mt-6 grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50 disabled:opacity-30" title="Remove line" :disabled="form.lines.length === 1" @click="removeLine(index)"><Trash2 :size="18" /></button>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3"><button type="button" class="h2o-button-secondary" @click="addLine"><CirclePlus :size="17" /> Add line</button><div class="flex gap-2"><input v-model="templateTitle" type="text" maxlength="255" placeholder="Template title" class="h2o-field w-52"><button type="button" class="h2o-button-secondary" :disabled="!templateTitle.trim()" @click="saveTemplate">Save template</button></div></div>
                    <div v-if="form.errors.lines" class="h2o-error">{{ form.errors.lines }}</div>
                </div>
                <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6"><dl class="grid w-full max-w-sm grid-cols-2 gap-x-6 gap-y-2 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="text-right font-semibold text-slate-800">{{ money(netTotal) }}</dd><dt class="text-slate-500">VAT</dt><dd class="text-right font-semibold text-slate-800">{{ money(vatTotal) }}</dd><dt class="border-t border-slate-300 pt-2 font-bold text-slate-900">Total</dt><dd class="border-t border-slate-300 pt-2 text-right text-lg font-bold text-slate-950">{{ money(grossTotal) }}</dd></dl></div>
            </section>

            <section class="mt-5 grid gap-5 lg:grid-cols-2">
                <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6"><label for="quote-note" class="h2o-label">Quote note</label><textarea id="quote-note" v-model="form.note" rows="6" maxlength="1000" class="h2o-field mt-1 w-full" placeholder="Optional note shown on the quotation"></textarea></div>
                <div v-if="form.type === 'sales'" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6"><label for="quote-apr" class="h2o-label">APR option</label><select id="quote-apr" v-model="form.apr_id" class="h2o-field mt-1 w-full"><option :value="null">No finance illustration</option><option v-for="apr in aprs" :key="apr.id" :value="apr.id">{{ apr.name }}</option></select><div v-if="financePayments.length" class="mt-4 grid gap-3 sm:grid-cols-3"><div v-for="payment in financePayments" :key="payment.term" class="rounded-md border border-sky-200 bg-sky-50 px-3 py-3"><div class="text-xs font-bold uppercase text-sky-800">{{ payment.term }}</div><div class="mt-1 font-bold text-slate-950">{{ money(payment.payment) }} / month</div></div></div></div>
            </section>

            <div class="mt-5 flex flex-wrap items-center gap-3"><button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : mode === 'edit' ? 'Update quote' : 'Create quote' }}</button><Link :href="quote ? `/app/quotes/${quote.id}` : '/app/quotes'" class="h2o-button-secondary">Cancel</Link></div>
        </form>
    </DealerLayout>
</template>
