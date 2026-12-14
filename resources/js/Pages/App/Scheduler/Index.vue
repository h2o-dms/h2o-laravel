<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, Check, ChevronLeft, ChevronRight, Clock3, Pencil, Plus, Search, Trash2, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import JobCardStatusBadge from '../../../Components/JobCardStatusBadge.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Technician { id: number; name: string; colour: string; border: string }
interface JobMatch { id: number; number: number; status: string; registration: string; contact: string; vehicle: string; suggested_minutes?: number }
interface ScheduleEvent {
    id: number; technician_id: number; job_card_id: number; start: string; date: string; start_time: string; end_time: string;
    length: number; status: 'active' | 'complete'; details: string | null; update_url: string; delete_url: string;
    job: { number: number; status: string; registration: string; contact: string; vehicle: string; instructions: string | null; description: string | null; faults: string[]; url: string | null };
}

const props = defineProps<{
    booking_email_prompt: { url: string; channels: ('email' | 'sms')[] } | null;
    date: string;
    view: 'day' | 'week' | 'month';
    range: { start: string; end: string; label: string };
    technicians: Technician[];
    events: ScheduleEvent[];
    can_manage: boolean;
    actions: { store_url: string; job_matches_url: string };
}>();

watch(() => props.booking_email_prompt, (prompt) => {
    if (!prompt) return;

    const channels = prompt.channels.filter((channel) => window.confirm(
        `Booking saved. Send a booking ${channel === 'sms' ? 'text message' : 'email'} to the customer?`,
    ));
    const send = () => {
        const channel = channels.shift();
        if (channel) router.post(prompt.url, { channel }, { preserveScroll: true, onFinish: send });
    };
    send();
}, { immediate: true, flush: 'post' });
const modalOpen = ref(false);
const editing = ref<ScheduleEvent | null>(null);
const jobQuery = ref('');
const jobMatches = ref<JobMatch[]>([]);
const selectedJob = ref<JobMatch | null>(null);
const compact = ref(false);
onMounted(() => { compact.value = localStorage.getItem('h2o:scheduler-density') === 'compact'; });
watch(compact, value => localStorage.setItem('h2o:scheduler-density', value ? 'compact' : 'standard'));
let jobTimer: number | undefined;

const form = useForm({
    expected_start: '',
    job_card_id: null as number | null,
    technician_id: null as number | null,
    start: `${props.date}T09:00`,
    length: 60,
    details: '',
    status: 'active' as 'active' | 'complete',
});

const dates = computed(() => {
    const start = new Date(`${props.range.start}T12:00:00`);
    const end = new Date(`${props.range.end}T12:00:00`);
    const result: string[] = [];
    for (const cursor = new Date(start); cursor <= end; cursor.setDate(cursor.getDate() + 1)) result.push(cursor.toISOString().slice(0, 10));
    return result;
});
const eventsFor = (technicianId: number, date: string): ScheduleEvent[] => props.events.filter((event) => event.technician_id === technicianId && event.date === date);
const minutesFor = (technicianId: number, date?: string): number => props.events.filter((event) => event.technician_id === technicianId && (!date || event.date === date)).reduce((sum, event) => sum + event.length, 0);
const hours = (minutes: number): string => `${(minutes / 60).toFixed(minutes % 60 ? 1 : 0)}h`;
const dayLabel = (date: string): string => new Intl.DateTimeFormat('en-IE', { weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(`${date}T12:00:00`));

const navigate = (amount: number): void => {
    const target = new Date(`${props.date}T12:00:00`);
    if (props.view === 'month') target.setMonth(target.getMonth() + amount);
    else target.setDate(target.getDate() + amount * (props.view === 'week' ? 7 : 1));
    router.get('/app/service/scheduler', { date: target.toISOString().slice(0, 10), view: props.view }, { preserveState: false });
};
const changeView = (view: 'day' | 'week' | 'month'): void => router.get('/app/service/scheduler', { date: props.date, view }, { preserveState: false });
const today = (): void => router.get('/app/service/scheduler', { view: props.view }, { preserveState: false });

const openCreate = (technicianId?: number, date?: string): void => {
    editing.value = null;
    selectedJob.value = null;
    jobQuery.value = '';
    form.reset();
    form.clearErrors();
    form.technician_id = technicianId || props.technicians[0]?.id || null;
    form.start = `${date || props.date}T09:00`;
    modalOpen.value = true;
};
const openEdit = (event: ScheduleEvent): void => {
    editing.value = event;
    selectedJob.value = { id: event.job_card_id, number: event.job.number, status: event.job.status, registration: event.job.registration, contact: event.job.contact, vehicle: event.job.vehicle };
    jobQuery.value = `#${event.job.number} ${event.job.registration}`;
    form.clearErrors();
    Object.assign(form, { expected_start: event.start, job_card_id: event.job_card_id, technician_id: event.technician_id, start: event.start, length: event.length, details: event.details || '', status: event.status });
    modalOpen.value = true;
};
const closeModal = (): void => { modalOpen.value = false; jobMatches.value = []; };
const chooseJob = (job: JobMatch): void => { selectedJob.value = job; form.job_card_id = job.id; if (!editing.value && job.suggested_minutes) form.length = job.suggested_minutes; jobQuery.value = `#${job.number} ${job.registration} · ${job.contact}`; jobMatches.value = []; };

watch(jobQuery, (value) => {
    window.clearTimeout(jobTimer);
    if (selectedJob.value && value.includes(`#${selectedJob.value.number}`)) return;
    selectedJob.value = null;
    form.job_card_id = null;
    if (value.trim().length < 2) { jobMatches.value = []; return; }
    jobTimer = window.setTimeout(async () => {
        const response = await fetch(`${props.actions.job_matches_url}?search=${encodeURIComponent(value.trim())}`);
        jobMatches.value = (await response.json()).job_cards;
    }, 220);
});

const submit = (): void => {
    if (editing.value) form.put(editing.value.update_url, { preserveScroll: true, onSuccess: closeModal });
    else form.post(props.actions.store_url, { preserveScroll: true, onSuccess: closeModal });
};
const dragging = ref<number | null>(null);
const startDrag = (event: DragEvent, appointment: ScheduleEvent) => { if (!props.can_manage) return; dragging.value = appointment.id; event.dataTransfer?.setData('text/plain', String(appointment.id)); if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'; };
const dropAppointment = (event: DragEvent, technicianId: number, day?: string, time?: string) => {
    if (!props.can_manage) return;
    const id = Number(event.dataTransfer?.getData('text/plain') || dragging.value);
    const appointment = props.events.find(item => item.id === id);
    if (!appointment) return;
    openEdit(appointment);
    form.technician_id = technicianId;
    form.start = `${day || appointment.date}T${time || appointment.start_time}`;
    dragging.value = null;
};
const archive = (event: ScheduleEvent): void => router.delete(event.delete_url, { preserveScroll: true });
</script>

<template>
    <Head title="Scheduler" />
    <DealerLayout>
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div><div class="text-xs font-bold uppercase text-h2o-700">Service</div><h1 class="mt-1 text-2xl font-bold text-slate-950">Scheduler</h1><p class="mt-1 text-sm text-slate-500">Workshop appointments by technician.</p></div>
            <button v-if="can_manage" type="button" class="h2o-button-primary" @click="openCreate()"><Plus :size="18" /> Add appointment</button>
        </header>

        <p v-if="can_manage" class="mt-4 text-xs text-slate-500">Drag an appointment to another technician, day or hour. Review the new date and time in the dialog and save to confirm.</p><section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
                <div class="flex items-center gap-2"><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200" title="Previous" @click="navigate(-1)"><ChevronLeft :size="18" /></button><button type="button" class="h2o-button-secondary" @click="today">Today</button><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200" title="Next" @click="navigate(1)"><ChevronRight :size="18" /></button><strong class="ml-2 text-sm text-slate-900">{{ range.label }}</strong></div>
                <label class="flex items-center gap-2 text-sm"><input v-model="compact" type="checkbox"> Compact layout</label>
                <div class="flex rounded-md border border-slate-200 p-1"><button v-for="option in (['day','week','month'] as const)" :key="option" type="button" class="rounded px-3 py-1.5 text-xs font-bold uppercase" :class="view === option ? 'bg-h2o-800 text-white' : 'text-slate-600 hover:bg-slate-100'" @click="changeView(option)">{{ option }}</button></div>
            </div>

            <div v-if="!technicians.length" class="p-12 text-center text-slate-500"><CalendarClock class="mx-auto text-slate-300" :size="40" /><p class="mt-3 font-semibold">No active technicians configured.</p><p class="mt-1 text-sm">In Manage → Users, add a user with Technician as their company role and access level.</p></div>

            <div v-else-if="view === 'day'" class="overflow-x-auto p-4"><div class="grid min-w-max gap-3" :style="{ gridTemplateColumns: `repeat(${technicians.length}, minmax(${compact ? '13rem' : '17rem'}, 1fr))` }"><section v-for="technician in technicians" :key="technician.id" @dragover.prevent @drop.prevent="dropAppointment($event, technician.id, date)" class="rounded-md border border-slate-200 bg-slate-50" :class="compact ? 'w-56' : 'w-72'"><div class="flex items-center justify-between border-b border-slate-200 bg-white p-3"><div><div class="flex items-center gap-2 font-bold"><span class="size-2.5 rounded-full" :style="{ backgroundColor: technician.colour }"></span>{{ technician.name }}</div><div class="mt-1 text-xs text-slate-500">{{ hours(minutesFor(technician.id, date)) }} booked</div></div><button v-if="can_manage" type="button" class="grid size-8 place-items-center rounded text-h2o-800 hover:bg-h2o-50" title="Add appointment" @click="openCreate(technician.id, date)"><Plus :size="17" /></button></div><div v-if="can_manage" class="grid grid-cols-3 gap-1 p-3"><div v-for="hour in [8,9,10,11,12,13,14,15,16,17,18]" :key="hour" class="rounded border border-dashed p-2 text-center text-xs text-slate-500 hover:bg-h2o-100" @dragover.prevent @drop.stop.prevent="dropAppointment($event, technician.id, date, `${String(hour).padStart(2, '0')}:00`)">{{ String(hour).padStart(2, '0') }}:00</div></div><div class="space-y-2 p-3"><article v-for="event in eventsFor(technician.id, date)" :key="event.id" :draggable="can_manage" @dragstart="startDrag($event, event)" @dragend="dragging = null" class="rounded-md border-l-4 bg-white p-3 shadow-sm" :class="{ 'opacity-65': event.status === 'complete', 'p-2': compact }" :style="{ borderLeftColor: technician.colour }"><div class="flex items-start justify-between gap-2"><div><div class="text-xs font-bold text-h2o-800">{{ event.start_time }} - {{ event.end_time }}</div><Link v-if="event.job.url" :href="event.job.url" class="mt-1 block font-bold text-slate-950">#{{ event.job.number }} · {{ event.job.registration }}</Link></div><button v-if="can_manage" type="button" class="text-slate-400 hover:text-h2o-800" title="Edit appointment" @click="openEdit(event)"><Pencil :size="16" /></button></div><div class="mt-1 text-sm text-slate-600">{{ event.job.contact || 'No customer' }}</div><div v-if="!compact" class="mt-1 text-xs text-slate-500">{{ event.job.vehicle }}</div><div class="mt-2 flex flex-wrap items-center gap-2"><JobCardStatusBadge :status="event.job.status" compact /><span v-if="event.status === 'complete'" class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700"><Check :size="13" /> Appointment complete</span></div></article><div v-if="!eventsFor(technician.id, date).length" class="py-8 text-center text-sm text-slate-400">No appointments</div></div></section></div></div>

            <div v-else-if="view === 'week'" class="overflow-x-auto"><table class="min-w-[1100px] w-full text-left text-sm"><thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><th class="px-4 py-3">Technician</th><th v-for="day in dates" :key="day" class="px-3 py-3">{{ dayLabel(day) }}</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="technician in technicians" :key="technician.id"><td class="px-4 py-4 align-top font-bold">{{ technician.name }}<div class="mt-1 text-xs font-normal text-slate-500">{{ hours(minutesFor(technician.id)) }}</div></td><td v-for="day in dates" :key="day" @dragover.prevent @drop.prevent="dropAppointment($event, technician.id, day)" class="min-w-36 px-2 py-3 align-top"><button v-if="can_manage" type="button" class="mb-2 text-xs font-bold text-h2o-800" @click="openCreate(technician.id, day)">+ Add</button><button v-for="event in eventsFor(technician.id, day)" :key="event.id" :draggable="can_manage" @dragstart="startDrag($event, event)" @dragend="dragging = null" type="button" class="mb-2 block w-full rounded border border-slate-200 bg-white p-2 text-left shadow-sm" @click="openEdit(event)"><span class="block text-xs font-bold">{{ event.start_time }} · #{{ event.job.number }}</span><span class="block truncate text-xs text-slate-500">{{ event.job.registration }} {{ event.job.contact }}</span><JobCardStatusBadge v-if="!compact" class="mt-1.5" :status="event.job.status" compact /></button></td></tr></tbody></table></div>

            <div v-else class="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-4"><section v-for="technician in technicians" :key="technician.id" @dragover.prevent @drop.prevent="dropAppointment($event, technician.id)" class="bg-white p-5"><div class="flex items-center justify-between"><div class="font-bold">{{ technician.name }}</div><div class="text-sm font-bold text-h2o-800">{{ hours(minutesFor(technician.id)) }}</div></div><div class="mt-4 space-y-2"><button v-for="event in events.filter(item => item.technician_id === technician.id)" :key="event.id" :draggable="can_manage" @dragstart="startDrag($event, event)" @dragend="dragging = null" type="button" class="w-full rounded-md bg-slate-50 px-3 py-2 text-left text-xs hover:bg-h2o-50" @click="openEdit(event)"><span class="flex items-center justify-between gap-2"><span><strong>{{ dayLabel(event.date) }}</strong> · #{{ event.job.number }}</span><span>{{ event.start_time }}</span></span><JobCardStatusBadge v-if="!compact" class="mt-1.5" :status="event.job.status" compact /></button><div v-if="!events.some(item => item.technician_id === technician.id)" class="text-sm text-slate-400">No appointments this month.</div></div></section></div>
        </section>

        <div v-if="modalOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4" @mousedown.self="closeModal"><form class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-lg bg-white shadow-2xl" @submit.prevent="submit"><div class="flex items-center justify-between border-b px-5 py-4"><div><h2 class="font-bold text-slate-950">{{ editing ? 'Edit appointment' : 'Add appointment' }}</h2><p v-if="editing" class="text-xs text-slate-500">Appointment #{{ editing.id }}</p></div><button type="button" class="text-slate-500" title="Close" @click="closeModal"><X :size="20" /></button></div><div class="space-y-4 p-5"><div class="relative"><label class="h2o-label">Job card</label><div class="relative mt-1"><Search class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="16" /><input v-model="jobQuery" autocomplete="off" class="h2o-field w-full pl-9" placeholder="Job number, registration or customer"></div><div v-if="jobMatches.length" class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="job in jobMatches" :key="job.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseJob(job)"><span class="block text-sm font-bold">#{{ job.number }} · {{ job.registration }}</span><span class="block text-xs text-slate-500">{{ job.contact }} · {{ job.vehicle }}</span><JobCardStatusBadge class="mt-1.5" :status="job.status" compact /></button></div><div v-if="selectedJob" class="mt-2 flex items-center gap-2 text-xs text-slate-500"><span>Job card status</span><JobCardStatusBadge :status="selectedJob.status" compact /></div><span v-if="form.errors.job_card_id" class="h2o-error">{{ form.errors.job_card_id }}</span></div><div><label class="h2o-label">Technician</label><select v-model="form.technician_id" class="h2o-field mt-1 w-full"><option :value="null">Select technician</option><option v-for="technician in technicians" :key="technician.id" :value="technician.id">{{ technician.name }}</option></select><span v-if="form.errors.technician_id" class="h2o-error">{{ form.errors.technician_id }}</span></div><div class="grid gap-4 sm:grid-cols-2"><div><label class="h2o-label">Start</label><input v-model="form.start" type="datetime-local" class="h2o-field mt-1 w-full"><span v-if="form.errors.start" class="h2o-error">{{ form.errors.start }}</span></div><div><label class="h2o-label">Duration (minutes)</label><input v-model="form.length" type="number" min="5" max="1440" step="1" class="h2o-field mt-1 w-full"></div></div><div><label class="h2o-label">Details</label><input v-model="form.details" maxlength="200" class="h2o-field mt-1 w-full" placeholder="Bay or appointment note"></div><div v-if="editing"><label class="h2o-label">Appointment status</label><select v-model="form.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="complete">Complete</option></select></div><div v-if="editing?.job.instructions || editing?.job.description || editing?.job.faults.length" class="rounded-md bg-slate-50 p-4 text-sm"><div v-if="editing.job.instructions"><strong>Instructions:</strong> {{ editing.job.instructions }}</div><div v-if="editing.job.description" class="mt-2"><strong>Work:</strong> {{ editing.job.description }}</div><div v-if="editing.job.faults.length" class="mt-2"><strong>Faults:</strong> {{ editing.job.faults.join(', ') }}</div></div></div><div class="flex items-center justify-between border-t px-5 py-4"><button v-if="editing" type="button" class="inline-flex items-center gap-2 text-sm font-bold text-red-700" @click="archive(editing); closeModal()"><Trash2 :size="16" /> Archive</button><span v-else></span><div class="flex gap-2"><button type="button" class="h2o-button-secondary" @click="closeModal">Cancel</button><button type="submit" class="h2o-button-primary" :disabled="form.processing"><Clock3 :size="17" /> {{ form.processing ? 'Saving...' : 'Save appointment' }}</button></div></div></form></div>
    </DealerLayout>
</template>
