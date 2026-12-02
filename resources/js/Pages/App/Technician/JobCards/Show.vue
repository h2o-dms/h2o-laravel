<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Car, CircleCheck, CirclePlus, Clock3, Pause, Play, Save, Trash2, Wrench } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import JobCardDocumentsPanel, { type JobCardDocument } from '../../../../Components/JobCardDocumentsPanel.vue';
import JobCardStatusBadge from '../../../../Components/JobCardStatusBadge.vue';
import DealerLayout from '../../../../Layouts/DealerLayout.vue';

interface TechnicianJobCard { id: number; number: number; status: string; registration: string; vehicle_make: string; vehicle_model: string; vehicle_trim: string; vehicle_vin: string; instructions: string | null; instructions_text: string | null; faults: string[]; documents: JobCardDocument[]; vehicle_detail: Record<string, string | null>; work_carried_out: string[]; work_outstanding: string[] }
interface TimerState { total_seconds: number; running: boolean; running_since: string | null; status: string }
const props = defineProps<{ job_card: TechnicianJobCard; actions: { health_check_url: string | null; update_url: string; timer_url: string; document_upload_url: string }; timer: TimerState }>();
const fields = [
    ['mileage', 'Mileage'], ['odometer_type', 'Odometer unit'], ['tyre_size', 'Tyre size'], ['nut_location', 'Wheel nut location'],
    ['lf', 'Front left tyre'], ['rf', 'Front right tyre'], ['lr', 'Rear left tyre'], ['rr', 'Rear right tyre'], ['spare', 'Spare tyre'],
    ['fb', 'Front brakes'], ['rb', 'Rear brakes'], ['oil_type', 'Oil type'], ['oil_amount', 'Oil amount'], ['gear_oil', 'Gear oil'], ['coolant_amount', 'Coolant'], ['ad_blue_amount', 'AdBlue'],
] as const;
const form = useForm({
    vehicle_detail: { ...props.job_card.vehicle_detail },
    work_carried_out: props.job_card.work_carried_out.length ? [...props.job_card.work_carried_out] : [''],
    work_outstanding: props.job_card.work_outstanding.length ? [...props.job_card.work_outstanding] : [''],
});
const submit = (): void => form.transform((data) => ({ ...data, work_carried_out: data.work_carried_out.map((note) => note.trim()).filter(Boolean), work_outstanding: data.work_outstanding.map((note) => note.trim()).filter(Boolean) })).put(props.actions.update_url);
const now = ref(Date.now());
const timerBusy = ref(false);
const interval = window.setInterval(() => { now.value = Date.now(); }, 1000);
onBeforeUnmount(() => window.clearInterval(interval));
watch(() => props.timer, () => { now.value = Date.now(); }, { deep: true });
const elapsedSeconds = computed(() => {
    const runningSeconds = props.timer.running && props.timer.running_since
        ? Math.max(0, Math.floor((now.value - new Date(props.timer.running_since).getTime()) / 1000))
        : 0;
    return props.timer.total_seconds + runningSeconds;
});
const elapsed = computed(() => {
    const hours = Math.floor(elapsedSeconds.value / 3600).toString().padStart(2, '0');
    const minutes = Math.floor((elapsedSeconds.value % 3600) / 60).toString().padStart(2, '0');
    const seconds = (elapsedSeconds.value % 60).toString().padStart(2, '0');
    return `${hours}:${minutes}:${seconds}`;
});
const timerAction = (action: 'start' | 'pause' | 'complete'): void => {
    if (action === 'complete' && !window.confirm('Mark your work on this job card as complete?')) return;
    timerBusy.value = true;
    router.patch(props.actions.timer_url, { action }, {
        preserveScroll: action !== 'complete',
        onFinish: () => { timerBusy.value = false; },
    });
};
</script>

<template>
    <Head :title="`Workshop Job #${job_card.number}`" />
    <DealerLayout>
        <Link href="/app/technician/job-cards" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back to my job cards</Link>
        <header class="mt-4 flex flex-wrap items-start justify-between gap-4"><div><div class="text-xs font-bold uppercase text-h2o-700">Workshop</div><h1 class="mt-1 text-2xl font-bold">Job #{{ job_card.number }}</h1><div class="mt-2 flex items-center gap-2 text-lg font-bold"><Car :size="19" class="text-h2o-800" /> {{ job_card.registration }}</div><p class="text-sm text-slate-600">{{ [job_card.vehicle_make, job_card.vehicle_model, job_card.vehicle_trim].filter(Boolean).join(' ') }}</p><p v-if="job_card.vehicle_vin" class="mt-1 text-xs text-slate-500">VIN {{ job_card.vehicle_vin }}</p></div><JobCardStatusBadge :status="job_card.status" /></header>
        <section class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center gap-3"><div class="grid size-11 place-items-center rounded-md bg-h2o-50 text-h2o-800"><Clock3 :size="23" /></div><div><div class="text-xs font-bold uppercase text-slate-500">Time on this job</div><div class="font-mono text-2xl font-bold tabular-nums text-slate-950">{{ elapsed }}</div><div class="text-xs font-semibold capitalize text-slate-500">{{ timer.running ? 'In progress' : timer.status.replace('_', ' ') }}</div></div></div>
            <div class="flex flex-wrap gap-2"><button v-if="!timer.running" type="button" class="h2o-button-primary" :disabled="timerBusy" @click="timerAction('start')"><Play :size="17" /> {{ timer.status === 'paused' ? 'Resume' : 'Start' }}</button><button v-else type="button" class="h2o-button-secondary" :disabled="timerBusy" @click="timerAction('pause')"><Pause :size="17" /> Pause</button><button type="button" class="h2o-button-secondary text-emerald-800" :disabled="timerBusy" @click="timerAction('complete')"><CircleCheck :size="17" /> Complete my work</button></div>
        </section>
        <section class="mt-6 grid gap-5 lg:grid-cols-2"><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold">Customer instructions</h2><p class="mt-3 whitespace-pre-wrap text-sm">{{ job_card.instructions_text || 'No instructions recorded.' }}</p></div><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold">Reported faults</h2><ul v-if="job_card.faults.length" class="mt-3 list-disc space-y-2 pl-5 text-sm"><li v-for="(fault,index) in job_card.faults" :key="index">{{ fault }}</li></ul><p v-else class="mt-3 text-sm text-slate-500">No faults recorded.</p></div></section>
        <form class="mt-5 space-y-5" @submit.prevent="submit"><section class="rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-2 border-b px-5 py-4"><Wrench :size="19" class="text-h2o-800" /><div><h2 class="font-bold">Vehicle inspection and service details</h2><p class="text-xs text-slate-500">Only workshop fields are editable here.</p></div></div><div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4"><label v-for="([key,label]) in fields" :key="key" class="block"><span class="h2o-label">{{ label }}</span><select v-if="key === 'odometer_type'" v-model="form.vehicle_detail[key]" class="h2o-field mt-1 w-full"><option value="km">KM</option><option value="miles">Miles</option></select><input v-else v-model="form.vehicle_detail[key]" maxlength="100" class="h2o-field mt-1 w-full"></label></div></section>
            <section class="grid gap-5 lg:grid-cols-2"><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center justify-between"><h2 class="font-bold">Work carried out</h2><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200" title="Add note" @click="form.work_carried_out.push('')"><CirclePlus :size="17" /></button></div><div class="mt-4 space-y-3"><div v-for="(_,index) in form.work_carried_out" :key="index" class="flex gap-2"><textarea v-model="form.work_carried_out[index]" rows="3" maxlength="1000" class="h2o-field min-w-0 flex-1"></textarea><button type="button" class="grid size-10 place-items-center text-red-600" title="Remove note" @click="form.work_carried_out.splice(index,1)"><Trash2 :size="17" /></button></div></div></div><div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center justify-between"><h2 class="font-bold">Work outstanding</h2><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200" title="Add note" @click="form.work_outstanding.push('')"><CirclePlus :size="17" /></button></div><div class="mt-4 space-y-3"><div v-for="(_,index) in form.work_outstanding" :key="index" class="flex gap-2"><textarea v-model="form.work_outstanding[index]" rows="3" maxlength="2000" class="h2o-field min-w-0 flex-1"></textarea><button type="button" class="grid size-10 place-items-center text-red-600" title="Remove note" @click="form.work_outstanding.splice(index,1)"><Trash2 :size="17" /></button></div></div></div></section>
            <button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : 'Save workshop update' }}</button>
        </form>
        <Link v-if="actions.health_check_url" :href="actions.health_check_url" class="h2o-button-secondary mt-5">Health check</Link>
        <div class="mt-5"><JobCardDocumentsPanel :documents="job_card.documents" :upload-url="actions.document_upload_url" /></div>
    </DealerLayout>
</template>
