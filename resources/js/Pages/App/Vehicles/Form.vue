<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import type { AppPageProps } from '../../../types/page';
import { ArrowLeft, Check, ChevronDown, LoaderCircle, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomFieldsEditor from '../../../Components/CustomFieldsEditor.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import IncomingInvoiceNotice from '../../../Components/IncomingInvoiceNotice.vue';
import type { IncomingInvoicePrefill } from '../../../types/incoming-invoice';
import { customFieldValues, type CustomFieldDefinition } from '../../../types/custom-fields';

interface ModelOption {
    id: number;
    make: string;
    name: string;
}

interface NamedOption {
    id: number;
    name: string;
}

interface VehicleTypeOption extends NamedOption {
    type: string;
}

interface VatOption extends NamedOption {
    rate: number;
}

interface KeyboardOption extends NamedOption {
    positions: number;
}

interface SupplierMatch {
    id: number;
    name: string;
    email: string;
}

interface MotorcheckVehicle {
    chassis: string;
    model_id: number | null;
    make_name: string;
    model_name: string;
    trim: string;
    colour: string;
    engine: string;
    emissions: string;
    body: string;
    year: number | null;
    first_reg: string | null;
    nct_expiry: string | null;
    fuel: string;
    imported: boolean;
    original_registration: string | null;
    owners: number | null;
    doors: number | null;
    bhp: number | null;
    seats: number | null;
    transmission: string;
}

interface ExistingVehicle {
    id: number;
    registration: string;
    url: string;
}

interface MotorcheckResponse {
    registration: string;
    vehicle: MotorcheckVehicle;
    existing_vehicle: ExistingVehicle | null;
}

interface ImportData {
    original_registration?: string;
    currency?: string;
    price?: number | null;
    exchange_rate?: number | null;
}

interface VehicleFormData {
    incoming_invoice_id?: number | null;
    incoming_invoice_revision?: number | null;
    purchase_costs: { cost_id: number | null; net_amount: string }[];
    registration: string;
    chassis: string;
    model_id: number | null;
    make_name: string;
    model_name: string;
    trim: string;
    reg_book: string;
    date_bought: string;
    supplier_id: number | null;
    supplier_name: string;
    supplier_reference: string | null;
    price_check: string;
    vat_type_id: number | null;
    vehicle_type_id: number | null;
    category_id: number | null;
    purchase_price: number;
    sticker_price: number;
    ready_for_sale: boolean;
    colour: string;
    engine: string;
    emissions: string;
    body: string;
    year: number | null;
    first_reg: string | null;
    nct_expiry: string | null;
    fuel: string;
    odometer: number;
    odometer_type: string;
    key_location: number | null;
    key_position: number | null;
    advertise: boolean;
    imported: boolean;
    import_data: ImportData;
    owners: number | null;
    doors: number | null;
    bhp: number | null;
    mpg: number | null;
    seats: number | null;
    transmission: string;
    custom_fields: Record<string, string | null>;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    incoming_invoice?: IncomingInvoicePrefill | null;
    vehicle: VehicleFormData & { id: number | null; stock_number: number | null };
    options: {
        models: ModelOption[];
        vehicle_types: VehicleTypeOption[];
        stock_lists: NamedOption[];
        vat_types: VatOption[];
        keyboards: KeyboardOption[];
        fuel_types: string[];
        body_types: string[];
    };
    action: string;
    supplier_matches_url: string;
    purchase_cost_options?: { id: number; name: string; default_amount: string }[];
    motorcheck: {
        enabled: boolean;
        lookup_url: string;
    };
    custom_fields: CustomFieldDefinition[];
}>();

const page = usePage<AppPageProps>();
const draft = props.incoming_invoice?.draft;
const invoiceVin = draft?.vin?.toUpperCase().replace(/[^A-Z0-9]/g, '') ?? '';
const temporaryRegistration = invoiceVin.length >= 8 ? invoiceVin.slice(-8) : '';
const form = useForm<VehicleFormData>({
    incoming_invoice_id: props.incoming_invoice?.id ?? null,
    incoming_invoice_revision: props.incoming_invoice?.revision ?? null,
    purchase_costs: [],
    registration: draft?.registration || temporaryRegistration || props.vehicle.registration,
    chassis: draft?.vin || props.vehicle.chassis,
    model_id: props.vehicle.model_id,
    make_name: draft?.make || props.vehicle.make_name,
    model_name: draft?.model || props.vehicle.model_name,
    trim: draft?.trim || props.vehicle.trim,
    reg_book: props.vehicle.reg_book,
    date_bought: draft?.date || props.vehicle.date_bought,
    supplier_id: props.vehicle.supplier_id,
    supplier_name: props.vehicle.supplier_name || '',
    supplier_reference: draft?.reference || props.vehicle.supplier_reference || '',
    price_check: props.vehicle.price_check,
    vat_type_id: props.vehicle.vat_type_id,
    vehicle_type_id: props.vehicle.vehicle_type_id,
    category_id: props.vehicle.category_id,
    purchase_price: draft?.total != null && (!draft.currency || draft.currency === page.props.dealer?.currency) ? Number(draft.total) : props.vehicle.purchase_price,
    sticker_price: props.vehicle.sticker_price,
    ready_for_sale: props.vehicle.ready_for_sale,
    colour: props.vehicle.colour,
    engine: props.vehicle.engine,
    emissions: props.vehicle.emissions,
    body: props.vehicle.body,
    year: props.vehicle.year,
    first_reg: props.vehicle.first_reg,
    nct_expiry: props.vehicle.nct_expiry,
    fuel: props.vehicle.fuel,
    odometer: props.vehicle.odometer,
    odometer_type: props.vehicle.odometer_type,
    key_location: props.vehicle.key_location,
    key_position: props.vehicle.key_position,
    advertise: props.vehicle.advertise,
    imported: props.vehicle.imported,
    import_data: props.vehicle.import_data || {},
    owners: props.vehicle.owners,
    doors: props.vehicle.doors,
    bhp: props.vehicle.bhp,
    mpg: props.vehicle.mpg,
    seats: props.vehicle.seats,
    transmission: props.vehicle.transmission || '',
    custom_fields: customFieldValues(props.custom_fields),
});

const supplierMatches = ref<SupplierMatch[]>([]);
const supplierSearching = ref(false);
const supplierOpen = ref(false);
const selectedSupplierName = ref(form.supplier_name);
const motorcheckLoading = ref(false);
const motorcheckMessage = ref('');
const motorcheckError = ref('');
const existingVehicle = ref<ExistingVehicle | null>(null);
let supplierTimer: ReturnType<typeof setTimeout> | null = null;

const makes = computed(() => Array.from(new Set([
    ...props.options.models.map((model) => model.make),
    form.make_name,
].filter(Boolean))).sort((a, b) => a.localeCompare(b)));

const modelNames = computed(() => Array.from(new Set([
    ...props.options.models
        .filter((model) => model.make.toLowerCase() === form.make_name.toLowerCase())
        .map((model) => model.name),
    form.model_name,
].filter(Boolean))).sort((a, b) => a.localeCompare(b)));

const fuelTypes = computed(() => Array.from(new Set([
    ...props.options.fuel_types,
    form.fuel,
].filter(Boolean))).sort((a, b) => a.localeCompare(b)));

const bodyTypes = computed(() => Array.from(new Set([
    ...props.options.body_types,
    form.body,
].filter(Boolean))).sort((a, b) => a.localeCompare(b)));

watch(() => form.vehicle_type_id, async (type) => {
    const url = props.incoming_invoice?.vehicle_vat_url;
    if (!url || !type || form.vat_type_id || !page.props.xero_connected) return;
    try {
        const response = await fetch(url + '?vehicle_type=' + type, { headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const result = await response.json() as { vat_type_id: number | null };
        if (form.vehicle_type_id === type && !form.vat_type_id && props.options.vat_types.some((vat) => vat.id === result.vat_type_id)) {
            form.vat_type_id = result.vat_type_id;
        }
    } catch {
        return;
    }
});

const selectedVat = computed(() => props.options.vat_types.find((vat) => vat.id === Number(form.vat_type_id)));
const purchasePriceExVat = computed(() => {
    const price = Number(form.purchase_price) || 0;
    const rate = selectedVat.value?.rate || 0;

    return rate > 0 ? price / (1 + rate / 100) : price;
});

const selectedKeyboard = computed(() => props.options.keyboards.find((keyboard) => keyboard.id === Number(form.key_location)));
const keyPositions = computed(() => Array.from({ length: selectedKeyboard.value?.positions || 0 }, (_, index) => index + 1));
const title = computed(() => props.mode === 'create' ? 'Add Vehicle' : `Edit ${props.vehicle.registration}`);
const cancelUrl = computed(() => props.vehicle.id ? `/app/vehicles/${props.vehicle.id}` : '/app/vehicles');

const syncModelId = (): void => {
    const make = form.make_name.trim().toLowerCase();
    const name = form.model_name.trim().toLowerCase();
    if (props.vehicle.model_id !== null && make === props.vehicle.make_name.trim().toLowerCase()
        && name === props.vehicle.model_name.trim().toLowerCase()) {
        form.model_id = props.vehicle.model_id;
        return;
    }
    const match = props.options.models.find((model) => (
        model.make.toLowerCase() === make && model.name.toLowerCase() === name
    ));
    form.model_id = match?.id ?? null;
};

const changeMake = (): void => {
    form.model_name = '';
    form.model_id = null;
};

const chooseSupplier = (supplier: SupplierMatch): void => {
    form.supplier_id = supplier.id;
    form.supplier_name = supplier.name;
    selectedSupplierName.value = supplier.name;
    supplierMatches.value = [];
    supplierOpen.value = false;
};

const closeSupplierResults = (): void => {
    window.setTimeout(() => {
        supplierOpen.value = false;
    }, 160);
};

watch(() => form.supplier_name, (value) => {
    if (value !== selectedSupplierName.value) {
        form.supplier_id = null;
    }

    if (supplierTimer) {
        clearTimeout(supplierTimer);
    }

    if (value.trim().length < 2) {
        supplierMatches.value = [];
        supplierOpen.value = false;
        return;
    }

    supplierTimer = setTimeout(async () => {
        supplierSearching.value = true;
        try {
            const response = await fetch(`${props.supplier_matches_url}?search=${encodeURIComponent(value.trim())}`, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json() as { suppliers: SupplierMatch[] };
            supplierMatches.value = payload.suppliers;
            supplierOpen.value = true;
        } finally {
            supplierSearching.value = false;
        }
    }, 250);
});

watch(() => form.key_location, () => {
    if (form.key_position && !keyPositions.value.includes(Number(form.key_position))) {
        form.key_position = null;
    }
});

watch(() => form.registration, () => {
    motorcheckMessage.value = '';
    motorcheckError.value = '';
    existingVehicle.value = null;
});

const setMotorcheckValue = <K extends keyof MotorcheckVehicle>(key: K, value: MotorcheckVehicle[K]): void => {
    if (value === null || value === '') {
        return;
    }

    const formKey = key as keyof VehicleFormData;
    (form[formKey] as VehicleFormData[keyof VehicleFormData]) = value as VehicleFormData[keyof VehicleFormData];
};

const applyMotorcheckVehicle = (vehicle: MotorcheckVehicle): void => {
    const keys: (keyof MotorcheckVehicle)[] = [
        'chassis',
        'make_name',
        'model_name',
        'trim',
        'colour',
        'engine',
        'emissions',
        'body',
        'year',
        'first_reg',
        'nct_expiry',
        'fuel',
        'owners',
        'doors',
        'bhp',
        'seats',
        'transmission',
    ];

    keys.forEach((key) => setMotorcheckValue(key, vehicle[key]));
    form.imported = vehicle.imported;

    if (vehicle.original_registration) {
        form.import_data.original_registration = vehicle.original_registration;
    } else if (!vehicle.imported) {
        delete form.import_data.original_registration;
    }

    syncModelId();
};

const lookupRegistration = async (): Promise<void> => {
    const registration = form.registration.trim();

    motorcheckMessage.value = '';
    motorcheckError.value = '';
    existingVehicle.value = null;

    if (!registration) {
        motorcheckError.value = 'Enter a registration number first.';
        return;
    }

    if (!props.motorcheck.enabled) {
        motorcheckError.value = 'Motorcheck is not enabled for this dealer.';
        return;
    }

    motorcheckLoading.value = true;

    try {
        const query = new URLSearchParams({ registration });
        if (props.vehicle.id) {
            query.set('vehicle_id', String(props.vehicle.id));
        }

        const response = await fetch(`${props.motorcheck.lookup_url}?${query.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const payload = await response.json() as MotorcheckResponse & { message?: string };

        if (!response.ok) {
            throw new Error(payload.message || 'Unable to look up this registration.');
        }

        applyMotorcheckVehicle(payload.vehicle);
        existingVehicle.value = payload.existing_vehicle;
        motorcheckMessage.value = 'Vehicle details loaded from Motorcheck. Review them before saving.';
    } catch (error) {
        motorcheckError.value = error instanceof Error
            ? error.message
            : 'Unable to look up this registration.';
    } finally {
        motorcheckLoading.value = false;
    }
};

const submit = (): void => {
    syncModelId();

    if (props.mode === 'create') {
        form.post(props.action);
        return;
    }

    form.put(props.action);
};
useUnsavedChanges(form);
</script>

<template>
    <Head :title="title" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <Link :href="cancelUrl" class="mb-2 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
                    <ArrowLeft :size="17" />
                    {{ props.vehicle.id ? 'Back to vehicle' : 'Back to current stock' }}
                </Link>
                <div class="text-xs font-bold uppercase text-h2o-700">Sales</div>
                <h1 class="mt-1 text-2xl font-bold text-slate-950">{{ title }}</h1>
                <IncomingInvoiceNotice v-if="incoming_invoice" :invoice="incoming_invoice" :error="form.errors.incoming_invoice_id" />
                <p v-if="draft?.supplier" class="mt-2 text-sm text-slate-600">Supplier on PDF · {{ draft.supplier }} {{ draft.currency || '' }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    Stock #{{ props.vehicle.stock_number || 'assigned on save' }}
                </p>
            </div>
        </div>

        <form class="mt-6 space-y-4" @submit.prevent="submit">
            <details open class="group overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-bold text-slate-900">
                    Vehicle details
                    <ChevronDown :size="19" class="transition group-open:rotate-180" />
                </summary>
                <div class="grid gap-4 border-t border-slate-200 p-5 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="block sm:col-span-2">
                        <span class="h2o-label">Registration *</span>
                        <div class="mt-1 flex gap-2">
                            <input
                                v-model="form.registration"
                                class="h2o-field min-w-0 flex-1 uppercase"
                                autocomplete="off"
                                @keydown.enter.prevent="lookupRegistration"
                            >
                            <button
                                type="button"
                                class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-md bg-h2o-800 px-3 text-sm font-bold text-white hover:bg-h2o-950 disabled:cursor-not-allowed disabled:bg-slate-300"
                                :disabled="motorcheckLoading || !props.motorcheck.enabled"
                                :title="props.motorcheck.enabled ? 'Look up registration with Motorcheck' : 'Motorcheck is not enabled for this dealer'"
                                @click="lookupRegistration"
                            >
                                <LoaderCircle v-if="motorcheckLoading" :size="17" class="animate-spin" />
                                <Search v-else :size="17" />
                                <span class="hidden sm:inline">Motorcheck</span>
                            </button>
                        </div>
                        <span v-if="form.errors.registration" class="h2o-error">{{ form.errors.registration }}</span>
                        <p v-if="motorcheckMessage" class="mt-2 text-sm font-medium text-emerald-700">{{ motorcheckMessage }}</p>
                        <p v-if="motorcheckError" class="mt-2 text-sm font-medium text-red-700">{{ motorcheckError }}</p>
                        <p v-if="existingVehicle" class="mt-2 text-sm font-semibold text-amber-700">
                            This registration is already in current stock.
                            <Link :href="existingVehicle.url" class="underline hover:text-amber-900">Open vehicle {{ existingVehicle.registration }}</Link>
                        </p>
                    </div>
                    <label class="block sm:col-span-2">
                        <span class="h2o-label">Chassis / VIN *</span>
                        <input v-model="form.chassis" class="h2o-field mt-1 w-full uppercase" autocomplete="off">
                        <span v-if="form.errors.chassis" class="h2o-error">{{ form.errors.chassis }}</span>
                    </label>

                    <label class="block">
                        <span class="h2o-label">Make *</span>
                        <input v-model="form.make_name" list="vehicle-makes" class="h2o-field mt-1 w-full" @change="changeMake">
                        <datalist id="vehicle-makes">
                            <option v-for="make in makes" :key="make" :value="make" />
                        </datalist>
                        <span v-if="form.errors.make_name" class="h2o-error">{{ form.errors.make_name }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Model *</span>
                        <input v-model="form.model_name" list="vehicle-models" class="h2o-field mt-1 w-full" @change="syncModelId">
                        <datalist id="vehicle-models">
                            <option v-for="model in modelNames" :key="model" :value="model" />
                        </datalist>
                        <span v-if="form.errors.model_name" class="h2o-error">{{ form.errors.model_name }}</span>
                    </label>
                    <label class="block sm:col-span-2">
                        <span class="h2o-label">Derivative *</span>
                        <input v-model="form.trim" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.trim" class="h2o-error">{{ form.errors.trim }}</span>
                    </label>

                    <label class="block">
                        <span class="h2o-label">Registration year code *</span>
                        <input v-model.number="form.year" type="number" min="0" max="9999" class="h2o-field mt-1 w-full" placeholder="e.g. 261">
                        <span v-if="form.errors.year" class="h2o-error">{{ form.errors.year }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Colour *</span>
                        <input v-model="form.colour" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.colour" class="h2o-error">{{ form.errors.colour }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Engine CC *</span>
                        <input v-model="form.engine" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.engine" class="h2o-error">{{ form.errors.engine }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">CO2 emissions</span>
                        <input v-model="form.emissions" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.emissions" class="h2o-error">{{ form.errors.emissions }}</span>
                    </label>

                    <label class="block">
                        <span class="h2o-label">Body type *</span>
                        <select v-model="form.body" class="h2o-field mt-1 w-full">
                            <option value="">Select body type</option>
                            <option v-for="body in bodyTypes" :key="body" :value="body">{{ body }}</option>
                        </select>
                        <span v-if="form.errors.body" class="h2o-error">{{ form.errors.body }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Fuel *</span>
                        <select v-model="form.fuel" class="h2o-field mt-1 w-full">
                            <option value="">Select fuel</option>
                            <option v-for="fuel in fuelTypes" :key="fuel" :value="fuel">{{ fuel }}</option>
                        </select>
                        <span v-if="form.errors.fuel" class="h2o-error">{{ form.errors.fuel }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">First registration</span>
                        <input v-model="form.first_reg" type="date" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.first_reg" class="h2o-error">{{ form.errors.first_reg }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">NCT expiry</span>
                        <input v-model="form.nct_expiry" type="date" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.nct_expiry" class="h2o-error">{{ form.errors.nct_expiry }}</span>
                    </label>

                    <label class="block">
                        <span class="h2o-label">Reg book number</span>
                        <input v-model="form.reg_book" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.reg_book" class="h2o-error">{{ form.errors.reg_book }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Owners</span>
                        <input v-model.number="form.owners" type="number" min="0" max="99" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="h2o-label">Doors</span>
                        <input v-model.number="form.doors" type="number" min="0" max="99" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="h2o-label">Seats</span>
                        <input v-model.number="form.seats" type="number" min="0" max="99" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="h2o-label">BHP</span>
                        <input v-model.number="form.bhp" type="number" min="0" max="999" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="h2o-label">MPG</span>
                        <input v-model.number="form.mpg" type="number" min="0" step="0.1" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block sm:col-span-2">
                        <span class="h2o-label">Transmission</span>
                        <select v-model="form.transmission" class="h2o-field mt-1 w-full"><option value="">Please choose</option><option v-for="value in ['Manual', 'Automatic']" :key="value" :value="value">{{ value }}</option><option v-if="form.transmission && !['Manual', 'Automatic'].includes(form.transmission)" :value="form.transmission">{{ form.transmission }}</option></select>
                    </label>
                </div>
            </details>

            <section v-if="mode === 'create' && purchase_cost_options?.length" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3"><h2 class="font-bold">Costs on the Supplier Invoice</h2><button type="button" class="h2o-button-secondary" @click="form.purchase_costs.push({ cost_id: null, net_amount: '0.00' })">Add cost</button></div>
                <div v-for="(row, index) in form.purchase_costs" :key="index" class="mt-4 grid items-start gap-3 sm:grid-cols-[1fr_12rem_auto]">
                    <div><label :for="`purchase-cost-${index}`" class="h2o-label">Cost</label><select :id="`purchase-cost-${index}`" v-model="row.cost_id" required class="h2o-field mt-1 w-full" @change="row.net_amount = purchase_cost_options?.find(cost => cost.id === Number(row.cost_id))?.default_amount ?? '0.00'"><option :value="null">Please choose</option><option v-for="cost in purchase_cost_options" :key="cost.id" :value="cost.id">{{ cost.name }}</option></select><span class="h2o-error">{{ form.errors[`purchase_costs.${index}.cost_id`] }}</span></div>
                    <div><label :for="`purchase-amount-${index}`" class="h2o-label">Net amount</label><input :id="`purchase-amount-${index}`" v-model="row.net_amount" type="number" min="0.01" max="99999999.99" step="0.01" required class="h2o-field mt-1 w-full"><span class="h2o-error">{{ form.errors[`purchase_costs.${index}.net_amount`] }}</span></div>
                    <button type="button" class="h2o-button-secondary sm:mt-6" @click="form.purchase_costs.splice(index, 1)">Remove</button>
                </div>
                <p class="mt-3 text-sm text-slate-500">These costs will be included on the vehicle's supplier invoice.</p>
            </section>

            <details open class="group overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-bold text-slate-900">
                    Purchase details
                    <ChevronDown :size="19" class="transition group-open:rotate-180" />
                </summary>
                <div class="grid gap-4 border-t border-slate-200 p-5 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="block">
                        <span class="h2o-label">Purchase date *</span>
                        <input v-model="form.date_bought" type="date" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.date_bought" class="h2o-error">{{ form.errors.date_bought }}</span>
                    </label>
                    <div class="relative block sm:col-span-2">
                        <label for="vehicle-supplier" class="h2o-label">Supplier *</label>
                        <div class="relative mt-1">
                            <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" />
                            <input
                                id="vehicle-supplier"
                                v-model="form.supplier_name"
                                class="h2o-field w-full pl-9 pr-9"
                                autocomplete="off"
                                placeholder="Search supplier"
                                @focus="supplierOpen = supplierMatches.length > 0"
                                @blur="closeSupplierResults"
                            >
                            <Check v-if="form.supplier_id" class="absolute right-3 top-1/2 -translate-y-1/2 text-emerald-600" :size="17" />
                            <X v-else-if="form.supplier_name && !supplierSearching" class="absolute right-3 top-1/2 -translate-y-1/2 text-amber-500" :size="17" />
                        </div>
                        <div v-if="supplierOpen" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-xl">
                            <button
                                v-for="supplier in supplierMatches"
                                :key="supplier.id"
                                type="button"
                                class="block w-full px-3 py-2 text-left hover:bg-h2o-50"
                                @mousedown.prevent="chooseSupplier(supplier)"
                            >
                                <span class="block text-sm font-semibold text-slate-800">{{ supplier.name }}</span>
                                <span class="block text-xs text-slate-500">{{ supplier.email }}</span>
                            </button>
                            <div v-if="supplierMatches.length === 0" class="px-3 py-3 text-sm text-slate-500">No active suppliers found.</div>
                        </div>
                        <RecentContacts v-if="!form.supplier_id" :url="supplier_matches_url" result="suppliers" label="Recent suppliers" @choose="contact => chooseSupplier(contact as SupplierMatch)" /><span v-if="form.errors.supplier_id || form.errors.supplier_name" class="h2o-error">
                            {{ form.errors.supplier_id || form.errors.supplier_name }}
                        </span>
                    </div>
                    <label class="block"><span class="h2o-label">Price checker</span><select v-model="form.price_check" class="h2o-field mt-1 w-full"><option value="green">Green</option><option value="orange">Orange</option><option value="red">Red</option><option value="x">Not checked</option></select><span v-if="form.errors.price_check" class="h2o-error">{{ form.errors.price_check }}</span></label>
                    <label class="block">
                        <span class="h2o-label">Supplier reference</span>
                        <input v-model="form.supplier_reference" type="text" maxlength="255" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.supplier_reference" class="h2o-error">{{ form.errors.supplier_reference }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Purchase VAT type *</span>
                        <select v-model="form.vat_type_id" class="h2o-field mt-1 w-full">
                            <option :value="null">Select VAT type</option>
                            <option v-for="vat in options.vat_types" :key="vat.id" :value="vat.id">{{ vat.name }} ({{ vat.rate }}%)</option>
                        </select>
                        <span v-if="form.errors.vat_type_id" class="h2o-error">{{ form.errors.vat_type_id }}</span>
                    </label>

                    <label class="block">
                        <span class="h2o-label">Vehicle category *</span>
                        <select v-model="form.vehicle_type_id" class="h2o-field mt-1 w-full">
                            <option :value="null">Select category</option>
                            <option v-for="type in options.vehicle_types" :key="type.id" :value="type.id">{{ type.name }}</option>
                        </select>
                        <span v-if="form.errors.vehicle_type_id" class="h2o-error">{{ form.errors.vehicle_type_id }}</span>
                    </label>
                    <label class="block">
                        <span class="flex items-center justify-between gap-2"><span class="h2o-label">Stock list</span>
                            <a v-if="page.props.auth.can.manage_stock_lists" href="/app/manage/stock-lists" target="_blank" rel="noopener" class="text-sm text-h2o-800 underline">Manage stock lists</a>
                        </span>
                        <select v-model="form.category_id" class="h2o-field mt-1 w-full">
                            <option :value="null">No stock list</option>
                            <option v-for="stockList in options.stock_lists" :key="stockList.id" :value="stockList.id">{{ stockList.name }}</option>
                        </select>
                        <span v-if="form.errors.category_id" class="h2o-error">{{ form.errors.category_id }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Purchase price including VAT *</span>
                        <input v-model.number="form.purchase_price" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.purchase_price" class="h2o-error">{{ form.errors.purchase_price }}</span>
                    </label>
                    <div class="block">
                        <span class="h2o-label">Purchase price excluding VAT</span>
                        <div class="mt-1 flex h-11 items-center rounded-md border border-slate-200 bg-slate-50 px-3 font-semibold text-slate-700">
                            {{ purchasePriceExVat.toLocaleString('en-IE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                        </div>
                    </div>

                    <label class="block">
                        <span class="h2o-label">Imported vehicle</span>
                        <select v-model="form.imported" class="h2o-field mt-1 w-full">
                            <option :value="false">No</option>
                            <option :value="true">Yes</option>
                        </select>
                    </label>
                    <template v-if="form.imported">
                        <label class="block">
                            <span class="h2o-label">Original registration</span>
                            <input v-model="form.import_data.original_registration" class="h2o-field mt-1 w-full">
                        </label>
                        <label class="block">
                            <span class="h2o-label">Import currency</span>
                            <select v-model="form.import_data.currency" class="h2o-field mt-1 w-full">
                                <option value="">Select currency</option>
                                <option value="euro">Euro</option>
                                <option value="sterling">Sterling</option>
                                <option value="yen">Japanese yen</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="h2o-label">Foreign price</span>
                            <input v-model.number="form.import_data.price" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full">
                        </label>
                        <label class="block">
                            <span class="h2o-label">Exchange rate</span>
                            <input v-model.number="form.import_data.exchange_rate" type="number" min="0.000001" step="any" class="h2o-field mt-1 w-full">
                        </label>
                    </template>
                </div>
            </details>

            <details open class="group overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-bold text-slate-900">
                    Stock and sales readiness
                    <ChevronDown :size="19" class="transition group-open:rotate-180" />
                </summary>
                <div class="grid gap-4 border-t border-slate-200 p-5 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="block">
                        <span class="h2o-label">Retail price</span>
                        <input v-model.number="form.sticker_price" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.sticker_price" class="h2o-error">{{ form.errors.sticker_price }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Odometer</span>
                        <input v-model.number="form.odometer" type="number" min="0" step="1" class="h2o-field mt-1 w-full">
                    </label>
                    <label class="block">
                        <span class="h2o-label">Odometer unit</span>
                        <select v-model="form.odometer_type" class="h2o-field mt-1 w-full">
                            <option value="km">Kilometres</option>
                            <option value="m">Miles</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Ready for sale</span>
                        <select v-model="form.ready_for_sale" class="h2o-field mt-1 w-full">
                            <option :value="false">No</option>
                            <option :value="true">Yes</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Advertise</span>
                        <select v-model="form.advertise" class="h2o-field mt-1 w-full">
                            <option :value="false">No</option>
                            <option :value="true">Yes</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Key board</span>
                        <select v-model="form.key_location" class="h2o-field mt-1 w-full">
                            <option :value="null">No key board</option>
                            <option v-for="keyboard in options.keyboards" :key="keyboard.id" :value="keyboard.id">{{ keyboard.name }}</option>
                        </select>
                        <span v-if="form.errors.key_location" class="h2o-error">{{ form.errors.key_location }}</span>
                    </label>
                    <label class="block">
                        <span class="h2o-label">Key position</span>
                        <select v-model="form.key_position" class="h2o-field mt-1 w-full" :disabled="!form.key_location">
                            <option :value="null">No position</option>
                            <option v-for="position in keyPositions" :key="position" :value="position">{{ position }}</option>
                        </select>
                        <span v-if="form.errors.key_position" class="h2o-error">{{ form.errors.key_position }}</span>
                    </label>
                </div>
            </details>

            <CustomFieldsEditor v-model="form.custom_fields" :fields="custom_fields" :errors="form.errors" />

            <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-end gap-3 rounded-lg border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
                <Link :href="cancelUrl" class="h2o-button-secondary">Cancel</Link>
                <button type="submit" class="h2o-button-primary min-w-36" :disabled="form.processing">
                    {{ form.processing ? 'Saving...' : (mode === 'create' ? 'Add vehicle' : 'Save changes') }}
                </button>
            </div>
        </form>
    </DealerLayout>
</template>
