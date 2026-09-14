<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarClock, Car, ClipboardList, ChevronRight } from '@lucide/vue';
import JobCardStatusBadge from '../../../../Components/JobCardStatusBadge.vue';
import DealerLayout from '../../../../Layouts/DealerLayout.vue';

interface JobCardRow { id: number; number: number; status: string; date: string | null; registration: string; vehicle: string; instructions: string | null; next_appointment: string | null; url: string }
defineProps<{ job_cards: JobCardRow[] }>();
const formatDate = (value: string | null): string => value ? new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : 'Not scheduled';
</script>

<template>
    <Head title="My Job Cards" />
    <DealerLayout>
        <div class="text-xs font-bold uppercase text-h2o-700">Workshop</div><h1 class="mt-1 text-2xl font-bold text-slate-950">My Job Cards</h1><p class="mt-1 text-sm text-slate-500">Active workshop jobs assigned and sent to you.</p>
        <section v-if="job_cards.length" class="mt-6 grid gap-4 lg:grid-cols-2">
            <Link v-for="jobCard in job_cards" :key="jobCard.id" :href="jobCard.url" class="group rounded-lg border border-slate-200 bg-white p-5 shadow-sm transition hover:border-h2o-300 hover:shadow-md"><div class="flex items-start justify-between gap-4"><div><div class="flex flex-wrap items-center gap-2"><span class="font-bold text-slate-950">Job #{{ jobCard.number }}</span><JobCardStatusBadge :status="jobCard.status" /></div><div class="mt-3 flex items-center gap-2 text-lg font-bold"><Car :size="18" class="text-h2o-800" /> {{ jobCard.registration }}</div><div class="mt-1 text-sm text-slate-600">{{ jobCard.vehicle || 'Vehicle details not recorded' }}</div></div><ChevronRight class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-h2o-800" :size="20" /></div><div class="mt-4 flex items-center gap-2 border-t pt-3 text-xs text-slate-500"><CalendarClock :size="15" /> {{ formatDate(jobCard.next_appointment || jobCard.date) }}</div><p v-if="jobCard.instructions" class="mt-3 line-clamp-2 text-sm text-slate-600">{{ jobCard.instructions }}</p></Link>
        </section>
        <section v-else class="mt-6 grid min-h-64 place-items-center rounded-lg border border-dashed border-slate-300 bg-white text-center"><div><ClipboardList class="mx-auto text-slate-400" :size="34" /><h2 class="mt-3 font-bold">No assigned job cards</h2><p class="mt-1 text-sm text-slate-500">Jobs appear here after Service sends them to you.</p></div></section>
    </DealerLayout>
</template>
