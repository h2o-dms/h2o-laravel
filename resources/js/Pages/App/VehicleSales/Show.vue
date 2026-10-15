<script setup lang="ts">
import DocuSignDocumentAction from "../../../Components/DocuSignDocumentAction.vue";
import ContactDeposits from "../../../Components/ContactDeposits.vue";
import InvoiceActions from "../../../Components/InvoiceActions.vue";
import EmailMessageEditor from '../../../Components/EmailMessageEditor.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Calculator, CarFront, CreditCard, FileMinus2, FileText, Mail, Pencil, ReceiptText, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';
import VehicleStockDetails from './VehicleStockDetails.vue';

interface Charge { id: number; description: string; net_amount: number; vat_rate: number; vat_amount: number; gross_amount: number }
interface InvoiceLine { id: number; description: string; code: string | null; net_amount: number; vat_amount: number; gross_amount: number; credited_gross: number; remaining_gross: number }
interface CreditNote { id: number; document: string | null; document_date: string | null; reason: string; gross_total: number; is_full_credit: boolean; url: string | null }
interface Cancellation { cancelled_at: string; cancelled_by: string | null; reason: string }
interface Sale {
    id: number; vehicle: string; registration: string | null; stock_number: number | null; status: string;
    date_sold: string; expected_date: string | null; first_registration: string | null; customer: string; customer_url: string | null;
    salesperson: string | null; vehicle_url: string; retail_price: number; discount: number; invoice_price: number;
    vat: number; gross_profit: number; net_profit: number; finance_subsidy: number;
    profit_including_finance_subsidy: number; days_in_stock: number; vat_type: string | null;
    vat_scheme: string | null; payment_partner: string | null; finance_details: Record<string, unknown>;
    quote_deposit_requests: { amount: string; note: string }[]; quote_finance: { apr: string }[];
    odometer: string | null; odometer_type: string | null; warranty_expiry: string | null;
    trade_vehicle: { registration: string; display_name: string; allowance: number; status: string; url: string } | null;
    key_terms: string | null; charges: Charge[]; accessories: { description:string; quantity:string; net_amount:string; vat_amount:string; gross_amount:string }[]; financial: Record<string, unknown> | null;
    invoice: { id: number; label: string; url: string } | null; invoice_lines: InvoiceLine[];
    credit_notes: CreditNote[]; remaining_credit_gross: number; cancellation: Cancellation | null; locked: boolean;
}

const props = defineProps<{
    sale: Sale;
    sale_deposits: { deposits: InstanceType<typeof ContactDeposits>['$props']['deposits']; total: string; action: string | null; default_code: string; request_uuid: string };
    vehicle_details: InstanceType<typeof VehicleStockDetails>['$props']['vehicle'] | null;
    actions: { edit_url: string | null; invoice_url: string | null; sales_sheet_url: string | null; simi_pdf_url: string | null; simi_email_url: string | null; simi_recipient: string | null; credit_note_url: string | null; cancel_url: string | null };
}>();
const page = usePage<AppPageProps>();
const simiOpen = ref(false);
const simiForm = useForm({
    recipient: props.actions.simi_recipient ?? '',
    subject: `SIMI Form - ${props.sale.registration || props.sale.vehicle}`,
    message: `Please find attached the SIMI form for ${props.sale.registration || props.sale.vehicle}.`,
    attachments: [] as File[],
});
const sendSimi = (): void => {
    if (!props.actions.simi_email_url) return;
    simiForm.post(props.actions.simi_email_url, {
        preserveScroll: true,
        onSuccess: () => { simiOpen.value = false; simiForm.reset('attachments'); },
    });
};
const creditOpen = ref(false);
const cancellationOpen = ref(false);
const localDate = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Dublin' }).format(new Date());
const creditForm = useForm({
    document_date: localDate,
    reason: '',
    lines: props.sale.invoice_lines.map((line) => ({
        financial_document_line_id: line.id,
        gross_amount: '0.00',
    })),
});
const creditTotal = computed(() => creditForm.lines.reduce((total, line) => total + Number(line.gross_amount || 0), 0));
const cancellationForm = useForm({ reason: '' });
const cancellationError = (key: string): string | undefined => (cancellationForm.errors as Record<string, string | undefined>)[key];
const money = (value: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(value || 0);
const dateTime = (value: string): string => new Intl.DateTimeFormat('en-IE', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Europe/Dublin',
}).format(new Date(value));
const financialRows = [
    ['Invoice net', 'invoice_net'], ['Invoice VAT', 'invoice_vat'], ['Invoice gross', 'invoice_gross'],
    ['Purchase net', 'purchase_net'], ['Purchase VAT', 'purchase_vat'], ['Total costs net', 'total_cost_net'],
    ['Total costs VAT', 'total_cost_vat'], ['Accounting gross profit', 'accounting_gross_profit'],
    ['Accounting net profit', 'accounting_net_profit'], ['Actual net profit', 'actual_net_profit'],
    ['Finance subsidy', 'finance_subsidy'], ['Profit including finance subsidy', 'profit_including_finance_subsidy'],
];
const statusClass = computed(() => ({
    'awaiting invoice': 'border-amber-200 bg-amber-50 text-amber-800',
    'awaiting approval': 'border-sky-200 bg-sky-50 text-sky-800',
    sold: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    cancelled: 'border-red-200 bg-red-50 text-red-800',
}[props.sale.status] || 'border-slate-200 bg-slate-50 text-slate-700'));
const editLabel = computed(() => props.sale.status === 'awaiting approval' ? 'Review sale' : 'Continue sale');
const cancelLabel = computed(() => props.sale.status === 'sold' ? 'Cancel sale' : 'Unsell');

const fillRemaining = (): void => {
    creditForm.lines.forEach((line, index) => {
        line.gross_amount = props.sale.invoice_lines[index].remaining_gross.toFixed(2);
    });
};

const submitCredit = (): void => {
    if (!props.actions.credit_note_url) return;

    creditForm
        .transform((data) => ({
            ...data,
            lines: data.lines.filter((line) => Number(line.gross_amount) > 0),
        }))
        .post(props.actions.credit_note_url, { preserveScroll: true });
};

const submitCancellation = (): void => {
    if (!props.actions.cancel_url) return;

    cancellationForm.post(props.actions.cancel_url, {
        preserveScroll: true,
        onSuccess: () => {
            cancellationOpen.value = false;
            cancellationForm.reset();
        },
    });
};
</script>

<template>
    <Head :title="`${sale.registration || sale.vehicle} Sale`" />
    <DealerLayout>
        <Link href="/app/sold-stock" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800">
            <ArrowLeft :size="17" /> Back to sold stock
        </Link>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase text-h2o-700">Vehicle Sale #{{ sale.id }}</div>
                <h1 class="mt-1 text-2xl font-bold text-slate-950">{{ sale.vehicle }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ sale.registration }} · Stock {{ sale.stock_number || '-' }} · {{ sale.customer }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a v-if="actions.sales_sheet_url" :href="actions.sales_sheet_url" target="_blank" rel="noopener" class="h2o-button-secondary"><FileText :size="17" /> Sales sheet</a>
                <a v-if="actions.simi_pdf_url" :href="actions.simi_pdf_url" target="_blank" rel="noopener" class="h2o-button-secondary"><FileText :size="17" /> SIMI form</a>
                <button v-if="actions.simi_email_url" type="button" class="h2o-button-secondary" @click="simiOpen = !simiOpen"><Mail :size="17" /> Send SIMI</button>
                <Link v-if="actions.invoice_url" :href="actions.invoice_url" class="h2o-button-secondary">
                    <FileText :size="17" /> {{ sale.invoice?.label || 'Open invoice' }}
                </Link>
                <button v-if="actions.credit_note_url" type="button" class="h2o-button-secondary" @click="creditOpen = true">
                    <FileMinus2 :size="17" /> Create credit note
                </button>
                <button v-if="actions.cancel_url" type="button" class="h2o-button-secondary border-red-300 text-red-700 hover:bg-red-50" @click="cancellationOpen = true">
                    <Ban :size="17" /> {{ cancelLabel }}
                </button>
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-primary">
                    <Pencil :size="17" /> {{ editLabel }}
                </Link>
            </div>
        </div>

        <form v-if="simiOpen && actions.simi_email_url" class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="sendSimi">
            <h2 class="font-bold text-slate-900">Email SIMI form</h2>
            <p class="mt-1 text-sm text-slate-500">The PDF for this vehicle will be attached.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div><label for="simi-recipient" class="h2o-label">Recipient email</label><input id="simi-recipient" v-model="simiForm.recipient" type="email" required class="h2o-field mt-1 w-full"><span v-if="simiForm.errors.recipient" class="h2o-error">{{ simiForm.errors.recipient }}</span></div>
                <div><label for="simi-subject" class="h2o-label">Subject</label><input id="simi-subject" v-model="simiForm.subject" required class="h2o-field mt-1 w-full"><span v-if="simiForm.errors.subject" class="h2o-error">{{ simiForm.errors.subject }}</span></div>
                <EmailMessageEditor v-model="simiForm.message" v-model:attachments="simiForm.attachments" class="sm:col-span-2" :disabled="simiForm.processing" :errors="simiForm.errors" />
            </div>
            <div class="mt-4 flex justify-end"><button type="submit" class="h2o-button-primary" :disabled="simiForm.processing"><Mail :size="17" /> {{ simiForm.processing ? 'Sending...' : 'Send email' }}</button></div>
        </form>

        <!-- <div v-if="sale.locked" class="mt-5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm font-semibold text-sky-900">
            This invoice snapshot is locked. Corrections must be issued through a vehicle credit note.
        </div>
        <div v-else-if="sale.status === 'awaiting invoice'" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            This vehicle is booked and awaiting invoice details. A sales manager or administrator can send it for approval after reviewing the sale.
        </div>
        <div v-else-if="sale.status === 'awaiting approval'" class="mt-5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
            This sale is awaiting approval. A sales manager or administrator can complete the invoice after the final review.
        </div> -->
        <div v-if="sale.cancellation" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-950">
            <div class="font-bold">Sale cancelled by {{ sale.cancellation.cancelled_by || 'Unknown user' }}</div>
            <div class="mt-0.5 text-xs text-red-800">{{ dateTime(sale.cancellation.cancelled_at) }}</div>
            <div class="mt-1.5">{{ sale.cancellation.reason }}</div>
        </div>

        <nav class="mt-5 flex flex-wrap gap-2 text-sm font-semibold" aria-label="Sale sections">
            <a href="#sale-details" class="rounded-md border border-h2o-200 bg-h2o-50 px-3 py-2 text-h2o-900 hover:bg-h2o-100">Sale &amp; invoice</a>
            <a v-if="vehicle_details" href="#vehicle-record" class="rounded-md border border-slate-200 bg-white px-3 py-2 text-slate-700 hover:bg-slate-50">Vehicle &amp; stock history</a>
        </nav>

        <div id="sale-details" class="mt-5 grid scroll-mt-5 gap-5 xl:grid-cols-3">
            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b px-5 py-4"><CarFront :size="19" class="text-h2o-800" /><h2 class="font-bold">Sale details</h2></div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                    <dt class="text-slate-500">Status</dt><dd class="text-right"><span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass">{{ sale.status }}</span></dd>
                    <dt class="text-slate-500">Sale date</dt><dd class="text-right font-semibold">{{ sale.date_sold }}</dd>
                    <dt class="text-slate-500">Expected date</dt><dd class="text-right font-semibold">{{ sale.expected_date || '-' }}</dd>
                    <dt class="text-slate-500">Date of first registration</dt><dd class="text-right font-semibold">{{ sale.first_registration || '-' }}</dd>
                    <dt class="text-slate-500">Customer</dt><dd class="text-right"><Link v-if="sale.customer_url" :href="sale.customer_url" class="font-semibold text-h2o-800">{{ sale.customer }}</Link><span v-else>{{ sale.customer }}</span></dd>
                    <dt class="text-slate-500">Salesperson</dt><dd class="text-right font-semibold">{{ sale.salesperson || '-' }}</dd>
                    <dt class="text-slate-500">Days in stock</dt><dd class="text-right font-semibold">{{ sale.days_in_stock }}</dd>
                    <dt class="text-slate-500">Odometer</dt><dd class="text-right font-semibold">{{ sale.odometer ? `${sale.odometer} ${sale.odometer_type}` : '-' }}</dd>
                    <dt class="text-slate-500">Warranty expiry</dt><dd class="text-right font-semibold">{{ sale.warranty_expiry || '-' }}</dd>
                </dl>
                <div v-if="vehicle_details" class="border-t px-5 py-4"><a href="#vehicle-record" class="font-semibold text-h2o-800">View vehicle &amp; stock history</a></div>
                <div v-else class="border-t px-5 py-4"><Link :href="sale.vehicle_url" class="font-semibold text-h2o-800">Open vehicle details</Link></div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b px-5 py-4"><ReceiptText :size="19" class="text-h2o-800" /><h2 class="font-bold">Invoice</h2></div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                    <dt class="text-slate-500">Retail price</dt><dd class="text-right font-semibold">{{ money(sale.retail_price) }}</dd>
                    <dt class="text-slate-500">Discount</dt><dd class="text-right font-semibold">{{ money(sale.discount) }}</dd>
                    <dt class="text-slate-500">Additional charges</dt><dd class="text-right font-semibold">{{ money(sale.charges.reduce((sum, item) => sum + item.gross_amount, 0) + sale.accessories.reduce((sum, item) => sum + Number(item.gross_amount), 0)) }}</dd>
                    <dt class="border-t pt-3 font-bold">{{ sale.invoice ? 'Invoice gross' : 'Expected invoice gross' }}</dt><dd class="border-t pt-3 text-right text-lg font-bold">{{ money(sale.invoice_price) }}</dd>
                    <template v-if="sale.invoice">
                        <dt class="text-slate-500">Credited</dt><dd class="text-right font-semibold">{{ money(sale.invoice_price - sale.remaining_credit_gross) }}</dd>
                        <dt class="text-slate-500">Remaining</dt><dd class="text-right font-semibold">{{ money(sale.remaining_credit_gross) }}</dd>
                    </template>
                    <dt class="text-slate-500">VAT type</dt><dd class="text-right font-semibold">{{ sale.vat_type || '-' }}</dd>
                    <dt class="text-slate-500">VAT scheme</dt><dd class="text-right font-semibold capitalize">{{ sale.vat_scheme || '-' }}</dd>
                </dl>
                <div v-if="sale.accessories.length" class="border-t px-5 py-4"><h3 class="mb-2 font-bold text-slate-900">Accessories</h3><div v-for="(accessory,index) in sale.accessories" :key="index" class="flex justify-between gap-3 py-1 text-sm"><span>{{ Number(accessory.quantity) }} × {{ accessory.description }}</span><strong>{{ money(Number(accessory.gross_amount)) }}</strong></div></div>
                <div v-if="sale.charges.length" class="border-t px-5 py-4">
                    <div v-for="charge in sale.charges" :key="charge.id" class="flex justify-between py-1 text-sm">
                        <span>{{ charge.description }} <small class="text-slate-500">({{ charge.vat_rate }}% VAT)</small></span><strong>{{ money(charge.gross_amount) }}</strong>
                    </div>
                </div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b px-5 py-4"><CreditCard :size="19" class="text-h2o-800" /><h2 class="font-bold">Payment</h2></div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                    <dt class="text-slate-500">Finance partner</dt><dd class="text-right font-semibold">{{ sale.payment_partner || '-' }}</dd>
                    <template v-for="(finance, index) in sale.quote_finance" :key="`quote-finance-${index}`"><dt class="text-slate-500">Quote finance illustration</dt><dd class="text-right font-semibold">{{ finance.apr }}</dd></template>
                    <template v-for="(deposit, index) in sale.quote_deposit_requests" :key="`deposit-${index}`"><dt class="text-slate-500">Requested deposit (not received)</dt><dd class="text-right font-semibold">{{ money(Number(deposit.amount)) }}</dd></template>
                    <template v-for="(value, key) in sale.finance_details" :key="key"><dt class="text-slate-500 capitalize">{{ String(key).replaceAll('_', ' ') }}</dt><dd class="text-right font-semibold">{{ value || '-' }}</dd></template>
                    <dt class="text-slate-500">Finance subsidy</dt><dd class="text-right font-semibold">{{ money(sale.finance_subsidy) }}</dd>
                    <dt class="text-slate-500">Trade-in</dt><dd class="text-right"><Link v-if="sale.trade_vehicle" :href="sale.trade_vehicle.url" class="font-semibold text-h2o-800">{{ sale.trade_vehicle.registration }}</Link><span v-else>-</span></dd>
                    <template v-if="sale.trade_vehicle">
                        <dt class="text-slate-500">Trade-in vehicle</dt><dd class="text-right font-semibold">{{ sale.trade_vehicle.display_name }}</dd>
                        <dt class="text-slate-500">Trade-in status</dt><dd class="text-right font-semibold capitalize">{{ sale.trade_vehicle.status === 'tradein' ? 'Trade in' : sale.trade_vehicle.status }}</dd>
                        <dt class="text-slate-500">Trade-in allowance</dt><dd class="text-right font-semibold">{{ money(sale.trade_vehicle.allowance) }}</dd>
                        <dt class="border-t pt-3 font-bold">Balance after trade-in</dt><dd class="border-t pt-3 text-right text-lg font-bold">{{ money(sale.invoice_price - sale.trade_vehicle.allowance) }}</dd>
                    </template>
                </dl>
            </section>
        </div>

        <VehicleStockDetails v-if="vehicle_details" :vehicle="vehicle_details" :sale-date="sale.date_sold" :sale-status="sale.status" :vehicle-url="sale.vehicle_url" />

        <section v-if="sale.invoice_lines.length" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4"><h2 class="font-bold text-slate-900">Invoice lines</h2><Link v-if="actions.invoice_url" :href="actions.invoice_url" class="text-sm font-semibold text-h2o-800">Open full invoice</Link></div>
            <div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500"><tr><th class="px-5 py-3">Description</th><th class="px-5 py-3 text-right">Net</th><th class="px-5 py-3 text-right">VAT</th><th class="px-5 py-3 text-right">Gross</th><th class="px-5 py-3 text-right">Credited</th><th class="px-5 py-3 text-right">Remaining</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="line in sale.invoice_lines" :key="line.id"><td class="px-5 py-3"><div class="font-semibold text-slate-900">{{ line.description }}</div><div v-if="line.code" class="text-xs text-slate-500">{{ line.code }}</div></td><td class="px-5 py-3 text-right">{{ money(line.net_amount) }}</td><td class="px-5 py-3 text-right">{{ money(line.vat_amount) }}</td><td class="px-5 py-3 text-right font-bold">{{ money(line.gross_amount) }}</td><td class="px-5 py-3 text-right">{{ money(line.credited_gross) }}</td><td class="px-5 py-3 text-right font-bold">{{ money(line.remaining_gross) }}</td></tr></tbody></table></div>
        </section>

        <section v-if="sale.credit_notes.length" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center gap-3 border-b px-5 py-4"><FileMinus2 :size="19" class="text-h2o-800" /><h2 class="font-bold">Customer credit notes</h2></div>
            <div class="divide-y divide-slate-100">
                <Link v-for="credit in sale.credit_notes" :key="credit.id" :href="credit.url || '#'" class="grid gap-2 px-5 py-4 hover:bg-slate-50 sm:grid-cols-[9rem_1fr_9rem]">
                    <div><div class="font-bold text-h2o-800">{{ credit.document || `Credit #${credit.id}` }}</div><div class="text-xs text-slate-500">{{ credit.document_date }}</div></div>
                    <div class="text-sm text-slate-600">{{ credit.reason }}</div>
                    <div class="text-right"><div class="font-bold">{{ money(credit.gross_total) }}</div><div v-if="credit.is_full_credit" class="text-xs font-bold text-amber-700">Full credit</div></div>
                </Link>
            </div>
        </section>

        <section v-if="sale.financial" class="mt-5 rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center gap-3 border-b px-5 py-4"><Calculator :size="19" class="text-h2o-800" /><div><h2 class="font-bold">Stored financial calculation</h2><p class="text-xs text-slate-500">Authoritative snapshot used by stock and profitability reporting.</p></div></div>
            <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-4"><div v-for="item in financialRows" :key="item[1]" class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">{{ item[0] }}</dt><dd class="mt-1 text-lg font-bold text-slate-950">{{ money(Number(sale.financial[item[1]] || 0)) }}</dd></div></dl>
        </section>
        <section v-if="sale.key_terms" class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold">Key terms</h2><p class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ sale.key_terms }}</p></section>

        <div v-if="creditOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4" @click.self="creditOpen = false">
            <form class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-lg bg-white shadow-2xl" @submit.prevent="submitCredit">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b bg-white px-5 py-4"><div><h2 class="font-bold text-slate-950">Create customer credit note</h2><p class="text-xs text-slate-500">Available invoice balance {{ money(sale.remaining_credit_gross) }}</p></div><button type="button" class="grid size-9 place-items-center rounded-md hover:bg-slate-100" title="Close" @click="creditOpen = false"><X :size="18" /></button></div>
                <div class="space-y-5 p-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="h2o-label">Document date</label><input v-model="creditForm.document_date" type="date" required class="h2o-field mt-1 w-full"><span v-if="creditForm.errors.document_date" class="h2o-error">{{ creditForm.errors.document_date }}</span></div>
                        <div><label class="h2o-label">Reason</label><input v-model="creditForm.reason" required maxlength="1000" class="h2o-field mt-1 w-full"><span v-if="creditForm.errors.reason" class="h2o-error">{{ creditForm.errors.reason }}</span></div>
                    </div>
                    <div class="overflow-x-auto rounded-md border"><table class="min-w-[720px] w-full text-sm"><thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500"><tr><th class="px-4 py-3">Invoice line</th><th class="px-4 py-3 text-right">Original</th><th class="px-4 py-3 text-right">Remaining</th><th class="px-4 py-3 text-right">Credit gross</th></tr></thead><tbody class="divide-y"><tr v-for="(line, index) in sale.invoice_lines" :key="line.id"><td class="px-4 py-3"><div class="font-semibold">{{ line.description }}</div><div class="text-xs text-slate-500">{{ line.code || '' }}</div></td><td class="px-4 py-3 text-right">{{ money(line.gross_amount) }}</td><td class="px-4 py-3 text-right">{{ money(line.remaining_gross) }}</td><td class="px-4 py-3 text-right"><input v-model="creditForm.lines[index].gross_amount" type="number" min="0" :max="line.remaining_gross" step="0.01" :disabled="line.remaining_gross <= 0" class="h2o-field w-32 text-right disabled:bg-slate-100"></td></tr></tbody></table></div>
                    <span v-if="creditForm.errors.lines" class="h2o-error">{{ creditForm.errors.lines }}</span>
                    <div v-for="(message, key) in creditForm.errors" :key="key"><span v-if="String(key).startsWith('lines.')" class="h2o-error block">{{ message }}</span></div>
                </div>
                <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t bg-slate-50 px-5 py-4"><div><div class="text-xs font-bold uppercase text-slate-500">Credit total</div><div class="text-lg font-bold">{{ money(creditTotal) }}</div></div><div class="flex gap-2"><button type="button" class="h2o-button-secondary" @click="fillRemaining">Credit all remaining</button><button type="button" class="h2o-button-secondary" @click="creditOpen = false">Cancel</button><button type="submit" class="h2o-button-primary" :disabled="creditForm.processing || creditTotal <= 0"><FileMinus2 :size="17" /> {{ creditForm.processing ? 'Posting...' : 'Post credit note' }}</button></div></div>
            </form>
        </div>

        <div v-if="cancellationOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4" @click.self="cancellationOpen = false">
            <form class="w-full max-w-xl rounded-lg bg-white shadow-2xl" @submit.prevent="submitCancellation">
                <div class="flex items-center justify-between border-b px-5 py-4">
                    <div><h2 class="font-bold text-slate-950">{{ sale.status === 'sold' ? 'Cancel vehicle sale' : 'Unsell vehicle' }}</h2><p class="text-xs text-slate-500">The vehicle returns to stock and its trade-in is archived.</p></div>
                    <button type="button" class="grid size-9 place-items-center rounded-md hover:bg-slate-100" title="Close" @click="cancellationOpen = false"><X :size="18" /></button>
                </div>
                <div class="p-5">
                    <label class="h2o-label">Cancellation reason</label>
                    <textarea v-model="cancellationForm.reason" required maxlength="1000" rows="4" class="h2o-field mt-1 w-full"></textarea>
                    <span v-if="cancellationForm.errors.reason" class="h2o-error">{{ cancellationForm.errors.reason }}</span>
                    <span v-if="cancellationError('sale')" class="h2o-error">{{ cancellationError('sale') }}</span>
                </div>
                <div class="flex justify-end gap-2 border-t bg-slate-50 px-5 py-4">
                    <button type="button" class="h2o-button-secondary" @click="cancellationOpen = false">Keep sale</button>
                    <button type="submit" class="h2o-button-primary bg-red-700 hover:bg-red-800" :disabled="cancellationForm.processing">
                        <Ban :size="17" /> {{ cancellationForm.processing ? 'Cancelling...' : 'Confirm cancellation' }}
                    </button>
                </div>
            </form>
        </div>
    <InvoiceActions type="vehicle_sale" :id="sale.id" :available="sale.status === 'sold'" />
    <ContactDeposits :deposits="sale_deposits.deposits" :total="sale_deposits.total" :action="sale_deposits.action" :default-code="sale_deposits.default_code" :request-uuid="sale_deposits.request_uuid" for-sale />
        <DocuSignDocumentAction v-if="actions.simi_pdf_url" type="simi" :source-id="sale.id" :recipient-name="sale.customer" :recipient-email="actions.simi_recipient ?? undefined" class="mt-6" />
    </DealerLayout>
</template>
