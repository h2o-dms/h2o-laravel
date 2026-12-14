<script setup lang="ts">
import VehiclePurchaseXero from "../../../Components/VehiclePurchaseXero.vue";
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArrowLeft, BriefcaseBusiness, CarFront, CircleDollarSign, Download, FileMinus2, FileText, Mail, NotebookPen, Pencil, Plus, ReceiptText, Trash2, Upload, UserSearch, Wrench } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import CustomFieldsDisplay from '../../../Components/CustomFieldsDisplay.vue';
import VehicleWebsiteDetails, { type WebsiteDetails } from '../../../Components/VehicleWebsiteDetails.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface VehicleDetail {
    id: number;
    custom_fields: Record<string, unknown>;
    stock_number: number;
    registration: string;
    display_name: string;
    status: string;
    status_label: string;
    year: number | null;
    image: string | null;
    odometer: number | null;
    odometer_type: string | null;
    ready_for_sale: boolean;
    advertise: boolean;
    retail_price: number;
    date_bought: string | null;
    days_in_stock: number | null;
    vehicle_category: string | null;
    stock_list: string | null;
    chassis: string;
    reg_book: string;
    colour: string | null;
    engine: string | null;
    emissions: string | null;
    body: string | null;
    fuel: string | null;
    first_reg: string | null;
    nct_expiry: string | null;
    original_registration: string | null;
    owners: string | null;
    doors: string | null;
    bhp: string | null;
    mpg: string | null;
    seats: string | null;
    road_tax: string | null;
    tax_class: string | null;
    transmission: string | null;
    key_location_text: string | null;
    key_position: number | null;
    imported: boolean;
    trade_in: boolean;
    price_check: string | null;
    price_check_days: number | null;
    last_price_check: string | null;
    vehicle_description: string | null;
    website: WebsiteDetails;
    created_date: string | null;
    added_by: string | null;
    import_data: Record<string, string | number | null>;
    archive: {
        reason: string | null;
        by: string | null;
    };
    supplier_credit_note: {
        document: string | null;
        document_date: string | null;
        supplier_reference: string | null;
        reason: string;
        gross_total: number;
        url: string | null;
    } | null;
    purchase: PurchaseDetails | null;
    accounting: AccountingDetails | null;
    invoice: InvoiceDetails | null;
    permissions: {
        can_view_purchase_accounting: boolean;
        can_view_invoice: boolean;
    };
    demo_source_url: string | null;
    demo_vehicles: { id: number; stock_number: string | number; url: string }[];
    applied_costs: AppliedCost[];
    job_cards: JobCardSummary[];
    documents: VehicleDocument[];
    viewed_by_leads: ViewingLead[];
    notes: VehicleNote[];
    counts: {
        job_cards: number;
        costs: number;
        documents: number;
        leads: number;
        notes: number;
    };
}

interface LinkedRecord {
    id: number | null;
    name: string;
    url: string | null;
}

interface VatSummary {
    id: number;
    name: string;
    rate: number;
    scheme: string;
}

interface PurchaseDetails {
    date_purchased: string | null;
    supplier: (LinkedRecord & { source: string }) | null;
    supplier_reference: string | null;
    vat_type: VatSummary | null;
    price_excluding_vat: number;
    price_including_vat: number;
    vat_content: number;
    applied_costs_excluding_vat: number;
    applied_costs_vat: number;
    applied_costs_including_vat: number;
    cost_excluding_taxes: number;
    cost_including_taxes: number;
    imported: boolean;
    original_registration: string | null;
    import_currency: string | null;
    foreign_currency_price: number | null;
    exchange_rate: string | number | null;
    xero_purchase_id: string | null;
}

interface AccountingDetails {
    source: 'inventory' | 'legacy_snapshot' | 'normalized';
    calculated_at: string | null;
    stocking_balance: number | null;
    vehicle_equity: number | null;
    purchase_price_excluding_vat: number;
    purchase_vat_content: number;
    cost_excluding_taxes: number;
    total_cost_vat: number;
    total_cost_including_taxes: number;
    accounting_gross_profit: number | null;
    accounting_gross_profit_percentage: number | null;
    accounting_vat_payable: number | null;
    accounting_net_profit: number | null;
    accounting_net_profit_percentage: number | null;
    actual_net_profit: number | null;
    actual_net_profit_percentage: number | null;
    finance_subsidy: number | null;
    profit_including_finance_subsidy: number | null;
    balance_due: number | null;
}

interface InvoiceDetails {
    sale_id: number;
    status: string;
    status_label: string;
    date_sold: string | null;
    sale_date: string | null;
    expected_date: string | null;
    customer: LinkedRecord;
    salesperson: string | null;
    payment_method: string | null;
    vat_type: VatSummary | null;
    vat_scheme: string | null;
    warranty_expiry: string | null;
    invoice_price_excluding_tax: number;
    invoice_vat: number;
    invoice_price_including_tax: number;
    discount: number;
    trade_in_vehicle: { id: number; registration: string; purchase_price: number; url: string } | null;
    deposit_total: number;
    balance_due: number;
    finance: {
        finance_type: string | null;
        repayment: number | null;
        term: string | number | null;
        apr: string | number | null;
        buy_back: number | null;
        settlement: number;
        settlement_notes: string | null;
        cash_deposit: number;
        bank_reference_number: string | null;
    };
    odometer: string | null;
    odometer_type: string | null;
    company: string | null;
    recorded_at: string | null;
    recorded_by: string | null;
    xero_invoice_id: string | null;
    calculation_source: 'legacy_snapshot' | 'normalized';
    charges: Array<{
        id: number;
        description: string;
        net_amount: number;
        vat_rate: number;
        vat_amount: number;
        gross_amount: number;
    }>;
}

interface AppliedCost {
    source_url: string | null; can_edit: boolean; can_reverse: boolean;
    id: number;
    is_internal_warranty: boolean;
    name: string;
    category: string;
    category_label: string;
    description: string | null;
    net_amount: string;
    vat_rate: string;
    vat_amount: string;
    gross_amount: string;
    date_applied: string | null;
    applied_by: string;
    status: string;
}

interface JobCardSummary {
    id: number;
    number: number;
    date: string | null;
    status: string;
    status_label: string;
    priority: string | null;
    total: number;
}

interface VehicleDocument {
    id: number;
    name: string;
    mime: string | null;
    size: number | null;
    created_at: string | null;
    created_by: string | null;
    download_url: string;
}

interface ViewingLead {
    id: number;
    lead_id: number;
    name: string;
    status: string;
    status_label: string;
    saved_at: string | null;
    url: string;
}

interface VehicleNote {
    id: number;
    content: string;
    author: string;
    created_at: string | null;
}

interface RelatedDelete {
    type: 'note' | 'document';
    name: string;
    url: string;
}

const props = defineProps<{
    vehicle: VehicleDetail;
    demo_url: string | null;
    actions: {
        edit_url: string | null;
        sell_url: string | null;
        sell_label: string | null;
        job_card_create_url: string | null;
        supplier_invoice_xero_url: string | null;
        archive_url: string | null;
        supplier_credit_note_url: string | null;
        cost_create_url: string | null;
        note_store_url: string | null;
        document_store_url: string | null;
        price_check_url: string | null;
        sales_sheet_url: string | null;
        simi_pdf_url: string | null;
        simi_send_url: string | null;
    };
}>();

const page = usePage<AppPageProps>();
const archiveDialogOpen = ref(false);
const reviewSupplierInvoice = new URLSearchParams(window.location.search).has('supplier_invoice');
const supplierInvoiceXeroOpen = ref(reviewSupplierInvoice);
const archiveForm = useForm({ reason: '' });
const supplierCreditDialogOpen = ref(false);
const supplierCreditForm = useForm({
    document_date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Dublin' }).format(new Date()),
    supplier_reference: '',
    reason: '',
});
const supplierCreditError = (key: string): string | undefined => (supplierCreditForm.errors as Record<string, string | undefined>)[key];
const selectedAppliedCost = ref<AppliedCost | null>(null);
const reverseCostForm = useForm({ reason: '' });
const noteForm = useForm({ content: '' });
const documentForm = useForm<{ name: string; file: File | null }>({ name: '', file: null });
const documentInput = ref<HTMLInputElement | null>(null);
const pendingRelatedDelete = ref<RelatedDelete | null>(null);
const relatedDeleteForm = useForm({});
const priceCheckForm = useForm({});

const appliedCostTotals = computed(() => props.vehicle.applied_costs.reduce((totals, cost) => ({
    net: totals.net + Number(cost.net_amount),
    vat: totals.vat + Number(cost.vat_amount),
    gross: totals.gross + Number(cost.gross_amount),
}), { net: 0, vat: 0, gross: 0 }));

const vehicleDetailItems = computed(() => [
    { label: 'Vehicle stock number', value: props.vehicle.stock_number },
    { label: 'Registration', value: props.vehicle.registration },
    { label: 'Vehicle category', value: props.vehicle.vehicle_category },
    { label: 'Stock list', value: props.vehicle.stock_list },
    { label: 'Days in stock', value: props.vehicle.days_in_stock },
    { label: 'Registration year', value: props.vehicle.year },
    { label: 'Date of first registration', value: formatDate(props.vehicle.first_reg) },
    { label: 'Original registration', value: props.vehicle.original_registration },
    { label: 'Odometer', value: formatOdometer(props.vehicle.odometer, props.vehicle.odometer_type) },
    { label: 'Chassis / VIN', value: props.vehicle.chassis },
    { label: 'Fuel type', value: props.vehicle.fuel },
    { label: 'CO2 emissions', value: props.vehicle.emissions },
    { label: 'Engine CC', value: props.vehicle.engine },
    { label: 'Colour', value: props.vehicle.colour },
    { label: 'Body type', value: props.vehicle.body },
    { label: 'Transmission', value: props.vehicle.transmission },
    { label: 'Reg book number', value: props.vehicle.reg_book },
    { label: 'NCT expiry', value: formatDate(props.vehicle.nct_expiry) },
    { label: 'Number of owners', value: props.vehicle.owners },
    { label: 'Number of doors', value: props.vehicle.doors },
    { label: 'Number of seats', value: props.vehicle.seats },
    { label: 'Engine BHP', value: props.vehicle.bhp },
    { label: 'MPG', value: props.vehicle.mpg },
    { label: 'Road tax', value: props.vehicle.road_tax },
    { label: 'Tax class', value: props.vehicle.tax_class },
    { label: 'Key location', value: props.vehicle.key_location_text },
    { label: 'Price checker', value: titleCase(props.vehicle.price_check) },
    { label: 'Last price check', value: formatDate(props.vehicle.last_price_check) },
    { label: 'Ready for sale', value: props.vehicle.ready_for_sale ? 'Yes' : 'No' },
    { label: 'Advertised', value: props.vehicle.advertise ? 'Yes' : 'No' },
    { label: 'Imported', value: props.vehicle.imported ? 'Yes' : 'No' },
    { label: 'Trade in', value: props.vehicle.trade_in ? 'Yes' : 'No' },
    { label: 'Added by', value: props.vehicle.added_by },
    { label: 'Added at', value: formatDate(props.vehicle.created_date) },
]);

const hasFinanceDetails = computed(() => {
    const finance = props.vehicle.invoice?.finance;

    return Boolean(finance && (
        finance.finance_type
        || finance.repayment !== null
        || finance.term
        || finance.apr
        || finance.buy_back !== null
        || finance.settlement
        || finance.cash_deposit
        || finance.settlement_notes
        || finance.bank_reference_number
    ));
});

const openArchiveDialog = (): void => {
    archiveForm.reset();
    archiveForm.clearErrors();
    archiveDialogOpen.value = true;
};

const closeArchiveDialog = (): void => {
    if (!archiveForm.processing) {
        archiveDialogOpen.value = false;
    }
};

const archiveVehicle = (): void => {
    if (!props.actions.archive_url) {
        return;
    }

    archiveForm.patch(props.actions.archive_url, {
        preserveScroll: true,
        onSuccess: () => {
            archiveDialogOpen.value = false;
            archiveForm.reset();
        },
    });
};

const openSupplierCreditDialog = (): void => {
    supplierCreditForm.reset();
    supplierCreditForm.clearErrors();
    supplierCreditDialogOpen.value = true;
};

const closeSupplierCreditDialog = (): void => {
    if (!supplierCreditForm.processing) {
        supplierCreditDialogOpen.value = false;
    }
};

const postSupplierCreditNote = (): void => {
    if (!props.actions.supplier_credit_note_url || supplierCreditForm.processing) {
        return;
    }

    supplierCreditForm.post(props.actions.supplier_credit_note_url, {
        preserveScroll: true,
        onSuccess: () => {
            supplierCreditDialogOpen.value = false;
            supplierCreditForm.reset();
        },
    });
};

const openReverseCostDialog = (cost: AppliedCost): void => {
    reverseCostForm.reset();
    reverseCostForm.clearErrors();
    selectedAppliedCost.value = cost;
};

const closeReverseCostDialog = (): void => {
    if (!reverseCostForm.processing) {
        selectedAppliedCost.value = null;
    }
};

const reverseAppliedCost = (): void => {
    if (!selectedAppliedCost.value) {
        return;
    }

    reverseCostForm.patch(`/app/vehicles/${props.vehicle.id}/costs/${selectedAppliedCost.value.id}/reverse`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedAppliedCost.value = null;
            reverseCostForm.reset();
        },
    });
};

const addNote = (): void => {
    if (!props.actions.note_store_url) {
        return;
    }

    noteForm.post(props.actions.note_store_url, {
        preserveScroll: true,
        onSuccess: () => noteForm.reset(),
    });
};

const selectDocument = (event: Event): void => {
    documentForm.file = (event.currentTarget as HTMLInputElement).files?.[0] ?? null;
};

const uploadDocument = (): void => {
    if (!props.actions.document_store_url) {
        return;
    }

    documentForm.post(props.actions.document_store_url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            documentForm.reset();

            if (documentInput.value) {
                documentInput.value.value = '';
            }
        },
    });
};

const openRelatedDelete = (type: RelatedDelete['type'], id: number, name: string): void => {
    pendingRelatedDelete.value = {
        type,
        name,
        url: type === 'note'
            ? `/app/vehicles/${props.vehicle.id}/notes/${id}`
            : `/app/vehicles/${props.vehicle.id}/documents/${id}`,
    };
};

const closeRelatedDelete = (): void => {
    if (!relatedDeleteForm.processing) {
        pendingRelatedDelete.value = null;
    }
};

const deleteRelated = (): void => {
    if (!pendingRelatedDelete.value) {
        return;
    }

    relatedDeleteForm.delete(pendingRelatedDelete.value.url, {
        preserveScroll: true,
        onSuccess: () => {
            pendingRelatedDelete.value = null;
        },
    });
};

const formatCurrency = (value: number | null): string => value === null ? '-' : new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(value);

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const formatDateTime = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const displayValue = (value: unknown): string | number => value === null || value === undefined || value === ''
    ? '-'
    : String(value);

const titleCase = (value: string | null): string => value
    ? value.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
    : '-';

const formatPercentage = (value: number | null): string => value === null ? '-' : `${value.toFixed(2)}%`;

const formatFileSize = (value: number | null): string => {
    if (value === null) {
        return '-';
    }

    if (value < 1024) {
        return `${value} B`;
    }

    if (value < 1024 * 1024) {
        return `${(value / 1024).toFixed(1)} KB`;
    }

    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
};

const moneyTone = (value: number | null): string => value !== null && value < 0
    ? 'text-red-700'
    : 'text-slate-900';

const formatOdometer = (value: number | null, unit: string | null): string => {
    if (value === null || !unit) {
        return '-';
    }

    const formatter = new Intl.NumberFormat('en-IE', { maximumFractionDigits: 0 });

    if (unit === 'm') {
        return `${formatter.format(value)} mi | ${formatter.format(value * 1.60934)} km`;
    }

    return `${formatter.format(value)} km | ${formatter.format(value / 1.60934)} mi`;
};

const statusClass = (status: string): string => ({
    stock: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    'awaiting invoice': 'border-amber-200 bg-amber-50 text-amber-800',
    'awaiting approval': 'border-sky-200 bg-sky-50 text-sky-800',
    sold: 'border-violet-200 bg-violet-50 text-violet-800',
    archived: 'border-slate-200 bg-slate-100 text-slate-700',
}[status] ?? 'border-slate-200 bg-slate-50 text-slate-700');

const hideBrokenImage = (event: Event): void => {
    (event.currentTarget as HTMLImageElement).classList.add('hidden');
};

const priceCheckerClass = (status: string | null): string => ({
    green: 'bg-emerald-600 text-white ring-emerald-200',
    orange: 'bg-amber-500 text-white ring-amber-200',
    red: 'bg-red-600 text-white ring-red-200',
    x: 'bg-slate-300 text-slate-600 ring-slate-200',
}[status ?? ''] ?? 'bg-slate-300 text-slate-600 ring-slate-200');

const confirmPriceCheck = (): void => {
    if (!props.actions.price_check_url) {
        return;
    }

    priceCheckForm.patch(props.actions.price_check_url, { preserveScroll: true });
};
</script>

<template>
    <Head :title="vehicle.registration" />

    <DealerLayout>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Link href="/app/vehicles" class="mb-2 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
                    <ArrowLeft :size="17" />
                    Current stock
                </Link>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold text-slate-950">{{ vehicle.display_name }}</h1>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass(vehicle.status)">
                        {{ vehicle.status_label }}
                    </span>
                </div>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
                    <span class="font-bold text-slate-700">{{ vehicle.registration }}</span>
                    <span>Stock #{{ vehicle.stock_number }}</span>
                    <span v-if="vehicle.vehicle_category">{{ vehicle.vehicle_category }}</span>
                    <span v-if="vehicle.stock_list">{{ vehicle.stock_list }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="actions.job_card_create_url" :href="actions.job_card_create_url" class="h2o-button-secondary"><Wrench :size="17" /> Create job card</Link>
                <button v-if="actions.supplier_invoice_xero_url" type="button" class="h2o-button-secondary" :aria-expanded="supplierInvoiceXeroOpen" aria-controls="supplier-invoice-xero" @click="supplierInvoiceXeroOpen = !supplierInvoiceXeroOpen"><Upload :size="17" /> Resend Supplier Invoice To Xero</button>
                <a v-if="actions.sales_sheet_url" :href="actions.sales_sheet_url" target="_blank" rel="noopener" class="h2o-button-secondary"><FileText :size="17" /> Sales sheet</a>
                <a v-if="actions.simi_pdf_url" :href="actions.simi_pdf_url" target="_blank" rel="noopener" class="h2o-button-secondary"><FileText :size="17" /> SIMI form</a>
                <Link v-if="actions.simi_send_url" :href="actions.simi_send_url" class="h2o-button-secondary"><Mail :size="17" /> Send SIMI</Link>
                <button
                    v-if="actions.price_check_url"
                    type="button"
                    class="h2o-button-secondary"
                    :disabled="priceCheckForm.processing"
                    title="Confirm that the vehicle price was checked today"
                    @click="confirmPriceCheck"
                >
                    <span class="grid size-7 place-items-center rounded-full text-[10px] font-bold ring-2" :class="priceCheckerClass(vehicle.price_check)">
                        {{ vehicle.price_check_days ?? '' }}
                    </span>
                    Confirm price check
                </button>
                <Link v-if="actions.sell_url" :href="actions.sell_url" class="h2o-button-primary">
                    <CircleDollarSign :size="17" />
                    {{ actions.sell_label || 'Sell vehicle' }}
                </Link>
                <button v-if="actions.archive_url" type="button" class="h2o-button-secondary" @click="openArchiveDialog">
                    <Archive :size="17" />
                    Archive
                </button>
                <button v-if="actions.supplier_credit_note_url" type="button" class="h2o-button-secondary" @click="openSupplierCreditDialog">
                    <FileMinus2 :size="17" />
                    Return to supplier
                </button>
                <div v-if="vehicle.demo_source_url || vehicle.demo_vehicles.length" class="flex flex-wrap items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950">
                    <strong>Demo</strong>
                    <Link v-if="vehicle.demo_source_url" :href="vehicle.demo_source_url" class="underline">Original demo sale</Link>
                    <Link v-for="demo in vehicle.demo_vehicles" :key="demo.id" :href="demo.url" class="underline">Repurchased as stock #{{ demo.stock_number }}</Link>
                </div>
                <Link v-if="demo_url" :href="demo_url" class="h2o-button-secondary">Make demo</Link>
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-primary">
                    <Pencil :size="17" />
                    Edit vehicle
                </Link>
            </div>
        </div>

        <VehiclePurchaseXero v-if="supplierInvoiceXeroOpen && actions.supplier_invoice_xero_url" id="supplier-invoice-xero" :url="actions.supplier_invoice_xero_url" :allow-management="page.props.auth.can.manage_integrations" :review="reviewSupplierInvoice" class="mt-5" />

        <div v-if="vehicle.status === 'archived'" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <div class="font-bold">This vehicle is archived.</div>
            <div v-if="vehicle.archive.reason" class="mt-1">{{ vehicle.archive.reason }}</div>
            <div v-if="vehicle.archive.by" class="mt-1 text-xs text-amber-800">Archived by {{ vehicle.archive.by }}</div>
        </div>

        <div v-if="vehicle.supplier_credit_note" class="mt-5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-bold">Returned to supplier on {{ vehicle.supplier_credit_note.document || 'supplier credit note' }}</div>
                    <div class="mt-1 text-xs text-sky-800">{{ formatDate(vehicle.supplier_credit_note.document_date) }}<template v-if="vehicle.supplier_credit_note.supplier_reference"> | Ref {{ vehicle.supplier_credit_note.supplier_reference }}</template></div>
                    <div class="mt-1">{{ vehicle.supplier_credit_note.reason }}</div>
                </div>
                <Link v-if="vehicle.supplier_credit_note.url" :href="vehicle.supplier_credit_note.url" class="h2o-button-secondary">Open {{ vehicle.supplier_credit_note.document }}</Link>
            </div>
        </div>

        <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="grid md:grid-cols-[20rem_minmax(0,1fr)]">
                        <div class="relative grid min-h-64 place-items-center overflow-hidden bg-slate-100 text-slate-300 md:min-h-full">
                            <CarFront :size="64" :stroke-width="1.4" />
                            <img
                                v-if="vehicle.image"
                                :src="vehicle.image"
                                :alt="vehicle.display_name"
                                class="absolute inset-0 size-full object-cover"
                                @error="hideBrokenImage"
                            >
                        </div>
                        <div class="grid gap-px bg-slate-200 sm:grid-cols-2">
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Retail price</div>
                                <div class="mt-2 whitespace-nowrap text-lg font-bold text-slate-950">{{ formatCurrency(vehicle.retail_price) }}</div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Mileage</div>
                                <div class="mt-2 text-lg font-bold text-slate-950">
                                    {{ vehicle.odometer?.toLocaleString('en-IE') ?? '-' }}
                                    <span v-if="vehicle.odometer" class="text-sm font-semibold uppercase text-slate-500">{{ vehicle.odometer_type }}</span>
                                </div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Purchased</div>
                                <div class="mt-2 text-lg font-bold text-slate-900">{{ formatDate(vehicle.date_bought) }}</div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Readiness</div>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vehicle.ready_for_sale ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600'">
                                        {{ vehicle.ready_for_sale ? 'Ready for sale' : 'Not ready' }}
                                    </span>
                                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vehicle.advertise ? 'border-h2o-200 bg-h2o-50 text-h2o-900' : 'border-slate-200 bg-slate-50 text-slate-600'">
                                        {{ vehicle.advertise ? 'Advertised' : 'Not advertised' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Vehicle details</h2>
                    </div>
                    <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="item in vehicleDetailItems" :key="item.label" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                            <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ displayValue(item.value) }}</dd>
                        </div>
                    </dl>
                </section>

                <VehicleWebsiteDetails :website="vehicle.website" />

                <section v-if="vehicle.purchase" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Purchase &amp; cost details</h2>
                        <span v-if="vehicle.purchase.xero_purchase_id" class="text-xs font-semibold text-slate-500">
                            Xero {{ vehicle.purchase.xero_purchase_id }}
                        </span>
                    </div>
                    <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Date purchased</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-800">{{ formatDate(vehicle.purchase.date_purchased) }}</dd>
                        </div>
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Supplier</dt>
                            <dd class="mt-1 text-sm font-semibold">
                                <span v-if="vehicle.purchase.supplier?.source === 'trade_in'" class="mr-1 text-slate-500">Trade in:</span>
                                <Link v-if="vehicle.purchase.supplier?.url" :href="vehicle.purchase.supplier.url" class="text-h2o-800 hover:text-h2o-950">
                                    {{ vehicle.purchase.supplier.name }}
                                </Link>
                                <span v-else class="text-slate-800">{{ vehicle.purchase.supplier?.name || '-' }}</span>
                            </dd>
                        </div>
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Supplier reference</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-800">{{ vehicle.purchase.supplier_reference || '-' }}</dd>
                        </div>
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Purchase VAT type</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-800">{{ vehicle.purchase.vat_type?.name || '-' }}</dd>
                            <div v-if="vehicle.purchase.vat_type" class="mt-1 text-xs text-slate-500">
                                {{ vehicle.purchase.vat_type.rate }}% | {{ titleCase(vehicle.purchase.vat_type.scheme) }}
                            </div>
                        </div>
                        <div v-for="item in [
                            { label: 'Purchase price excluding VAT', value: vehicle.purchase.price_excluding_vat },
                            { label: 'Purchase VAT content', value: vehicle.purchase.vat_content },
                            { label: 'Purchase price including VAT', value: vehicle.purchase.price_including_vat },
                            { label: 'Applied costs excluding VAT', value: vehicle.purchase.applied_costs_excluding_vat },
                            { label: 'VAT in applied costs', value: vehicle.purchase.applied_costs_vat },
                            { label: 'Applied costs including VAT', value: vehicle.purchase.applied_costs_including_vat },
                            { label: 'Cost of vehicle excluding taxes', value: vehicle.purchase.cost_excluding_taxes },
                            { label: 'Cost of vehicle including taxes', value: vehicle.purchase.cost_including_taxes },
                        ]" :key="item.label" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                            <dd class="mt-1 text-base font-bold text-slate-900">{{ formatCurrency(item.value) }}</dd>
                        </div>
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Imported</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-800">{{ vehicle.purchase.imported ? 'Yes' : 'No' }}</dd>
                        </div>
                        <template v-if="vehicle.purchase.imported">
                            <div v-for="item in [
                                { label: 'Original registration', value: vehicle.purchase.original_registration },
                                { label: 'Currency of import', value: titleCase(vehicle.purchase.import_currency) },
                                { label: 'Foreign currency price', value: vehicle.purchase.foreign_currency_price },
                                { label: 'Exchange rate', value: vehicle.purchase.exchange_rate },
                            ]" :key="item.label" class="bg-white px-5 py-4">
                                <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-800">{{ displayValue(item.value) }}</dd>
                            </div>
                        </template>
                    </dl>
                </section>

                <section v-if="vehicle.accounting" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Accounting details</h2>
                        <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vehicle.accounting.source === 'normalized' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600'">
                            {{ vehicle.accounting.source === 'normalized' ? 'Normalized calculation' : vehicle.accounting.source === 'legacy_snapshot' ? 'Legacy snapshot' : 'Current inventory' }}
                        </span>
                    </div>

                    <div v-if="vehicle.accounting.source === 'legacy_snapshot'" class="border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-950">
                        Profit values are preserved from the imported legacy sale and are pending normalized recalculation.
                    </div>

                    <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="item in [
                            { label: 'Stocking balance', value: vehicle.accounting.stocking_balance },
                            { label: 'Vehicle equity', value: vehicle.accounting.vehicle_equity },
                            { label: 'Purchase price excluding VAT', value: vehicle.accounting.purchase_price_excluding_vat },
                            { label: 'Purchase VAT content', value: vehicle.accounting.purchase_vat_content },
                            { label: 'Cost of vehicle excluding taxes', value: vehicle.accounting.cost_excluding_taxes },
                            { label: 'VAT in total costs', value: vehicle.accounting.total_cost_vat },
                            { label: 'Cost of vehicle including taxes', value: vehicle.accounting.total_cost_including_taxes },
                            { label: 'Accounting VAT payable', value: vehicle.accounting.accounting_vat_payable },
                            { label: 'Finance subsidy', value: vehicle.accounting.finance_subsidy },
                            { label: 'Balance due', value: vehicle.accounting.balance_due },
                        ]" :key="item.label" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                            <dd class="mt-1 text-base font-bold" :class="moneyTone(item.value)">{{ formatCurrency(item.value) }}</dd>
                        </div>
                        <div v-for="item in [
                            { label: 'Accounting gross profit', value: vehicle.accounting.accounting_gross_profit, percentage: vehicle.accounting.accounting_gross_profit_percentage },
                            { label: 'Accounting net profit', value: vehicle.accounting.accounting_net_profit, percentage: vehicle.accounting.accounting_net_profit_percentage },
                            { label: 'Actual net profit', value: vehicle.accounting.actual_net_profit, percentage: vehicle.accounting.actual_net_profit_percentage },
                            { label: 'Profit including finance subsidy', value: vehicle.accounting.profit_including_finance_subsidy, percentage: null },
                        ]" :key="item.label" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                            <dd class="mt-1 text-base font-bold" :class="moneyTone(item.value)">{{ formatCurrency(item.value) }}</dd>
                            <div v-if="item.percentage !== null" class="mt-1 text-xs font-semibold text-h2o-800">{{ formatPercentage(item.percentage) }}</div>
                        </div>
                    </dl>
                    <div v-if="vehicle.accounting.calculated_at" class="border-t border-slate-200 bg-slate-50 px-5 py-2 text-right text-xs text-slate-500">
                        Calculated {{ formatDateTime(vehicle.accounting.calculated_at) }}
                    </div>
                </section>

                <section v-if="vehicle.permissions.can_view_invoice" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Invoice details</h2>
                        <span v-if="vehicle.invoice" class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass(vehicle.invoice.status)">
                            {{ vehicle.invoice.status_label }}
                        </span>
                    </div>

                    <div v-if="!vehicle.invoice" class="px-5 py-10 text-center text-sm text-slate-500">
                        No invoice or awaiting-invoice record exists for this vehicle.
                    </div>

                    <template v-else>
                        <div v-if="vehicle.invoice.calculation_source === 'legacy_snapshot'" class="border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-950">
                            Invoice values are preserved from the imported legacy sale and are pending normalized recalculation.
                        </div>

                        <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                            <div class="bg-white px-5 py-4">
                                <dt class="text-xs font-bold uppercase text-slate-500">Customer</dt>
                                <dd class="mt-1 text-sm font-semibold">
                                    <Link v-if="vehicle.invoice.customer.url" :href="vehicle.invoice.customer.url" class="text-h2o-800 hover:text-h2o-950">
                                        {{ vehicle.invoice.customer.name }}
                                    </Link>
                                    <span v-else class="text-slate-800">{{ vehicle.invoice.customer.name || '-' }}</span>
                                </dd>
                            </div>
                            <div v-for="item in [
                                { label: 'Date sold', value: formatDate(vehicle.invoice.date_sold) },
                                { label: 'Expected invoice date', value: formatDate(vehicle.invoice.expected_date) },
                                { label: 'Payment method', value: vehicle.invoice.payment_method },
                                { label: 'Salesperson', value: vehicle.invoice.salesperson },
                                { label: 'Sale VAT type', value: vehicle.invoice.vat_type?.name },
                                { label: 'VAT scheme', value: titleCase(vehicle.invoice.vat_scheme) },
                                { label: 'Warranty expiry', value: formatDate(vehicle.invoice.warranty_expiry) },
                                { label: 'Odometer at sale', value: vehicle.invoice.odometer ? `${vehicle.invoice.odometer} ${vehicle.invoice.odometer_type || ''}` : null },
                                { label: 'Company location', value: vehicle.invoice.company },
                                { label: 'Recorded by', value: vehicle.invoice.recorded_by },
                                { label: 'Recorded at', value: formatDateTime(vehicle.invoice.recorded_at) },
                                { label: 'Xero invoice ID', value: vehicle.invoice.xero_invoice_id },
                            ]" :key="item.label" class="bg-white px-5 py-4">
                                <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                                <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ displayValue(item.value) }}</dd>
                            </div>
                            <div v-for="item in [
                                { label: vehicle.invoice.status === 'awaiting invoice' ? 'Expected invoice price' : 'Invoice price', value: vehicle.invoice.invoice_price_including_tax },
                                { label: 'Invoice price excluding tax', value: vehicle.invoice.invoice_price_excluding_tax },
                                { label: 'Invoice VAT', value: vehicle.invoice.invoice_vat },
                                { label: 'Discount', value: vehicle.invoice.discount },
                                { label: 'Deposits received', value: vehicle.invoice.deposit_total },
                                { label: 'Balance due', value: vehicle.invoice.balance_due },
                            ]" :key="item.label" class="bg-white px-5 py-4">
                                <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                                <dd class="mt-1 text-base font-bold" :class="moneyTone(item.value)">{{ formatCurrency(item.value) }}</dd>
                            </div>
                            <div v-if="vehicle.invoice.trade_in_vehicle" class="bg-white px-5 py-4">
                                <dt class="text-xs font-bold uppercase text-slate-500">Trade in vehicle</dt>
                                <dd class="mt-1">
                                    <Link :href="vehicle.invoice.trade_in_vehicle.url" class="text-sm font-bold text-h2o-800 hover:text-h2o-950">
                                        {{ vehicle.invoice.trade_in_vehicle.registration }}
                                    </Link>
                                    <div class="mt-1 text-xs text-slate-500">Allowance {{ formatCurrency(vehicle.invoice.trade_in_vehicle.purchase_price) }}</div>
                                </dd>
                            </div>
                        </dl>

                        <div v-if="hasFinanceDetails" class="border-t border-slate-200">
                            <div class="bg-slate-50 px-5 py-3 text-xs font-bold uppercase text-slate-600">Finance details</div>
                            <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                                <div v-for="item in [
                                    { label: 'Finance type', value: vehicle.invoice.finance.finance_type },
                                    { label: 'Repayment', value: vehicle.invoice.finance.repayment !== null ? formatCurrency(vehicle.invoice.finance.repayment) : null },
                                    { label: 'Term', value: vehicle.invoice.finance.term },
                                    { label: 'APR', value: vehicle.invoice.finance.apr },
                                    { label: 'Buy back', value: vehicle.invoice.finance.buy_back !== null ? formatCurrency(vehicle.invoice.finance.buy_back) : null },
                                    { label: 'Settlement', value: formatCurrency(vehicle.invoice.finance.settlement) },
                                    { label: 'Cash deposit', value: formatCurrency(vehicle.invoice.finance.cash_deposit) },
                                    { label: 'Bank reference', value: vehicle.invoice.finance.bank_reference_number },
                                    { label: 'Settlement notes', value: vehicle.invoice.finance.settlement_notes },
                                ]" :key="item.label" class="bg-white px-5 py-4">
                                    <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                                    <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ displayValue(item.value) }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div v-if="vehicle.invoice.charges.length" class="border-t border-slate-200">
                            <div class="bg-slate-50 px-5 py-3 text-xs font-bold uppercase text-slate-600">Sale additions</div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                                    <thead class="text-xs font-bold uppercase text-slate-500">
                                        <tr>
                                            <th class="px-5 py-3">Description</th>
                                            <th class="px-5 py-3 text-right">Net</th>
                                            <th class="px-5 py-3 text-right">VAT</th>
                                            <th class="px-5 py-3 text-right">Gross</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr v-for="charge in vehicle.invoice.charges" :key="charge.id">
                                            <td class="px-5 py-3 font-semibold text-slate-800">{{ charge.description }}</td>
                                            <td class="px-5 py-3 text-right">{{ formatCurrency(charge.net_amount) }}</td>
                                            <td class="px-5 py-3 text-right">
                                                {{ formatCurrency(charge.vat_amount) }}
                                                <span class="ml-1 text-xs text-slate-400">{{ charge.vat_rate }}%</span>
                                            </td>
                                            <td class="px-5 py-3 text-right font-bold text-slate-900">{{ formatCurrency(charge.gross_amount) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </section>

                <section id="vehicle-costs" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div>
                            <h2 class="font-bold text-slate-900">Vehicle costs</h2>
                            <div class="mt-1 text-xs text-slate-500">Values are snapshotted when applied.</div>
                        </div>
                        <Link v-if="actions.cost_create_url" :href="actions.cost_create_url" class="h2o-button-primary">
                            <Plus :size="17" />
                            Add cost
                        </Link>
                    </div>

                    <div v-if="vehicle.applied_costs.length" class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Cost</th>
                                    <th class="px-5 py-3">Applied</th>
                                    <th class="px-5 py-3 text-right">Net</th>
                                    <th class="px-5 py-3 text-right">VAT</th>
                                    <th class="px-5 py-3 text-right">Gross</th>
                                    <th v-if="actions.cost_create_url" class="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="cost in vehicle.applied_costs" :key="cost.id">
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-slate-900">{{ cost.name }}</div>
                                        <div class="mt-0.5 text-xs text-h2o-800">{{ cost.category_label }}</div><Link v-if="cost.source_url" :href="cost.source_url" class="mt-1 block text-xs font-semibold text-h2o-800 underline">View source</Link>
                                        <div v-if="cost.is_internal_warranty" class="mt-1 text-[11px] font-bold text-amber-700">Internal warranty</div>
                                        <div v-if="cost.description" class="mt-1 max-w-sm text-xs text-slate-500">{{ cost.description }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                        <div>{{ formatDate(cost.date_applied) }}</div>
                                        <div class="mt-0.5 text-xs text-slate-400">{{ cost.applied_by }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-800">{{ formatCurrency(Number(cost.net_amount)) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right text-slate-600">
                                        {{ formatCurrency(Number(cost.vat_amount)) }}
                                        <div class="text-xs text-slate-400">{{ cost.vat_rate }}%</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-slate-950">{{ formatCurrency(Number(cost.gross_amount)) }}</td>
                                    <td v-if="actions.cost_create_url" class="px-5 py-4">
                                        <div class="flex justify-end gap-2">
                                            <Link
                                                v-if="cost.can_edit" :href="`/app/vehicles/${vehicle.id}/costs/${cost.id}/edit`"
                                                class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-h2o-300 hover:text-h2o-800"
                                                title="Edit applied cost"
                                            >
                                                <Pencil :size="16" />
                                            </Link>
                                            <button
                                                type="button"
                                                class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-red-300 hover:text-red-700"
                                                v-if="cost.can_reverse" title="Reverse applied cost"
                                                @click="openReverseCostDialog(cost)"
                                            >
                                                <Archive :size="16" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="border-t border-slate-200 bg-slate-50 font-bold text-slate-900">
                                <tr>
                                    <td colspan="2" class="px-5 py-3">Total applied costs</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.net) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.vat) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.gross) }}</td>
                                    <td v-if="actions.cost_create_url" />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No costs have been applied to this vehicle.
                    </div>
                </section>

                <section id="vehicle-service" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Service &amp; job cards</h2>
                    </div>
                    <div v-if="vehicle.job_cards.length" class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Job card</th>
                                    <th class="px-5 py-3">Date</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3">Priority</th>
                                    <th class="px-5 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="jobCard in vehicle.job_cards" :key="jobCard.id">
                                    <td class="px-5 py-4 font-bold">
                                        <Link :href="`/app/service/job-cards/${jobCard.id}`" class="text-h2o-800 underline decoration-h2o-800/30 underline-offset-4 hover:text-h2o-950 hover:decoration-h2o-950 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-h2o-800">#{{ jobCard.number || jobCard.id }}</Link>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ formatDate(jobCard.date) }}</td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                            {{ jobCard.status_label }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">{{ displayValue(jobCard.priority) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-slate-900">{{ formatCurrency(jobCard.total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No job cards are linked to this vehicle.
                    </div>
                </section>

                <section id="vehicle-notes" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Notes</h2>
                    </div>

                    <form v-if="actions.note_store_url" class="border-b border-slate-200 bg-slate-50 p-5" @submit.prevent="addNote">
                        <label for="vehicle-note" class="h2o-label">Add note</label>
                        <textarea
                            id="vehicle-note"
                            v-model="noteForm.content"
                            rows="3"
                            maxlength="5000"
                            class="h2o-field mt-1 w-full resize-y"
                            placeholder="Add information about this vehicle"
                        />
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <span v-if="noteForm.errors.content" class="h2o-error">{{ noteForm.errors.content }}</span>
                            <span v-else class="text-xs text-slate-500">{{ noteForm.content.length.toLocaleString('en-IE') }} / 5,000</span>
                            <button type="submit" class="h2o-button-primary" :disabled="noteForm.processing">
                                <Plus :size="17" />
                                {{ noteForm.processing ? 'Adding...' : 'Add note' }}
                            </button>
                        </div>
                    </form>

                    <div v-if="vehicle.notes.length" class="divide-y divide-slate-100">
                        <article v-for="note in vehicle.notes" :key="note.id" class="flex items-start gap-4 p-5">
                            <div class="grid size-9 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                                <NotebookPen :size="17" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="whitespace-pre-line break-words text-sm leading-6 text-slate-800">{{ note.content }}</p>
                                <div class="mt-2 text-xs text-slate-500">{{ note.author }} | {{ formatDateTime(note.created_at) }}</div>
                            </div>
                            <button
                                v-if="actions.note_store_url"
                                type="button"
                                class="grid size-8 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-red-50 hover:text-red-700"
                                title="Remove note"
                                aria-label="Remove note"
                                @click="openRelatedDelete('note', note.id, 'this note')"
                            >
                                <Trash2 :size="16" />
                            </button>
                        </article>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No notes have been recorded for this vehicle.
                    </div>
                </section>

                <section id="vehicle-documents" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Documents</h2>
                    </div>

                    <form v-if="actions.document_store_url" class="grid gap-3 border-b border-slate-200 bg-slate-50 p-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end" @submit.prevent="uploadDocument">
                        <div>
                            <label for="vehicle-document-name" class="h2o-label">Document name</label>
                            <input id="vehicle-document-name" v-model="documentForm.name" type="text" maxlength="255" class="h2o-field mt-1 w-full">
                            <span v-if="documentForm.errors.name" class="h2o-error">{{ documentForm.errors.name }}</span>
                        </div>
                        <div>
                            <label for="vehicle-document-file" class="h2o-label">File</label>
                            <input id="vehicle-document-file" ref="documentInput" type="file" class="h2o-field mt-1 w-full" @change="selectDocument">
                            <span v-if="documentForm.errors.file" class="h2o-error">{{ documentForm.errors.file }}</span>
                        </div>
                        <button type="submit" class="h2o-button-primary justify-center" :disabled="documentForm.processing">
                            <Upload :size="17" />
                            {{ documentForm.processing ? 'Uploading...' : 'Upload' }}
                        </button>
                    </form>

                    <div v-if="vehicle.documents.length" class="divide-y divide-slate-100">
                        <article v-for="document in vehicle.documents" :key="document.id" class="flex flex-wrap items-center gap-4 px-5 py-4">
                            <div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                                <FileText :size="19" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="break-words text-sm font-bold text-slate-900">{{ document.name }}</div>
                                <div class="mt-1 text-xs text-slate-500">
                                    {{ formatFileSize(document.size) }}
                                    <template v-if="document.created_by"> | {{ document.created_by }}</template>
                                    <template v-if="document.created_at"> | {{ formatDateTime(document.created_at) }}</template>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <a :href="document.download_url" class="h2o-button-secondary" title="Download document">
                                    <Download :size="17" />
                                    Download
                                </a>
                                <button
                                    v-if="actions.document_store_url"
                                    type="button"
                                    class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-500 hover:border-red-300 hover:text-red-700"
                                    title="Remove document"
                                    :aria-label="`Remove ${document.name}`"
                                    @click="openRelatedDelete('document', document.id, document.name)"
                                >
                                    <Trash2 :size="16" />
                                </button>
                            </div>
                        </article>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No documents have been uploaded for this vehicle.
                    </div>
                </section>

                <section id="vehicle-leads" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Leads viewed by</h2>
                    </div>
                    <div v-if="vehicle.viewed_by_leads.length" class="divide-y divide-slate-100">
                        <Link v-for="lead in vehicle.viewed_by_leads" :key="lead.id" :href="lead.url" class="flex items-center gap-4 px-5 py-4 hover:bg-h2o-50/50">
                            <div class="grid size-9 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                                <UserSearch :size="17" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-bold text-slate-900">{{ lead.name }}</div>
                                <div class="mt-1 text-xs text-slate-500">Viewed {{ formatDateTime(lead.saved_at) }}</div>
                            </div>
                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ lead.status_label }}</span>
                        </Link>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No leads have viewed this vehicle.
                    </div>
                </section>
            </div>

            <aside class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Activity</h2>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <a v-for="item in [
                            { label: 'Job cards', value: vehicle.counts.job_cards, icon: BriefcaseBusiness, href: '#vehicle-service' },
                            { label: 'Applied costs', value: vehicle.counts.costs, icon: ReceiptText, href: '#vehicle-costs' },
                            { label: 'Documents', value: vehicle.counts.documents, icon: FileText, href: '#vehicle-documents' },
                            { label: 'Viewed by leads', value: vehicle.counts.leads, icon: UserSearch, href: '#vehicle-leads' },
                            { label: 'Notes', value: vehicle.counts.notes, icon: NotebookPen, href: '#vehicle-notes' },
                        ]" :key="item.label" :href="item.href" class="flex items-center gap-3 px-5 py-4 hover:bg-h2o-50/50">
                            <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                                <component :is="item.icon" :size="18" />
                            </div>
                            <span class="flex-1 text-sm font-semibold text-slate-700">{{ item.label }}</span>
                            <span class="text-sm font-bold text-slate-950">{{ item.value }}</span>
                        </a>
                    </div>
                </section>

            </aside>
        </div>

        <CustomFieldsDisplay :values="vehicle.custom_fields" />

        <ConfirmDialog
            :open="archiveDialogOpen"
            title="Archive vehicle"
            description="This removes the vehicle from current stock and stops it from being advertised."
            confirm-label="Archive vehicle"
            :processing="archiveForm.processing"
            danger
            @close="closeArchiveDialog"
            @confirm="archiveVehicle"
        >
            <label for="vehicle-archive-reason" class="h2o-label">Reason *</label>
            <textarea
                id="vehicle-archive-reason"
                v-model="archiveForm.reason"
                rows="3"
                maxlength="100"
                class="h2o-field mt-1 w-full resize-y"
            />
            <span v-if="archiveForm.errors.reason" class="h2o-error">{{ archiveForm.errors.reason }}</span>
        </ConfirmDialog>

        <ConfirmDialog
            :open="supplierCreditDialogOpen"
            title="Return new vehicle to supplier"
            description="This posts an immutable supplier credit note and removes the vehicle from current stock."
            confirm-label="Post supplier credit note"
            :processing="supplierCreditForm.processing"
            danger
            @close="closeSupplierCreditDialog"
            @confirm="postSupplierCreditNote"
        >
            <div class="space-y-4">
                <div>
                    <label for="supplier-credit-date" class="h2o-label">Document date *</label>
                    <input id="supplier-credit-date" v-model="supplierCreditForm.document_date" type="date" required class="h2o-field mt-1 w-full">
                    <span v-if="supplierCreditForm.errors.document_date" class="h2o-error">{{ supplierCreditForm.errors.document_date }}</span>
                </div>
                <div>
                    <label for="supplier-credit-reference" class="h2o-label">Supplier reference</label>
                    <input id="supplier-credit-reference" v-model="supplierCreditForm.supplier_reference" maxlength="255" class="h2o-field mt-1 w-full">
                    <span v-if="supplierCreditForm.errors.supplier_reference" class="h2o-error">{{ supplierCreditForm.errors.supplier_reference }}</span>
                </div>
                <div>
                    <label for="supplier-credit-reason" class="h2o-label">Reason *</label>
                    <textarea id="supplier-credit-reason" v-model="supplierCreditForm.reason" rows="3" maxlength="1000" required class="h2o-field mt-1 w-full resize-y"></textarea>
                    <span v-if="supplierCreditForm.errors.reason" class="h2o-error">{{ supplierCreditForm.errors.reason }}</span>
                    <span v-if="supplierCreditError('vehicle')" class="h2o-error">{{ supplierCreditError('vehicle') }}</span>
                </div>
            </div>
        </ConfirmDialog>

        <ConfirmDialog
            :open="selectedAppliedCost !== null"
            title="Reverse applied cost"
            description="The original entry will be preserved for audit and excluded from active vehicle costs."
            confirm-label="Reverse cost"
            :processing="reverseCostForm.processing"
            danger
            @close="closeReverseCostDialog"
            @confirm="reverseAppliedCost"
        >
            <label for="applied-cost-reversal-reason" class="h2o-label">Reason *</label>
            <textarea
                id="applied-cost-reversal-reason"
                v-model="reverseCostForm.reason"
                rows="3"
                maxlength="500"
                class="h2o-field mt-1 w-full resize-y"
            />
            <span v-if="reverseCostForm.errors.reason" class="h2o-error">{{ reverseCostForm.errors.reason }}</span>
        </ConfirmDialog>

        <ConfirmDialog
            :open="pendingRelatedDelete !== null"
            :title="pendingRelatedDelete?.type === 'note' ? 'Remove note' : 'Remove document'"
            :description="pendingRelatedDelete?.type === 'note'
                ? 'The note will be removed from the vehicle activity.'
                : `The document ${pendingRelatedDelete?.name || ''} and its stored file will be removed.`"
            :confirm-label="pendingRelatedDelete?.type === 'note' ? 'Remove note' : 'Remove document'"
            :processing="relatedDeleteForm.processing"
            danger
            @close="closeRelatedDelete"
            @confirm="deleteRelated"
        />
    </DealerLayout>
</template>
