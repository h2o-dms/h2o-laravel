<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { AppPageProps } from '../types/page';
import { AlertTriangle, CarFront, ChevronDown, LoaderCircle, Search, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { CustomFieldDefinition } from '../types/custom-fields';
import type { TradeInVehicleFormData, VehicleFormOptions } from '../types/vehicle-form';
import CustomFieldsEditor from './CustomFieldsEditor.vue';

const page = usePage<AppPageProps>();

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

const props = defineProps<{
    options: VehicleFormOptions;
    motorcheck: { enabled: boolean; lookup_url: string };
    customFields: CustomFieldDefinition[];
    customerName: string;
    maxAllowance: number;
    errors: Record<string, string>;
}>();
const emit = defineEmits<{ remove: [] }>();
const vehicle = defineModel<TradeInVehicleFormData>({ required: true });

const loading = ref(false);
const message = ref('');
const lookupError = ref('');
const existingVehicle = ref<ExistingVehicle | null>(null);
const makes = computed(() => Array.from(new Set([...props.options.models.map((item) => item.make), vehicle.value.make_name].filter(Boolean))).sort());
const models = computed(() => Array.from(new Set([
    ...props.options.models.filter((item) => item.make.toLowerCase() === vehicle.value.make_name.toLowerCase()).map((item) => item.name),
    vehicle.value.model_name,
].filter(Boolean))).sort());
const fuels = computed(() => Array.from(new Set([...props.options.fuel_types, vehicle.value.fuel].filter(Boolean))).sort());
const bodies = computed(() => Array.from(new Set([...props.options.body_types, vehicle.value.body].filter(Boolean))).sort());
const keyboard = computed(() => props.options.keyboards.find((item) => item.id === Number(vehicle.value.key_location)));
const keyPositions = computed(() => Array.from({ length: keyboard.value?.positions || 0 }, (_, index) => index + 1));
const fieldError = (field: string): string | undefined => props.errors[`trade_in_vehicle.${field}`];
const customErrors = computed(() => Object.fromEntries(Object.entries(props.errors)
    .filter(([key]) => key.startsWith('trade_in_vehicle.custom_fields.'))
    .map(([key, value]) => [key.replace('trade_in_vehicle.', ''), value])));
const allowanceTooHigh = computed(() => Number(vehicle.value.purchase_price || 0) > props.maxAllowance);

watch(() => vehicle.value.registration, () => {
    message.value = '';
    lookupError.value = '';
    existingVehicle.value = null;
});

watch(() => vehicle.value.key_location, () => {
    if (vehicle.value.key_position && !keyPositions.value.includes(Number(vehicle.value.key_position))) {
        vehicle.value.key_position = null;
    }
});

const syncModel = (): void => {
    const match = props.options.models.find((item) => item.make.toLowerCase() === vehicle.value.make_name.trim().toLowerCase()
        && item.name.toLowerCase() === vehicle.value.model_name.trim().toLowerCase());
    vehicle.value.model_id = match?.id ?? null;
};

const applyLookup = (result: MotorcheckVehicle): void => {
    const fields: (keyof MotorcheckVehicle)[] = [
        'chassis', 'make_name', 'model_name', 'trim', 'colour', 'engine', 'emissions', 'body', 'year',
        'first_reg', 'nct_expiry', 'fuel', 'owners', 'doors', 'bhp', 'seats', 'transmission',
    ];
    fields.forEach((field) => {
        const value = result[field];
        if (value !== null && value !== '') {
            (vehicle.value[field as keyof TradeInVehicleFormData] as unknown) = value;
        }
    });
    vehicle.value.imported = result.imported;
    if (result.original_registration) vehicle.value.import_data.original_registration = result.original_registration;
    syncModel();
};

const lookup = async (): Promise<void> => {
    if (!vehicle.value.registration.trim()) {
        lookupError.value = 'Enter a registration number first.';
        return;
    }
    if (!props.motorcheck.enabled) {
        lookupError.value = 'Motorcheck is not enabled for this dealer.';
        return;
    }

    loading.value = true;
    lookupError.value = '';
    existingVehicle.value = null;
    try {
        const query = new URLSearchParams({ registration: vehicle.value.registration });
        if (vehicle.value.id) query.set('vehicle_id', String(vehicle.value.id));
        const response = await fetch(`${props.motorcheck.lookup_url}?${query.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const payload = await response.json() as { vehicle: MotorcheckVehicle; existing_vehicle: ExistingVehicle | null; message?: string };
        if (!response.ok) throw new Error(payload.message || 'Unable to look up this registration.');
        applyLookup(payload.vehicle);
        existingVehicle.value = payload.existing_vehicle;
        message.value = 'Vehicle details loaded from Motorcheck. Review them before saving.';
    } catch (error) {
        lookupError.value = error instanceof Error ? error.message : 'Unable to look up this registration.';
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div class="flex items-center gap-3">
                <CarFront :size="20" class="text-h2o-800" />
                <div><h2 class="font-bold text-slate-900">Trade-in vehicle</h2><p class="text-xs text-slate-500">Held as Trade in until this sale is completed.</p></div>
            </div>
            <button type="button" class="h2o-button-secondary text-red-700" @click="emit('remove')"><Trash2 :size="17" /> Remove trade-in</button>
        </div>

        <div class="space-y-4 p-5">
            <details open class="group rounded-lg border border-slate-200">
                <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3 font-bold">Vehicle details <ChevronDown :size="18" class="transition group-open:rotate-180" /></summary>
                <div class="grid gap-4 border-t border-slate-200 p-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="sm:col-span-2">
                        <span class="h2o-label">Registration *</span>
                        <div class="mt-1 flex gap-2"><input v-model="vehicle.registration" class="h2o-field min-w-0 flex-1 uppercase" @keydown.enter.prevent="lookup"><button type="button" class="h2o-button-primary shrink-0" :disabled="loading || !motorcheck.enabled" @click="lookup"><LoaderCircle v-if="loading" :size="17" class="animate-spin" /><Search v-else :size="17" /> Motorcheck</button></div>
                        <span v-if="fieldError('registration')" class="h2o-error">{{ fieldError('registration') }}</span>
                        <p v-if="message" class="mt-2 text-sm font-medium text-emerald-700">{{ message }}</p>
                        <p v-if="lookupError" class="mt-2 text-sm font-medium text-red-700">{{ lookupError }}</p>
                        <div v-if="existingVehicle" class="mt-2 flex items-center gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900"><AlertTriangle :size="17" /><span>An active record already uses this registration.</span><Link :href="existingVehicle.url" class="font-bold underline">View vehicle</Link></div>
                    </div>
                    <label><span class="h2o-label">Chassis *</span><input v-model="vehicle.chassis" class="h2o-field mt-1 w-full uppercase"><span v-if="fieldError('chassis')" class="h2o-error">{{ fieldError('chassis') }}</span></label>
                    <label><span class="h2o-label">Vehicle category *</span><select v-model="vehicle.vehicle_type_id" class="h2o-field mt-1 w-full"><option :value="null">Select category</option><option v-for="item in options.vehicle_types" :key="item.id" :value="item.id">{{ item.name }}</option></select><span v-if="fieldError('vehicle_type_id')" class="h2o-error">{{ fieldError('vehicle_type_id') }}</span></label>
                    <label><span class="h2o-label">Make *</span><input v-model="vehicle.make_name" list="trade-in-makes" class="h2o-field mt-1 w-full" @change="vehicle.model_name=''; vehicle.model_id=null"><datalist id="trade-in-makes"><option v-for="item in makes" :key="item" :value="item" /></datalist><span v-if="fieldError('make_name')" class="h2o-error">{{ fieldError('make_name') }}</span></label>
                    <label><span class="h2o-label">Model *</span><input v-model="vehicle.model_name" list="trade-in-models" class="h2o-field mt-1 w-full" @change="syncModel"><datalist id="trade-in-models"><option v-for="item in models" :key="item" :value="item" /></datalist><span v-if="fieldError('model_name')" class="h2o-error">{{ fieldError('model_name') }}</span></label>
                    <label class="sm:col-span-2"><span class="h2o-label">Derivative *</span><input v-model="vehicle.trim" class="h2o-field mt-1 w-full"><span v-if="fieldError('trim')" class="h2o-error">{{ fieldError('trim') }}</span></label>
                    <label><span class="h2o-label">Registration year *</span><input v-model.number="vehicle.year" type="number" min="0" max="9999" class="h2o-field mt-1 w-full"><span v-if="fieldError('year')" class="h2o-error">{{ fieldError('year') }}</span></label>
                    <label><span class="h2o-label">Colour *</span><input v-model="vehicle.colour" class="h2o-field mt-1 w-full"><span v-if="fieldError('colour')" class="h2o-error">{{ fieldError('colour') }}</span></label>
                    <label><span class="h2o-label">Engine CC *</span><input v-model="vehicle.engine" class="h2o-field mt-1 w-full"><span v-if="fieldError('engine')" class="h2o-error">{{ fieldError('engine') }}</span></label>
                    <label><span class="h2o-label">CO2 emissions</span><input v-model="vehicle.emissions" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Body type *</span><select v-model="vehicle.body" class="h2o-field mt-1 w-full"><option value="">Select body</option><option v-for="item in bodies" :key="item" :value="item">{{ item }}</option></select><span v-if="fieldError('body')" class="h2o-error">{{ fieldError('body') }}</span></label>
                    <label><span class="h2o-label">Fuel *</span><select v-model="vehicle.fuel" class="h2o-field mt-1 w-full"><option value="">Select fuel</option><option v-for="item in fuels" :key="item" :value="item">{{ item }}</option></select><span v-if="fieldError('fuel')" class="h2o-error">{{ fieldError('fuel') }}</span></label>
                    <label><span class="h2o-label">First registration</span><input v-model="vehicle.first_reg" type="date" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">NCT expiry</span><input v-model="vehicle.nct_expiry" type="date" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Reg book number</span><input v-model="vehicle.reg_book" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Owners</span><input v-model.number="vehicle.owners" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Doors</span><input v-model.number="vehicle.doors" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Seats</span><input v-model.number="vehicle.seats" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">BHP</span><input v-model.number="vehicle.bhp" type="number" min="0" max="999" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">MPG</span><input v-model.number="vehicle.mpg" type="number" min="0" step="0.1" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Transmission</span><select v-model="vehicle.transmission" class="h2o-field mt-1 w-full"><option value="">Please choose</option><option v-for="value in ['Manual', 'Automatic']" :key="value" :value="value">{{ value }}</option><option v-if="vehicle.transmission && !['Manual', 'Automatic'].includes(vehicle.transmission)" :value="vehicle.transmission">{{ vehicle.transmission }}</option></select></label>
                </div>
            </details>

            <details open class="group rounded-lg border border-slate-200">
                <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3 font-bold">Purchase and stock details <ChevronDown :size="18" class="transition group-open:rotate-180" /></summary>
                <div class="grid gap-4 border-t border-slate-200 p-4 sm:grid-cols-2 xl:grid-cols-4">
                    <label><span class="h2o-label">Purchase date *</span><input v-model="vehicle.date_bought" type="date" class="h2o-field mt-1 w-full"><span v-if="fieldError('date_bought')" class="h2o-error">{{ fieldError('date_bought') }}</span></label>
                    <div class="sm:col-span-2"><span class="h2o-label">Supplier</span><div class="mt-1 flex h-11 items-center rounded-md border border-slate-200 bg-slate-50 px-3 font-semibold">{{ customerName || 'Select the customer first' }}</div></div>
                    <label><span class="h2o-label">Purchase VAT type *</span><select v-model="vehicle.vat_type_id" class="h2o-field mt-1 w-full"><option :value="null">Select VAT type</option><option v-for="item in options.vat_types" :key="item.id" :value="item.id">{{ item.name }} ({{ item.rate }}%)</option></select><span v-if="fieldError('vat_type_id')" class="h2o-error">{{ fieldError('vat_type_id') }}</span></label>
                    <label><span class="h2o-label">Trade-in allowance *</span><input v-model.number="vehicle.purchase_price" type="number" min="0" :max="maxAllowance" step="0.01" class="h2o-field mt-1 w-full" :class="allowanceTooHigh ? 'border-red-400 ring-1 ring-red-300' : ''"><span v-if="fieldError('purchase_price')" class="h2o-error">{{ fieldError('purchase_price') }}</span><span v-else-if="allowanceTooHigh" class="h2o-error">The allowance cannot exceed the vehicle sales invoice.</span></label>
                    <label><span class="h2o-label">Intended retail price</span><input v-model.number="vehicle.sticker_price" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></label>
                    <label><span class="flex items-center justify-between gap-2"><span class="h2o-label">Stock list</span><a v-if="page.props.auth.can.manage_stock_lists" href="/app/manage/stock-lists" target="_blank" rel="noopener" class="text-sm text-h2o-800 underline">Manage stock lists</a></span><select v-model="vehicle.category_id" class="h2o-field mt-1 w-full"><option :value="null">No stock list</option><option v-for="item in options.stock_lists" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
                    <label><span class="h2o-label">Odometer</span><input v-model.number="vehicle.odometer" type="number" min="0" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Odometer unit</span><select v-model="vehicle.odometer_type" class="h2o-field mt-1 w-full"><option value="km">Kilometres</option><option value="m">Miles</option></select></label>
                    <label><span class="h2o-label">Ready for sale when received</span><select v-model="vehicle.ready_for_sale" class="h2o-field mt-1 w-full"><option :value="false">No</option><option :value="true">Yes</option></select></label>
                    <label><span class="h2o-label">Advertise when received</span><select v-model="vehicle.advertise" class="h2o-field mt-1 w-full"><option :value="false">No</option><option :value="true">Yes</option></select></label>
                    <label><span class="h2o-label">Salesperson</span><select v-model="vehicle.salesperson_id" class="h2o-field mt-1 w-full"><option :value="null">Unassigned</option><option v-for="person in options.salespeople" :key="person.id" :value="person.id">{{ person.name }}</option></select><span v-if="fieldError('salesperson_id')" class="h2o-error">{{ fieldError('salesperson_id') }}</span></label>
                    <label><span class="h2o-label">Price checker</span><select v-model="vehicle.price_check" class="h2o-field mt-1 w-full"><option value="green">Green</option><option value="orange">Orange</option><option value="red">Red</option><option value="x">Not checked</option></select><span v-if="fieldError('price_check')" class="h2o-error">{{ fieldError('price_check') }}</span></label>
                    <label><span class="h2o-label">Key board</span><select v-model="vehicle.key_location" class="h2o-field mt-1 w-full"><option :value="null">No key board</option><option v-for="item in options.keyboards" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
                    <label><span class="h2o-label">Key position</span><select v-model="vehicle.key_position" class="h2o-field mt-1 w-full" :disabled="!vehicle.key_location"><option :value="null">No position</option><option v-for="item in keyPositions" :key="item" :value="item">{{ item }}</option></select><span v-if="fieldError('key_position')" class="h2o-error">{{ fieldError('key_position') }}</span></label>
                    <label><span class="h2o-label">Imported vehicle</span><select v-model="vehicle.imported" class="h2o-field mt-1 w-full"><option :value="false">No</option><option :value="true">Yes</option></select></label>
                    <template v-if="vehicle.imported"><label><span class="h2o-label">Original registration</span><input v-model="vehicle.import_data.original_registration" class="h2o-field mt-1 w-full"></label><label><span class="h2o-label">Import currency</span><select v-model="vehicle.import_data.currency" class="h2o-field mt-1 w-full"><option value="">Select currency</option><option value="euro">Euro</option><option value="sterling">Sterling</option><option value="yen">Japanese yen</option></select></label><label><span class="h2o-label">Foreign price</span><input v-model.number="vehicle.import_data.price" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></label><label><span class="h2o-label">Exchange rate</span><input v-model.number="vehicle.import_data.exchange_rate" type="number" min="0" step="any" class="h2o-field mt-1 w-full"></label></template>
                </div>
            </details>
        </div>
    </section>
    <CustomFieldsEditor v-model="vehicle.custom_fields" :fields="customFields" :errors="customErrors" />
</template>
