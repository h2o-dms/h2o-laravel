<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CalendarClock, Car, CirclePlus, ClipboardList, LoaderCircle, Save, Search, Trash2, UserRound, Wrench } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import JobCardCustomerDialog from '../../../Components/JobCardCustomerDialog.vue';
import type { CustomFieldDefinition } from '../../../types/custom-fields';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';
import type { AppPageProps } from '../../../types/page';

interface Option { id: number; name: string; is_default?: boolean }
interface ContactMatch { id: number; name: string; email: string | null; alt_email: string | null; phone: string | null }
interface VehicleMatch { id: number | null; registration: string; make: string; model: string; trim: string; vin: string; engine: string; fuel: string; date_first_reg: string | null; is_stock_vehicle: boolean; customer?: ContactMatch | null; status?: string; previous_registration?: string | null; link_id?: number }
interface ItemMatch { id: number; code: string; description: string; unit_price_net: string; vat_type_id: number | null; vat_rate: string; meta: string }
interface MotorcheckVehicle { chassis: string; make_name: string; model_name: string; trim: string; engine: string; fuel: string; first_reg: string | null; original_registration: string | null }
interface Line { key: string; item_search: string; item_type: 'part' | 'cost'; item_id: number | null; item_code: string; description: string; additional_description: string; quantity: string; unit_price_net: string; discount_rate: string; vat_type_id: number | null; vat_rate: string }
interface Appointment { key: string; id: number | null; user_id: number | null; start: string; length: number; details: string }
interface StoredJobCard {
    id: number; number: number; contact_id: number | null; contact_name: string | null; contact_email: string | null; contact_phone: string | null;
    vehicle_id: number | null; registration: string; vehicle_make: string; vehicle_model: string; vehicle_trim: string; vehicle_vin: string;
    vehicle_engine: string; vehicle_fuel: string; date_first_reg: string | null; previous_registration: string | null; date: string;
    status: 'active' | 'awaiting approval'; priority: number; job_card_pipeline_id: number | null; job_card_work_category_id: number | null;
    warranty_partner_id: number | null; technician_id: number | null; reference: string | null; claim_number: string | null; instructions: string | null;
    job_description: string | null; advisor_notes: string | null; odometer: number | null; odometer_type: string | null;
    next_service: string | null; next_service_odometer: number | null; next_service_odometer_type: string | null;
    faults: string[]; lines: Omit<Line, 'key' | 'item_search'>[]; schedules: Omit<Appointment, 'key'>[]; vehicle_detail: Record<string, string | null>;
}

const props = defineProps<{
    health_checks: { id: number; name: string }[]; templates: { id: number; title: string }[]; template_store_url: string | null; mode: 'create' | 'edit'; job_card: StoredJobCard | null; action: string; contact_matches_url: string; vehicle_matches_url: string;
    vehicle_defaults: (Pick<StoredJobCard, 'vehicle_id' | 'registration' | 'vehicle_make' | 'vehicle_model' | 'vehicle_trim' | 'vehicle_vin' | 'vehicle_engine' | 'vehicle_fuel' | 'date_first_reg' | 'previous_registration' | 'odometer' | 'odometer_type'> & { is_stock_vehicle: boolean }) | null;
    item_matches_url: string; can_create_cost: boolean; can_create_part: boolean; job_date: string; pipelines: Option[]; work_categories: Option[]; closed_pipeline_enabled: boolean; warranty_partners: Option[]; technicians: Option[];
    motorcheck: { enabled: boolean; lookup_url: string };
    contact_store_url: string | null; contact_custom_fields: CustomFieldDefinition[];
}>();
const templateId = ref('');
const templateError = ref('');
const saveTemplateOpen = ref(false);
const templateForm = useForm({ title: '', status: 'active', health_check_id: null as number | null, lines: [] as Omit<Line, 'key' | 'item_search'>[], faults: [] as string[] });
const reviewTemplate = (): void => {
    templateForm.clearErrors();
    saveTemplateOpen.value = true;
};
const saveTemplate = (): void => {
    if (!props.template_store_url || templateForm.processing || form.processing) return;
    templateForm.title = templateForm.title.trim();
    templateForm.health_check_id = form.health_check_id;
    templateForm.transform(data => {
        if (props.health_checks.length) return data;
        const { health_check_id, ...rest } = data;
        return rest;
    });
    templateForm.lines = form.lines.map(({ key, item_search, ...line }) => ({ ...line }));
    templateForm.faults = form.faults.map(fault => fault.trim()).filter(Boolean);
    templateForm.post(props.template_store_url, {
        errorBag: 'jobCardTemplate',
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            saveTemplateOpen.value = false;
            templateForm.reset();
        },
    });
};
const applyTemplate = async () => {
    templateError.value = '';
    const response = await fetch(`/app/service/job-card-templates/${templateId.value}`, { headers: { Accept: 'application/json' } });
    if (!response.ok) { templateError.value = 'Unable to load this template.'; return; }
    const template = await response.json();
    form.lines = template.lines.map(makeLine);
    if (props.mode === 'create') {
        form.health_check_id = props.health_checks.some(check => check.id === template.health_check_id) ? template.health_check_id : null;
    }
    form.faults = template.faults.length ? template.faults : [''];
    if (template.missing_items) templateError.value = `${template.missing_items} unavailable items were omitted. Review the lines before saving.`;
};
const page = usePage<AppPageProps>();
const makeLine = (line?: Partial<Line>): Line => ({ key: crypto.randomUUID(), item_search: line?.description || '', item_type: line?.item_type || 'cost', item_id: line?.item_id || null, item_code: line?.item_code || '', description: line?.description || '', additional_description: line?.additional_description || line?.description || '', quantity: line?.quantity || '1.00', unit_price_net: line?.unit_price_net || '0.00', discount_rate: line?.discount_rate || '0.00', vat_type_id: line?.vat_type_id || null, vat_rate: line?.vat_rate || '23.00' });
const makeAppointment = (entry?: Partial<Appointment>): Appointment => ({ key: crypto.randomUUID(), id: entry?.id || null, user_id: entry?.user_id || null, start: entry?.start || props.job_date, length: entry?.length || 60, details: entry?.details || '' });
const emptyVehicleDetail = { mileage: '', odometer_type: 'km', tyre_size: '', lf: '', rf: '', lr: '', rr: '', spare: '', nut_location: '', fb: '', rb: '', oil_type: '', oil_amount: '', gear_oil: '', coolant_amount: '', ad_blue_amount: '' };
const inspectionFields = ['lf', 'rf', 'lr', 'rr', 'spare', 'fb', 'rb'] as const;
const initialVehicle = props.job_card ?? props.vehicle_defaults;
const form = useForm({
    health_check_id: null as number | null,
    contact_id: props.job_card?.contact_id || null as number | null,
    vehicle_id: initialVehicle?.vehicle_id || null as number | null,
    registration: initialVehicle?.registration || '', vehicle_make: initialVehicle?.vehicle_make || '', vehicle_model: initialVehicle?.vehicle_model || '', vehicle_trim: initialVehicle?.vehicle_trim || '', vehicle_vin: initialVehicle?.vehicle_vin || '', vehicle_engine: initialVehicle?.vehicle_engine || '', vehicle_fuel: initialVehicle?.vehicle_fuel || '', date_first_reg: initialVehicle?.date_first_reg || '', previous_registration: initialVehicle?.previous_registration || '',
    date: props.job_card?.date || props.job_date, status: props.job_card?.status || 'active' as 'active' | 'awaiting approval', priority: props.job_card?.priority || 0,
    job_card_pipeline_id: props.job_card?.job_card_pipeline_id ?? null, job_card_work_category_id: props.job_card?.job_card_work_category_id || null as number | null, warranty_partner_id: props.job_card?.warranty_partner_id || null as number | null,
    technician_id: props.job_card?.technician_id || null as number | null,
    reference: props.job_card?.reference || '', claim_number: props.job_card?.claim_number || '', instructions: props.job_card?.instructions || '', job_description: props.job_card?.job_description || '', advisor_notes: props.job_card?.advisor_notes || '',
    odometer: initialVehicle?.odometer ?? null as number | null, odometer_type: initialVehicle?.odometer_type || 'km', next_service: props.job_card?.next_service || '', next_service_odometer: props.job_card?.next_service_odometer || null as number | null, next_service_odometer_type: props.job_card?.next_service_odometer_type || 'km',
    faults: props.job_card?.faults.length ? [...props.job_card.faults] : [''],
    lines: props.job_card?.lines.length ? props.job_card.lines.map(makeLine) : [] as Line[],
    schedules: props.job_card?.schedules.length ? props.job_card.schedules.map(makeAppointment) : [] as Appointment[],
    link_vehicle_to_contact: true, reassign_vehicle_contact: false,
    vehicle_detail: { ...emptyVehicleDetail, ...(props.job_card?.vehicle_detail || {}) },
});
const contactQuery = ref(props.job_card?.contact_name || '');
const isStockVehicle = ref(props.vehicle_defaults?.is_stock_vehicle ?? false);
const stockVehicleUrl = computed(() => props.mode === 'create' && form.vehicle_id && isStockVehicle.value
    ? `/app/vehicles/${form.vehicle_id}` : null);
const customerDialogOpen = ref(false);
const customerWarning = ref('');
const linkedVehicles = ref<VehicleMatch[]>([]); const linkedVehicleId = ref(''); const linkedVehicleError = ref('');
const contactMatches = ref<ContactMatch[]>([]); const contactOpen = ref(false);
const vehicleMatches = ref<VehicleMatch[]>([]); const vehicleOpen = ref(false);
const itemMatches = reactive<Record<string, ItemMatch[]>>({});
const motorcheckLoading = ref(false); const motorcheckMessage = ref(''); const motorcheckError = ref('');
const itemTimers = new Map<string, number>(); let contactTimer: number | undefined; let vehicleTimer: number | undefined; let selectingVehicle = false; let vehicleSearchVersion = 0; let selectingContact = false;
let usingSaleCustomer = false;

watch(contactQuery, (value) => {
    if (selectingContact) return;
    if (usingSaleCustomer) form.link_vehicle_to_contact = true;
    usingSaleCustomer = false;
    window.clearTimeout(contactTimer); form.contact_id = null; contactOpen.value = false;
    if (value.trim().length < 2) return;
    contactTimer = window.setTimeout(async () => {
        try {
            const response = await fetch(`${props.contact_matches_url}?search=${encodeURIComponent(value.trim())}`);
            if (!response.ok) return;
            const payload = await response.json();
            if (contactQuery.value === value && !form.contact_id) { contactMatches.value = payload.contacts; contactOpen.value = true; }
        } catch { contactOpen.value = false; }
    }, 220);
});
watch(() => form.registration, (value) => {
    if (selectingVehicle) return;
    if (usingSaleCustomer) chooseContact(null);
    const version = ++vehicleSearchVersion;
    window.clearTimeout(vehicleTimer); form.vehicle_id = null; vehicleOpen.value = false;
    motorcheckMessage.value = ''; motorcheckError.value = ''; form.reassign_vehicle_contact = false;
    if (value.trim().length < 2) return;
    vehicleTimer = window.setTimeout(async () => {
        try {
            const response = await fetch(`${props.vehicle_matches_url}?search=${encodeURIComponent(value.trim())}`);
            if (!response.ok) return;
            const payload = await response.json();
            if (version === vehicleSearchVersion && form.registration === value && !selectingVehicle && !motorcheckLoading.value) { vehicleMatches.value = payload.vehicles; vehicleOpen.value = true; }
        } catch { vehicleOpen.value = false; }
    }, 220);
});
const chooseContact = (contact: ContactMatch | null, fromSale = false): void => {
    if (fromSale || usingSaleCustomer) form.link_vehicle_to_contact = !fromSale;
    usingSaleCustomer = fromSale;
    selectingContact = true;
    window.clearTimeout(contactTimer);
    form.contact_id = contact?.id ?? null;
    contactQuery.value = contact?.name ?? '';
    contactOpen.value = false;
    window.setTimeout(() => { selectingContact = false; }, 0);
};
watch(() => form.contact_id, async (id) => {
    form.reassign_vehicle_contact = false;
    linkedVehicles.value = []; linkedVehicleId.value = ''; linkedVehicleError.value = '';
    if (!id) return;
    try {
        const response = await fetch(`/app/contacts/${id}/vehicles`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        const vehicles = await response.json();
        if (form.contact_id === id) linkedVehicles.value = vehicles;
    } catch { if (form.contact_id === id) linkedVehicleError.value = 'Unable to load the contact’s vehicle associations.'; }
}, { immediate: true });
const applyLinkedVehicle = () => { const vehicle = linkedVehicles.value.find(v => String(v.link_id) === String(linkedVehicleId.value)); if (vehicle) chooseVehicle(vehicle, false); };
const chooseVehicle = (vehicle: VehicleMatch, useSaleCustomer = true): void => {
    ++vehicleSearchVersion;
    window.clearTimeout(vehicleTimer);
    selectingVehicle = true;
    isStockVehicle.value = vehicle.is_stock_vehicle;
    Object.assign(form, {
        vehicle_id: vehicle.id, registration: vehicle.registration, vehicle_make: vehicle.make || '', vehicle_model: vehicle.model || '',
        vehicle_trim: vehicle.trim || '', vehicle_vin: vehicle.vin || '', vehicle_engine: vehicle.engine || '', vehicle_fuel: vehicle.fuel || '',
        date_first_reg: vehicle.date_first_reg || '', previous_registration: vehicle.previous_registration ?? '',
    });
    if (props.mode === 'create' && useSaleCustomer && (!form.contact_id || usingSaleCustomer) && (vehicle.customer || usingSaleCustomer)) {
        chooseContact(vehicle.customer ?? null, Boolean(vehicle.customer));
    }
    vehicleOpen.value = false;
    window.setTimeout(() => { selectingVehicle = false; }, 0);
};
const customerCreated = (contact: ContactMatch, warning: string | null): void => {
    chooseContact(contact); customerDialogOpen.value = false; customerWarning.value = warning || '';
    form.link_vehicle_to_contact = true;
};
const lookupRegistration = async (): Promise<void> => {
    motorcheckMessage.value = ''; motorcheckError.value = '';
    if (!form.registration.trim()) { motorcheckError.value = 'Enter a registration number first.'; return; }
    if (motorcheckLoading.value) return;
    const registration = form.registration.trim();
    const version = ++vehicleSearchVersion;
    window.clearTimeout(vehicleTimer); vehicleOpen.value = false;
    motorcheckLoading.value = true;
    try {
        if (props.mode === 'create') {
            const local = await fetch(`${props.vehicle_matches_url}?exact=1&search=${encodeURIComponent(registration)}`, { headers: { Accept: 'application/json' } });
            if (!local.ok) throw new Error('Unable to search dealer vehicles.');
            const { vehicles } = await local.json() as { vehicles: VehicleMatch[] };
            if (version !== vehicleSearchVersion || form.registration.trim() !== registration) return;
            if (vehicles[0]) {
                chooseVehicle(vehicles[0]);
                motorcheckMessage.value = 'Vehicle details loaded from dealer records.';
                return;
            }
        }
        if (!props.motorcheck.enabled) throw new Error('Motorcheck is not enabled for this dealer.');
        const response = await fetch(`${props.motorcheck.lookup_url}?registration=${encodeURIComponent(registration)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const payload = await response.json() as {
            registration?: string;
            vehicle?: MotorcheckVehicle;
            existing_vehicle?: { id: number; registration: string; is_stock_vehicle: boolean } | null;
            message?: string;
        };
        if (!response.ok || !payload.vehicle) throw new Error(payload.message || 'Unable to look up this registration.');
        if (version !== vehicleSearchVersion || form.registration.trim() !== registration) return;
        const stockVehicle = props.mode === 'create' && payload.existing_vehicle?.is_stock_vehicle ? payload.existing_vehicle : null;
        selectingVehicle = true;
        isStockVehicle.value = stockVehicle !== null;
        form.vehicle_id = stockVehicle?.id ?? null;
        form.registration = stockVehicle?.registration || payload.registration || form.registration.toUpperCase();
        form.vehicle_make = payload.vehicle.make_name || '';
        form.vehicle_model = payload.vehicle.model_name || '';
        form.vehicle_trim = payload.vehicle.trim || '';
        form.vehicle_vin = payload.vehicle.chassis || '';
        form.vehicle_engine = payload.vehicle.engine || '';
        form.vehicle_fuel = payload.vehicle.fuel || '';
        form.date_first_reg = payload.vehicle.first_reg || '';
        form.previous_registration = payload.vehicle.original_registration || '';
        vehicleOpen.value = false;
        motorcheckMessage.value = 'Vehicle details loaded from Motorcheck. Review them before saving.';
        window.setTimeout(() => { selectingVehicle = false; }, 0);
    } catch (caught) {
        if (version === vehicleSearchVersion && form.registration.trim() === registration) motorcheckError.value = caught instanceof Error ? caught.message : 'Unable to look up this registration.';
    } finally { motorcheckLoading.value = false; }
};
const itemSearchComplete = reactive<Record<string, boolean>>({});
const queueItemSearch = (line: Line): void => {
    line.item_id = null;
    line.description = '';
    line.additional_description = '';
    itemMatches[line.key] = [];
    itemSearchComplete[line.key] = false;
    window.clearTimeout(itemTimers.get(line.key));
    const search = line.item_search.trim();
    const type = line.item_type;
    if (search.length < 2) return;

    itemTimers.set(line.key, window.setTimeout(async () => {
        try {
            const result = await http<{ items: ItemMatch[] }>(`${props.item_matches_url}?type=${type}&search=${encodeURIComponent(search)}`);
            if (line.item_id || type !== line.item_type || search !== line.item_search.trim()) return;
            itemMatches[line.key] = result.items;
            itemSearchComplete[line.key] = true;
            const exact = result.items.filter((item) => [item.code, item.description].some((value) => value?.trim().toLowerCase() === search.toLowerCase()));
            if (exact.length === 1) chooseItem(line, exact[0]);
        } catch {
            if (type === line.item_type && search === line.item_search.trim()) itemMatches[line.key] = [];
        }
    }, 220));
};
const chooseItem = (line: Line, item: ItemMatch): void => { line.item_id = item.id; line.item_code = item.code; line.item_search = item.description; line.description = item.description; line.additional_description = item.description; line.unit_price_net = item.unit_price_net; line.vat_type_id = item.vat_type_id; line.vat_rate = item.vat_rate; itemMatches[line.key] = []; };
const resetLine = (line: Line): void => { Object.assign(line, makeLine({ item_type: line.item_type, vat_rate: line.vat_rate })); };
const lineNet = (line: Line): number => Number(line.quantity || 0) * Number(line.unit_price_net || 0) * (1 - Number(line.discount_rate || 0) / 100);
const lineVat = (line: Line): number => lineNet(line) * Number(line.vat_rate || 0) / 100;
const totalNet = computed(() => form.lines.reduce((sum, line) => sum + lineNet(line), 0)); const totalVat = computed(() => form.lines.reduce((sum, line) => sum + lineVat(line), 0));
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(value);
const error = (key: string): string | undefined => form.errors[key as keyof typeof form.errors];
const submit = (): void => { if (form.processing) return; form.transform((data) => ({ ...data, link_vehicle_to_contact: Boolean(data.contact_id) && data.link_vehicle_to_contact, faults: data.faults.map((item) => item.trim()).filter(Boolean), lines: data.lines.map(({ key, item_search, ...line }) => line), schedules: data.schedules.map(({ key, ...entry }) => entry) })); props.mode === 'edit' ? form.put(props.action) : form.post(props.action); };
useUnsavedChanges(form);
</script>

<template>
    <Head :title="mode === 'edit' ? `Edit Job #${job_card?.number}` : 'New Job Card'" />
    <DealerLayout>
        <Link :href="job_card ? `/app/service/job-cards/${job_card.id}` : '/app/service/job-cards'" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back to job cards</Link>
        <div class="mt-3"><div class="text-xs font-bold uppercase text-h2o-700">Service</div><h1 class="mt-1 text-2xl font-bold text-slate-950">{{ mode === 'edit' ? `Edit Job #${job_card?.number}` : 'New Job Card' }}</h1></div>
        <form class="mt-6 space-y-5" @submit.prevent="submit">
            <section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><ClipboardList class="text-h2o-800" :size="20" /><h2 class="font-bold text-slate-900">Job details</h2></div>
                <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="h2o-label">Date and time</label><input v-model="form.date" type="datetime-local" required class="h2o-field mt-1 w-full"><span v-if="form.errors.date" class="h2o-error">{{ form.errors.date }}</span></div>
                    <div><label class="h2o-label">Status</label><div class="h2o-field mt-1 flex w-full items-center bg-slate-50 font-semibold capitalize">{{ form.status }}</div></div>
                    <div><label class="h2o-label">Pipeline</label><select v-model="form.job_card_pipeline_id" class="h2o-field mt-1 w-full"><option :value="null">No pipeline</option><option v-for="item in pipelines" :key="item.id" :value="item.id">{{ item.name }}</option></select></div>
                    <div><label for="job-closed-pipeline" class="h2o-label">Closed pipeline</label><select id="job-closed-pipeline" v-model="form.job_card_work_category_id" class="h2o-field mt-1 w-full" :class="{ 'border-red-500': form.errors.job_card_work_category_id }"><option :value="null">Please Choose</option><option v-for="item in work_categories" :key="item.id" :value="item.id">{{ item.name }}</option></select><span v-if="form.errors.job_card_work_category_id" class="h2o-error">{{ form.errors.job_card_work_category_id }}</span></div>
                    <div><label class="h2o-label">Primary technician</label><select v-model="form.technician_id" class="h2o-field mt-1 w-full" :class="{ 'border-red-500': form.errors.technician_id }"><option :value="null">Not assigned</option><option v-for="item in technicians" :key="item.id" :value="item.id">{{ item.name }}</option></select><span v-if="form.errors.technician_id" class="h2o-error">{{ form.errors.technician_id }}</span><p v-if="!technicians.length" class="mt-1 text-sm text-slate-600">Set up a Technician in Manage → Users to assign this job card.</p></div>
                    <div><label class="h2o-label">Priority</label><select v-model="form.priority" class="h2o-field mt-1 w-full"><option :value="0">Standard</option><option :value="1">Medium</option><option :value="2">High</option></select></div>
                    <div><label class="h2o-label">Reference</label><input v-model="form.reference" maxlength="255" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Warranty partner</label><select v-model="form.warranty_partner_id" class="h2o-field mt-1 w-full"><option :value="null">Not applicable</option><option v-for="item in warranty_partners" :key="item.id" :value="item.id">{{ item.name }}</option></select></div>
                    <div v-if="form.warranty_partner_id"><label class="h2o-label">Claim number</label><input v-model="form.claim_number" maxlength="255" class="h2o-field mt-1 w-full"></div>
                </div>
            </section>

            <section class="grid gap-5 lg:grid-cols-2">
                <div class="relative rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex flex-wrap items-center justify-between gap-3"><div class="flex items-center gap-2 font-bold text-slate-900"><UserRound :size="19" class="text-h2o-800" /> Customer</div><button v-if="contact_store_url" type="button" class="h2o-button-secondary" @click="contactOpen = false; customerDialogOpen = true"><CirclePlus :size="16" /> Create customer</button></div>
                    <div aria-live="polite">
                        <Link v-if="stockVehicleUrl" :href="stockVehicleUrl" class="mt-3 inline-block rounded-md bg-h2o-50 px-3 py-2 text-sm font-bold text-h2o-900 hover:underline">
                            STOCK VEHICLE
                        </Link>
                    </div>
                    <p v-if="customerWarning" role="alert" class="mt-3 text-sm text-amber-700">{{ customerWarning }}</p><label class="h2o-label mt-4 block">Search active contacts</label><div class="relative mt-1"><Search class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input v-model="contactQuery" autocomplete="off" class="h2o-field w-full pl-9" placeholder="Name, email or phone"></div><div v-if="contactOpen" class="absolute z-30 mt-1 max-h-56 w-[calc(100%-2.5rem)] overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="contact in contactMatches" :key="contact.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseContact(contact)"><span class="block text-sm font-bold">{{ contact.name }}</span><span class="text-xs text-slate-500">{{ contact.email || contact.phone }}</span></button><div v-if="!contactMatches.length" class="p-3 text-sm text-slate-500">No active contacts found.</div></div><RecentContacts v-if="!form.contact_id" :url="contact_matches_url" result="contacts" label="Recent customers" @choose="contact => chooseContact(contact as ContactMatch)" /><div v-if="form.contact_id" class="mt-3 space-y-2"><Link :href="`/app/contacts/${form.contact_id}`" class="text-sm text-h2o-800 underline">Manage customer’s vehicle associations</Link><template v-if="linkedVehicles.length"><label class="h2o-label block">Linked vehicle<select v-model="linkedVehicleId" class="h2o-field mt-1 w-full"><option value="">Choose vehicle</option><option v-for="vehicle in linkedVehicles" :key="vehicle.link_id" :value="vehicle.link_id">{{ vehicle.registration }} · {{ vehicle.make }} {{ vehicle.model }}</option></select></label><button type="button" class="h2o-button-secondary" :disabled="!linkedVehicleId" @click="applyLinkedVehicle">Use linked vehicle</button></template><p v-if="linkedVehicleError" class="h2o-error">{{ linkedVehicleError }}</p></div><div v-if="form.contact_id" class="mt-4 space-y-3"><label class="flex items-start gap-2 text-sm"><input v-model="form.link_vehicle_to_contact" type="checkbox" class="mt-1"><span>Link this vehicle to the customer when saving the job card.</span></label><template v-if="form.errors.reassign_vehicle_contact"><p role="alert" class="h2o-error">{{ form.errors.reassign_vehicle_contact }}</p><label class="flex items-start gap-2 text-sm"><input v-model="form.reassign_vehicle_contact" type="checkbox" class="mt-1"><span>Reassign this vehicle from the previous customer to the selected customer.</span></label></template></div><a v-if="form.contact_id" :href="`/app/contacts/${form.contact_id}/edit`" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm font-semibold text-h2o-800 underline">Edit customer</a><span v-if="form.errors.contact_id" class="h2o-error">{{ form.errors.contact_id }}</span></div>
                <div class="relative rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center gap-2 font-bold text-slate-900"><Car :size="19" class="text-h2o-800" /> Vehicle</div><label class="h2o-label mt-4 block">Registration</label><div class="mt-1 flex gap-2"><div class="relative min-w-0 flex-1"><Search class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input v-model="form.registration" required autocomplete="off" class="h2o-field w-full pl-9 uppercase" placeholder="Search or enter registration" @keydown.enter.prevent="lookupRegistration"></div><button type="button" class="h2o-button-primary shrink-0" :disabled="motorcheckLoading || !form.registration.trim()" :title="mode === 'create' ? 'Look up registration' : 'Look up registration with Motorcheck'" @click="lookupRegistration"><LoaderCircle v-if="motorcheckLoading" :size="17" class="animate-spin" /><Search v-else :size="17" /><span class="hidden sm:inline">{{ mode === 'create' ? 'Look up' : 'Motorcheck' }}</span></button></div><p v-if="!motorcheck.enabled" class="mt-2 text-sm text-amber-700">Motorcheck is inactive or its credentials are incomplete. Enable it in Integrations to look up vehicles outside the dealer records.</p><p v-if="motorcheckMessage" class="mt-2 text-sm font-semibold text-emerald-700">{{ motorcheckMessage }}</p><p v-if="motorcheckError" class="mt-2 text-sm font-semibold text-red-700">{{ motorcheckError }}</p><div v-if="vehicleOpen" class="absolute z-30 mt-1 max-h-56 w-[calc(100%-2.5rem)] overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="vehicle in vehicleMatches" :key="vehicle.id ?? vehicle.registration" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseVehicle(vehicle)"><span class="block text-sm font-bold">{{ vehicle.registration }} · {{ vehicle.make }} {{ vehicle.model }}</span><span class="text-xs text-slate-500">{{ vehicle.trim }} · {{ vehicle.status }}</span></button><div v-if="!vehicleMatches.length" class="p-3 text-sm text-slate-500">No vehicle found. Look up the registration or complete the fields below.</div></div><div class="mt-4 grid grid-cols-2 gap-3"><input v-model="form.vehicle_make" class="h2o-field" placeholder="Make"><input v-model="form.vehicle_model" class="h2o-field" placeholder="Model"><input v-model="form.vehicle_trim" class="h2o-field" placeholder="Trim"><input v-model="form.vehicle_vin" class="h2o-field" placeholder="VIN / chassis"><div><label class="h2o-label">Engine</label><input v-model="form.vehicle_engine" class="h2o-field mt-1 w-full" maxlength="10"></div><div><label class="h2o-label">Fuel type</label><input v-model="form.vehicle_fuel" class="h2o-field mt-1 w-full" maxlength="50"></div><div><label class="h2o-label">First registration</label><input v-model="form.date_first_reg" type="date" class="h2o-field mt-1 w-full" :class="{ 'border-red-500': form.errors.date_first_reg }"><span v-if="form.errors.date_first_reg" class="h2o-error">{{ form.errors.date_first_reg }}</span></div></div><span v-if="form.errors.registration" class="h2o-error">{{ form.errors.registration }}</span></div>
            </section>

            <section class="overflow-visible rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-4 border-b border-slate-200 px-5 py-4 md:flex-row md:items-start md:justify-between">
                    <div class="flex items-center gap-3">
                        <Wrench class="shrink-0 text-h2o-800" :size="20" />
                        <div>
                            <h2 class="font-bold text-slate-900">Parts and labour</h2>
                            <p class="text-xs text-slate-500">Parts leave stock when the job card is closed.</p>
                        </div>
                    </div>
                    <div v-if="templates.length || template_store_url" class="w-full space-y-2 md:ml-auto md:w-96">
                        <details v-if="templates.length" class="rounded-md border border-slate-200 bg-slate-50 p-3">
                            <summary class="cursor-pointer text-sm font-semibold">Apply job card template</summary>
                            <p class="mt-2 text-sm text-slate-500">Replaces the current faults and lines. Customer, vehicle and appointments remain as entered.</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <select v-model="templateId" class="h2o-field min-w-0 flex-1" aria-label="Job card template">
                                    <option value="">Choose template</option>
                                    <option v-for="template in templates" :key="template.id" :value="template.id">{{ template.title }}</option>
                                </select>
                                <button type="button" class="h2o-button-secondary" :disabled="!templateId" @click="applyTemplate">Apply template</button>
                            </div>
                            <p v-if="templateError" class="mt-2 text-sm text-amber-700">{{ templateError }}</p>
                        </details>
                        <div v-if="template_store_url" class="flex justify-end">
                            <button type="button" class="h2o-button-secondary" :disabled="form.processing || templateForm.processing" @click="reviewTemplate"><Save :size="17" /> Save as template</button>
                        </div>
                    </div>
                </div>
                <div class="space-y-4 p-4 sm:p-5"><p v-if="!form.lines.length" class="text-sm text-slate-500">No parts or labour added.</p><div v-for="(line, index) in form.lines" :key="line.key" class="grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 xl:grid-cols-[7rem_minmax(12rem,1fr)_minmax(12rem,1.2fr)_6rem_8rem_6rem_6rem_7rem_2.5rem]">
                    <div><label class="h2o-label">Type</label><select v-model="line.item_type" class="h2o-field mt-1 w-full" @change="resetLine(line)"><option value="cost">Cost</option><option value="part">Part</option></select></div>
                    <div class="relative"><label class="h2o-label">Item</label><input v-model="line.item_search" required autocomplete="off" class="h2o-field mt-1 w-full" placeholder="Search catalogue" @input="queueItemSearch(line)"><div v-if="itemMatches[line.key]?.length" class="absolute z-20 mt-1 max-h-56 w-96 overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="item in itemMatches[line.key]" :key="item.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseItem(line,item)"><span class="block text-sm font-bold">{{ item.code }} · {{ item.description }}</span><span class="text-xs text-slate-500">{{ item.meta }} · {{ money(Number(item.unit_price_net)) }}</span></button></div><a v-if="line.item_type === 'cost' && can_create_cost && !line.item_id && itemSearchComplete[line.key] && !itemMatches[line.key]?.length"
                        :href="'/app/manage/costs/create?name=' + encodeURIComponent(line.item_search.trim())" target="_blank" rel="noopener"
                        class="mt-1 block text-sm font-semibold text-h2o-800 underline">Create cost “{{ line.item_search.trim() }}”</a>
                        <a v-if="line.item_type === 'part' && can_create_part && !line.item_id && itemSearchComplete[line.key] && !itemMatches[line.key]?.length"
                            :href="'/app/parts/create?code=' + encodeURIComponent(line.item_search.trim())" target="_blank" rel="noopener"
                            class="mt-1 block text-sm font-semibold text-h2o-800 underline">Add part to stock</a>
                        <button v-if="can_create_part && line.item_type === 'part' && line.item_search.trim().length >= 2 && !line.item_id && itemSearchComplete[line.key] && !itemMatches[line.key]?.length"
                            type="button" class="mt-1 block text-sm text-h2o-800 underline" @click="queueItemSearch(line)">Search again</button><span v-if="error(`lines.${index}.item_id`)" class="h2o-error">{{ error(`lines.${index}.item_id`) }}</span></div>
                    <div><label class="h2o-label">Description</label><input v-model="line.description" readonly required maxlength="1000" class="h2o-field mt-1 w-full bg-slate-100"><input v-model="line.additional_description" maxlength="10000" class="h2o-field mt-2 w-full" placeholder="Additional description"></div>
                    <div><label class="h2o-label">Qty</label><input v-model="line.quantity" type="number" min="0.01" max="999.99" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Unit ex VAT</label><input v-model="line.unit_price_net" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Disc %</label><input v-model="line.discount_rate" type="number" min="0" max="100" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">VAT %</label><input v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" class="h2o-field mt-1 w-full" @input="line.vat_type_id = null"><span v-if="error(`lines.${index}.vat_type_id`)" class="h2o-error">{{ error(`lines.${index}.vat_type_id`) }}</span></div><div><div class="h2o-label">Net</div><div class="mt-2 font-bold">{{ money(lineNet(line)) }}</div></div><button type="button" class="mt-6 grid size-10 place-items-center text-red-600" title="Remove line" @click="form.lines.splice(index,1)"><Trash2 :size="18" /></button>
                </div><button type="button" class="h2o-button-secondary" @click="form.lines.push(makeLine())"><CirclePlus :size="17" /> Add line</button></div>
                <dl class="ml-auto grid max-w-md grid-cols-2 gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4 text-sm"><dt>Subtotal</dt><dd class="text-right font-bold">{{ money(totalNet) }}</dd><dt>VAT</dt><dd class="text-right font-bold">{{ money(totalVat) }}</dd><dt class="border-t pt-2 font-bold">Total</dt><dd class="border-t pt-2 text-right text-lg font-bold">{{ money(totalNet + totalVat) }}</dd></dl>
            </section>

            <section class="grid gap-5 lg:grid-cols-2"><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><label class="h2o-label">Customer instructions</label><textarea v-model="form.instructions" rows="4" class="h2o-field mt-1 w-full"></textarea><label class="h2o-label mt-4 block">Job description</label><textarea v-model="form.job_description" rows="4" class="h2o-field mt-1 w-full"></textarea></div><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><label class="h2o-label">Advisor notes</label><textarea v-model="form.advisor_notes" rows="4" class="h2o-field mt-1 w-full"></textarea><label class="h2o-label mt-4 block">Reported faults</label><div v-for="(_, index) in form.faults" :key="index" class="mt-2 flex gap-2"><input v-model="form.faults[index]" maxlength="1000" class="h2o-field flex-1"><button type="button" class="grid size-10 place-items-center text-red-600" title="Remove fault" @click="form.faults.splice(index,1)"><Trash2 :size="17" /></button></div><button type="button" class="h2o-button-secondary mt-3" @click="form.faults.push('')"><CirclePlus :size="16" /> Add fault</button></div></section>

            <section class="rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b px-5 py-4"><CalendarClock class="text-h2o-800" :size="20" /><div><h2 class="font-bold">Technician appointments</h2><p class="text-xs text-slate-500">Overlapping appointments are permitted.</p></div></div><div class="space-y-3 p-5"><div v-for="(entry,index) in form.schedules" :key="entry.key" class="grid gap-3 sm:grid-cols-[1fr_1fr_7rem_1fr_2.5rem]"><select v-model="entry.user_id" class="h2o-field"><option :value="null">Technician</option><option v-for="item in technicians" :key="item.id" :value="item.id">{{ item.name }}</option></select><input v-model="entry.start" type="datetime-local" class="h2o-field"><input v-model="entry.length" type="number" min="5" max="1440" step="5" class="h2o-field" title="Minutes"><input v-model="entry.details" maxlength="200" class="h2o-field" placeholder="Appointment details"><button type="button" class="grid size-10 place-items-center text-red-600" title="Remove appointment" @click="form.schedules.splice(index,1)"><Trash2 :size="17" /></button></div><button type="button" class="h2o-button-secondary" @click="form.schedules.push(makeAppointment())"><CirclePlus :size="17" /> Add appointment</button></div></section>

            <details class="rounded-lg border border-slate-200 bg-white shadow-sm"><summary class="cursor-pointer px-5 py-4 font-bold text-slate-900">Workshop inspection and service details</summary><div class="grid gap-4 border-t p-5 sm:grid-cols-2 lg:grid-cols-4"><div><label class="h2o-label">Odometer</label><div class="mt-1 flex gap-2"><input v-model="form.odometer" type="number" min="0" class="h2o-field min-w-0 flex-1"><select v-model="form.odometer_type" class="h2o-field w-24"><option value="km">km</option><option value="miles">miles</option></select></div></div><div><label class="h2o-label">Next service</label><input v-model="form.next_service" type="date" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Next service odometer</label><input v-model="form.next_service_odometer" type="number" min="0" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Tyre size</label><input v-model="form.vehicle_detail.tyre_size" class="h2o-field mt-1 w-full"></div><div v-for="field in inspectionFields" :key="field"><label class="h2o-label">{{ field.toUpperCase() }}</label><input v-model="form.vehicle_detail[field]" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Wheel nut location</label><input v-model="form.vehicle_detail.nut_location" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Oil type</label><input v-model="form.vehicle_detail.oil_type" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Oil amount</label><input v-model="form.vehicle_detail.oil_amount" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Gear oil</label><input v-model="form.vehicle_detail.gear_oil" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Coolant</label><input v-model="form.vehicle_detail.coolant_amount" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">AdBlue</label><input v-model="form.vehicle_detail.ad_blue_amount" class="h2o-field mt-1 w-full"></div></div></details>
            <div v-if="Object.keys(form.errors).length" class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700">Please review the highlighted fields. {{ Object.values(form.errors)[0] }}</div>
            <div v-if="mode === 'create' && health_checks.length" class="rounded-lg border border-slate-200 bg-white p-5">
                <label class="block max-w-sm text-sm font-semibold">Health check
                    <select v-model="form.health_check_id" class="h2o-field mt-1 w-full">
                        <option :value="null">No health check</option>
                        <option v-for="check in health_checks" :key="check.id" :value="check.id">{{ check.name }}</option>
                    </select>
                </label>
                <p v-if="form.errors.health_check_id" class="h2o-error" role="alert">{{ form.errors.health_check_id }}</p>
            </div>
            <div class="flex gap-3"><button type="submit" class="h2o-button-primary" :disabled="form.processing || templateForm.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : mode === 'edit' ? 'Update job card' : 'Create job card' }}</button><Link href="/app/service/job-cards" class="h2o-button-secondary">Cancel</Link></div>
        </form>
        <JobCardCustomerDialog v-if="customerDialogOpen && contact_store_url" :action="contact_store_url" :fields="contact_custom_fields" @close="customerDialogOpen = false" @created="customerCreated" />
        <ConfirmDialog
            :open="saveTemplateOpen"
            title="Save as template"
            description="Save the current parts, labour and reported faults as a reusable template. You can continue filling in this job card after saving the template."
            confirm-label="Save template"
            :processing="templateForm.processing"
            @close="!templateForm.processing && (saveTemplateOpen = false)"
            @confirm="saveTemplate"
        >
            <label for="job-card-template-title" class="h2o-label block">Template title</label>
            <input id="job-card-template-title" v-model="templateForm.title" type="text" required maxlength="255" class="h2o-field mt-1 w-full" :disabled="templateForm.processing" @keydown.enter.prevent="saveTemplate" />
            <p class="mt-3 text-sm text-slate-500">{{ form.lines.length }} lines and {{ form.faults.filter(fault => fault.trim()).length }} reported faults.</p>
            <p v-for="error in templateForm.errors" :key="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
        </ConfirmDialog>
    </DealerLayout>
</template>
