<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CalendarDays,
    CarFront,
    CheckCircle2,
    CircleDollarSign,
    Clock3,
    Link2,
    Mail,
    MapPin,
    MessageSquareText,
    Pencil,
    Phone,
    Plus,
    Search,
    Send,
    UserRound,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import CustomFieldsDisplay from '../../../Components/CustomFieldsDisplay.vue';
import LeadDocumentsPanel, { type LeadDocumentItem } from '../../../Components/LeadDocumentsPanel.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Address {
    line_1: string;
    line_2: string;
    town: string;
    county: string;
    postcode: string;
    country: string;
}

interface LeadVehicle {
    id: number;
    vehicle_id: number | null;
    registration: string;
    make: string;
    model: string;
    trim: string | null;
    image: string | null;
    viewed_at: string | null;
}

interface LeadNote {
    id: number;
    content: string;
    author: string | null;
    created_at: string | null;
}

interface LeadDetails {
    id: number;
    custom_fields: Record<string, unknown>;
    display_name: string;
    first_name: string;
    last_name: string;
    email: string;
    mobile: string | null;
    phone_number: string;
    status: string;
    status_label: string;
    source_label: string | null;
    salesperson: { id: number; name: string } | null;
    contact: { id: number; name: string; url: string } | null;
    address: Address;
    created_at: string | null;
    closed_at: string | null;
    converted_at: string | null;
    viewed_vehicles: LeadVehicle[];
    notes: LeadNote[];
    documents: LeadDocumentItem[];
    counts: { quotes: number; reminders: number };
}

interface VehicleMatch {
    id: number;
    registration: string;
    make: string;
    model: string;
    trim: string;
    status: string;
    year: number | null;
    image: string | null;
}

interface Actions {
    edit_url: string | null;
    close_url: string | null;
    convert_url: string | null;
    add_vehicle_url: string | null;
    add_note_url: string | null;
    document_upload_url: string | null;
    vehicle_matches_url: string | null;
    create_quote_url: string | null;
}

type PendingAction = {
    type: 'close' | 'convert' | 'vehicle' | 'note';
    url: string;
};

const props = defineProps<{ lead: LeadDetails; actions: Actions }>();
const page = usePage<AppPageProps>();
const actionForm = useForm<{ status?: string; contact_id?: number }>({});
const noteForm = useForm({ content: '' });
const vehicleForm = useForm<{ vehicle_id: number | null }>({ vehicle_id: null });
const pendingAction = ref<PendingAction | null>(null);
const vehicleDialogOpen = ref(false);
const vehicleSearch = ref('');
const vehicleResults = ref<VehicleMatch[]>([]);
const searchingVehicles = ref(false);

const address = computed(() => Object.values(props.lead.address).filter(Boolean).join(', '));
const terminal = computed(() => props.lead.status !== 'open');
const dialogTitle = computed(() => ({
    close: 'Close this lead?',
    convert: 'Convert this lead?',
    vehicle: 'Remove this vehicle entry?',
    note: 'Remove this note?',
}[pendingAction.value?.type ?? 'close']));
const dialogDescription = computed(() => ({
    close: 'Closed leads cannot be reopened. A future enquiry must be recorded as a new lead.',
    convert: 'The lead will become a customer contact and cannot return to open status.',
    vehicle: 'This removes only this viewing entry from the lead history.',
    note: 'This note will no longer appear in the operational history.',
}[pendingAction.value?.type ?? 'close']));
const confirmLabel = computed(() => ({
    close: 'Close lead',
    convert: 'Convert lead',
    vehicle: 'Remove vehicle',
    note: 'Remove note',
}[pendingAction.value?.type ?? 'close']));

const formatDate = (value: string | null, withTime = false): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        ...(withTime ? { timeStyle: 'short' as const } : {}),
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const statusClasses = computed(() => ({
    open: 'border-sky-200 bg-sky-50 text-sky-800',
    closed: 'border-slate-200 bg-slate-100 text-slate-700',
    converted: 'border-emerald-200 bg-emerald-50 text-emerald-800',
}[props.lead.status] ?? 'border-slate-200 bg-white text-slate-700'));
const actionError = computed(() => actionForm.errors.status || actionForm.errors.contact_id);

const confirmAction = (): void => {
    if (!pendingAction.value) {
        return;
    }

    const action = pendingAction.value;
    const options = {
        preserveScroll: true,
        onFinish: () => { pendingAction.value = null; },
    };

    if (action.type === 'close' || action.type === 'convert') {
        actionForm.patch(action.url, options);
        return;
    }

    actionForm.delete(action.url, options);
};

const addNote = (): void => {
    if (!props.actions.add_note_url) {
        return;
    }

    noteForm.post(props.actions.add_note_url, {
        preserveScroll: true,
        onSuccess: () => noteForm.reset(),
    });
};

const searchVehicles = async (): Promise<void> => {
    if (!props.actions.vehicle_matches_url) {
        return;
    }

    searchingVehicles.value = true;
    const url = new URL(props.actions.vehicle_matches_url, window.location.origin);
    url.searchParams.set('search', vehicleSearch.value);

    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (response.ok) {
            vehicleResults.value = ((await response.json()) as { vehicles: VehicleMatch[] }).vehicles;
        }
    } finally {
        searchingVehicles.value = false;
    }
};

const openVehicleDialog = (): void => {
    vehicleDialogOpen.value = true;
    void searchVehicles();
};

const addVehicle = (): void => {
    if (!props.actions.add_vehicle_url || !vehicleForm.vehicle_id) {
        return;
    }

    vehicleForm.post(props.actions.add_vehicle_url, {
        preserveScroll: true,
        onSuccess: () => {
            vehicleDialogOpen.value = false;
            vehicleForm.reset();
            vehicleSearch.value = '';
        },
    });
};
</script>

<template>
    <Head :title="lead.display_name" />

    <DealerLayout>
        <Link :href="`/app/correspondence/lead/${lead.id}`" class="h2o-button-secondary">Email / history</Link>
        <Link href="/app/leads" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to Lead Manager
        </Link>

        <div class="mt-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="text-xs font-bold uppercase text-h2o-700">Lead #{{ lead.id }}</div>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClasses">{{ lead.status_label }}</span>
                </div>
                <h1 class="mt-2 truncate text-2xl font-bold text-slate-950">{{ lead.display_name }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ lead.source_label || 'No source recorded' }} · Created {{ formatDate(lead.created_at) }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-secondary"><Pencil :size="17" /> Edit</Link>
                <button v-if="actions.close_url" type="button" class="h2o-button-secondary" @click="pendingAction = { type: 'close', url: actions.close_url! }">
                    <XCircle :size="17" /> Close
                </button>
                <button v-if="actions.convert_url" type="button" class="h2o-button-primary" @click="pendingAction = { type: 'convert', url: actions.convert_url! }">
                    <CheckCircle2 :size="17" /> Convert to contact
                </button>
            </div>
        </div>

        <div v-if="actionError" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">
            {{ actionError }}
        </div>

        <div v-if="terminal" class="mt-5 rounded-lg border p-4 text-sm" :class="lead.status === 'converted' ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-slate-200 bg-slate-100 text-slate-700'">
            <div class="font-bold">This lead is {{ lead.status }} and its history is read-only.</div>
            <p v-if="lead.status === 'closed'" class="mt-1">A later enquiry from this person should be created as a new lead.</p>
            <p v-else class="mt-1">Current identity details now follow the linked contact record.</p>
        </div>

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-6">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><UserRound :size="19" /></div>
                        <h2 class="font-bold text-slate-900">Lead details</h2>
                    </div>
                    <dl class="grid gap-x-8 gap-y-5 p-5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Email</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900"><Mail :size="16" class="text-slate-400" /> {{ lead.email || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Mobile</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900"><Phone :size="16" class="text-slate-400" /> {{ lead.mobile || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Phone</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ lead.phone_number || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Salesperson</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ lead.salesperson?.name || 'Unassigned' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Address</dt>
                            <dd class="mt-1.5 flex items-start gap-2 font-semibold text-slate-900"><MapPin :size="16" class="mt-0.5 shrink-0 text-slate-400" /> {{ address || '-' }}</dd>
                        </div>
                    </dl>
                </section>

                <LeadDocumentsPanel
                    :documents="lead.documents"
                    :upload-url="actions.document_upload_url"
                    :timezone="page.props.locale.timezone"
                />

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="flex items-center gap-3">
                            <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><CarFront :size="19" /></div>
                            <div>
                                <h2 class="font-bold text-slate-900">Viewed vehicles</h2>
                                <p class="mt-0.5 text-sm text-slate-500">Each visit is retained as a separate history entry.</p>
                            </div>
                        </div>
                        <button v-if="actions.add_vehicle_url" type="button" class="h2o-button-secondary" @click="openVehicleDialog"><Plus :size="17" /> Add</button>
                    </div>
                    <div v-if="lead.viewed_vehicles.length" class="divide-y divide-slate-100">
                        <article v-for="vehicle in lead.viewed_vehicles" :key="vehicle.id" class="flex items-center gap-4 p-4 sm:px-5">
                            <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-400">
                                <img v-if="vehicle.image" :src="vehicle.image" :alt="vehicle.registration" class="size-full object-cover">
                                <CarFront v-else :size="24" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900">{{ vehicle.registration }}</div>
                                <div class="truncate text-sm text-slate-600">{{ [vehicle.make, vehicle.model, vehicle.trim].filter(Boolean).join(' ') }}</div>
                                <div class="mt-1 text-xs text-slate-500">Viewed {{ formatDate(vehicle.viewed_at, true) }}</div>
                            </div>
                            <Link v-if="actions.create_quote_url && vehicle.vehicle_id" :href="`${actions.create_quote_url}&vehicle_id=${vehicle.vehicle_id}`" class="h2o-button-secondary shrink-0"><CircleDollarSign :size="17" /> Build quote</Link>
                            <button v-if="actions.add_vehicle_url" type="button" class="grid size-9 place-items-center rounded-md text-slate-400 hover:bg-red-50 hover:text-red-700" title="Remove entry" :aria-label="`Remove ${vehicle.registration}`" @click="pendingAction = { type: 'vehicle', url: `/app/leads/${lead.id}/vehicles/${vehicle.id}` }">
                                <X :size="18" />
                            </button>
                        </article>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">No viewed vehicles recorded yet.</div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><MessageSquareText :size="19" /></div>
                        <h2 class="font-bold text-slate-900">Notes</h2>
                    </div>
                    <form v-if="actions.add_note_url" class="border-b border-slate-200 p-5" @submit.prevent="addNote">
                        <textarea v-model="noteForm.content" class="h2o-field min-h-24 w-full resize-y" placeholder="Add a note to this lead" />
                        <div class="mt-3 flex items-center justify-between gap-3">
                            <p v-if="noteForm.errors.content" class="text-sm text-red-700">{{ noteForm.errors.content }}</p>
                            <span v-else />
                            <button type="submit" class="h2o-button-primary" :disabled="noteForm.processing"><Send :size="17" /> Add note</button>
                        </div>
                    </form>
                    <div v-if="lead.notes.length" class="divide-y divide-slate-100">
                        <article v-for="note in lead.notes" :key="note.id" class="flex items-start gap-3 p-5">
                            <div class="min-w-0 flex-1">
                                <p class="whitespace-pre-wrap text-sm text-slate-800">{{ note.content }}</p>
                                <div class="mt-2 text-xs text-slate-500">{{ note.author || 'Unknown user' }} · {{ formatDate(note.created_at, true) }}</div>
                            </div>
                            <button v-if="actions.add_note_url" type="button" class="grid size-8 place-items-center rounded-md text-slate-400 hover:bg-red-50 hover:text-red-700" title="Remove note" aria-label="Remove note" @click="pendingAction = { type: 'note', url: `/app/leads/${lead.id}/notes/${note.id}` }">
                                <X :size="17" />
                            </button>
                        </article>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">No notes recorded yet.</div>
                </section>
            </div>

            <aside class="space-y-6">
                <section v-if="lead.contact" class="rounded-lg border border-emerald-200 bg-emerald-50 p-5">
                    <div class="flex items-center gap-2 font-bold text-emerald-900"><Link2 :size="18" /> Linked contact</div>
                    <Link :href="lead.contact.url" class="mt-3 block font-semibold text-emerald-900 hover:underline">{{ lead.contact.name }}</Link>
                    <div class="mt-1 text-xs text-emerald-800">Contact #{{ lead.contact.id }}</div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><CalendarDays :size="19" /></div>
                        <h2 class="font-bold text-slate-900">Timeline</h2>
                    </div>
                    <dl class="divide-y divide-slate-100 px-5 text-sm">
                        <div class="flex items-center justify-between gap-4 py-3.5"><dt class="flex items-center gap-2 text-slate-600"><Clock3 :size="16" /> Created</dt><dd class="font-semibold text-slate-800">{{ formatDate(lead.created_at) }}</dd></div>
                        <div v-if="lead.closed_at" class="flex items-center justify-between gap-4 py-3.5"><dt class="text-slate-600">Closed</dt><dd class="font-semibold text-slate-800">{{ formatDate(lead.closed_at) }}</dd></div>
                        <div v-if="lead.converted_at" class="flex items-center justify-between gap-4 py-3.5"><dt class="text-slate-600">Converted</dt><dd class="font-semibold text-slate-800">{{ formatDate(lead.converted_at) }}</dd></div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Related records</h2></div>
                    <div class="grid grid-cols-2 divide-x divide-slate-100">
                        <div class="p-5 text-center"><Link :href="`/app/quotes?lead_id=${lead.id}`" class="block rounded-md hover:bg-h2o-50"><CircleDollarSign class="mx-auto text-h2o-700" :size="21" /><div class="mt-2 text-2xl font-bold text-slate-900">{{ lead.counts.quotes }}</div><div class="text-xs font-semibold text-slate-500">Quotes</div></Link><Link v-if="actions.create_quote_url" :href="actions.create_quote_url" class="mt-3 inline-flex items-center gap-1 text-xs font-bold text-h2o-800 hover:underline"><Plus :size="14" /> New quote</Link></div>
                        <div class="p-5 text-center"><CalendarDays class="mx-auto text-h2o-700" :size="21" /><div class="mt-2 text-2xl font-bold text-slate-900">{{ lead.counts.reminders }}</div><div class="text-xs font-semibold text-slate-500">Reminders</div></div>
                    </div>
                </section>
            </aside>
        </div>

        <CustomFieldsDisplay :values="lead.custom_fields" />

        <div v-if="vehicleDialogOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-label="Add viewed vehicle" @click.self="vehicleDialogOpen = false">
            <div class="max-h-[85vh] w-full max-w-2xl overflow-hidden rounded-lg bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div><h2 class="font-bold text-slate-900">Add viewed vehicle</h2><p class="mt-0.5 text-sm text-slate-500">Repeat visits to the same vehicle are allowed.</p></div>
                    <button type="button" class="grid size-9 place-items-center rounded-md text-slate-500 hover:bg-slate-100" aria-label="Close" @click="vehicleDialogOpen = false"><X :size="20" /></button>
                </div>
                <form class="border-b border-slate-200 p-4" @submit.prevent="searchVehicles">
                    <div class="flex gap-2">
                        <div class="relative flex-1"><Search class="pointer-events-none absolute left-3 top-3 text-slate-400" :size="18" /><input v-model="vehicleSearch" type="search" class="h2o-field w-full pl-10" placeholder="Registration, make or model"></div>
                        <button type="submit" class="h2o-button-secondary" :disabled="searchingVehicles">Search</button>
                    </div>
                </form>
                <div class="max-h-[50vh] overflow-y-auto divide-y divide-slate-100">
                    <label v-for="vehicle in vehicleResults" :key="vehicle.id" class="flex cursor-pointer items-center gap-4 p-4 hover:bg-h2o-50/40">
                        <input v-model="vehicleForm.vehicle_id" type="radio" :value="vehicle.id" class="size-4 accent-h2o-800">
                        <div class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-400"><img v-if="vehicle.image" :src="vehicle.image" :alt="vehicle.registration" class="size-full object-cover"><CarFront v-else :size="22" /></div>
                        <div class="min-w-0 flex-1"><div class="font-bold text-slate-900">{{ vehicle.registration }}</div><div class="truncate text-sm text-slate-600">{{ [vehicle.year, vehicle.make, vehicle.model, vehicle.trim].filter(Boolean).join(' ') }}</div></div>
                        <span class="text-xs font-semibold capitalize text-slate-500">{{ vehicle.status }}</span>
                    </label>
                    <div v-if="!searchingVehicles && vehicleResults.length === 0" class="p-8 text-center text-sm text-slate-500">No matching vehicles found.</div>
                </div>
                <div class="flex justify-end gap-3 border-t border-slate-200 p-4">
                    <button type="button" class="h2o-button-secondary" @click="vehicleDialogOpen = false">Cancel</button>
                    <button type="button" class="h2o-button-primary" :disabled="!vehicleForm.vehicle_id || vehicleForm.processing" @click="addVehicle"><Plus :size="17" /> Add vehicle</button>
                </div>
            </div>
        </div>

        <ConfirmDialog
            :open="pendingAction !== null"
            :title="dialogTitle"
            :description="dialogDescription"
            :confirm-label="confirmLabel"
            :processing="actionForm.processing"
            :danger="pendingAction?.type !== 'convert'"
            @close="pendingAction = null"
            @confirm="confirmAction"
        />
    </DealerLayout>
</template>
