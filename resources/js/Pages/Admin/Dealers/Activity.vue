<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Activity, ArrowLeft, Users } from '@lucide/vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
import DateRangePicker from '../../../Components/DateRangePicker.vue';
import type { AppPageProps } from '../../../types/page';

interface Metric { key: string; label: string; description: string }
interface UserRow { id: number; name: string; email: string | null; status: string | null; counts: Record<string, number> }
interface RequestError { id: number; date: string; user: string; code: number; type: string; screen: string }
const props = defineProps<{
    dealer: { id: number; name: string };
    filters: { from: string; to: string; user_id: number | null };
    activity: { metrics: Metric[]; users: { id: number; name: string; status: string }[]; rows: UserRow[]; totals: Record<string, number>; recent_errors: RequestError[] };
    can_manage: boolean;
}>();
const page = usePage<AppPageProps>();
const filters = reactive({ ...props.filters });
const sort = ref('name');
const count = (value: number): string => new Intl.NumberFormat('en-IE').format(value);
const rows = computed(() => [...props.activity.rows].sort((a, b) => sort.value === 'name'
    ? (a.id === 0 ? 1 : b.id === 0 ? -1 : a.name.localeCompare(b.name))
    : b.counts[sort.value] - a.counts[sort.value] || a.name.localeCompare(b.name)));
const cards = computed(() => [
    { label: 'Vehicles added', value: props.activity.totals.vehicles },
    { label: 'Vehicles invoiced', value: props.activity.totals.vehicle_invoices },
    { label: 'Job cards created', value: props.activity.totals.job_cards },
    { label: 'Parts sales / purchases', value: props.activity.totals.part_sales + props.activity.totals.part_purchases },
    { label: 'Vehicle costs added', value: props.activity.totals.applied_costs },
    { label: 'System errors experienced', value: props.activity.totals.system_errors },
]);
const apply = (): void => router.get(`/admin/dealers/${props.dealer.id}/activity`, filters, { preserveState: true, preserveScroll: true, replace: true });
</script>

<template>
    <Head :title="`User activity · ${dealer.name}`" />
    <BackofficeLayout>
        <Link href="/admin/dealers" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800"><ArrowLeft :size="16" /> Dealers</Link>
        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-xs font-bold uppercase text-h2o-700">{{ dealer.name }}</p><h1 class="mt-1 text-2xl font-bold text-slate-950">User activity</h1><p class="mt-2 text-sm text-slate-600">Records created and invoices issued by each user, with failed requests for support follow-up.</p></div>
            <Link v-if="can_manage" :href="`/admin/dealers/${dealer.id}/edit`" class="h2o-button-secondary">Dealer settings</Link>
        </div>
        <form class="mt-6 grid gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 xl:grid-cols-[minmax(250px,1fr)_minmax(200px,1fr)_auto]" @submit.prevent="apply">
            <div><label class="h2o-label">Period</label><div class="mt-1"><DateRangePicker v-model:from="filters.from" v-model:to="filters.to" title="Activity period" /></div><p v-if="page.props.errors.from || page.props.errors.to" class="h2o-error mt-1">{{ page.props.errors.from || page.props.errors.to }}</p></div>
            <div><label for="activity-user" class="h2o-label">User</label><select id="activity-user" v-model="filters.user_id" class="h2o-field mt-1 w-full"><option :value="null">All users</option><option v-for="user in activity.users" :key="user.id" :value="user.id">{{ user.name }}{{ user.status !== 'active' ? ` (${user.status})` : '' }}</option><option :value="0">Unattributed / system</option></select></div>
            <button class="h2o-button-primary self-end">Apply filters</button>
        </form>
        <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6"><section v-for="card in cards" :key="card.label" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-600">{{ card.label }}</p><p class="mt-2 text-2xl font-bold text-slate-950">{{ count(card.value) }}</p></section></div>
        <section class="mt-6 rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4"><h2 class="flex items-center gap-2 font-bold text-slate-900"><Users :size="18" /> Activity by user</h2><div class="flex items-center gap-2"><label for="activity-sort" class="text-sm text-slate-600">Sort by</label><select id="activity-sort" v-model="sort" class="h2o-field max-w-60"><option value="name">User name</option><option v-for="metric in activity.metrics" :key="metric.key" :value="metric.key">{{ metric.label }}</option></select></div></div>
            <div class="overflow-x-auto"><table class="w-full text-left text-sm"><caption class="sr-only">Counts by user for the selected period. Each record or document counts once.</caption><thead class="bg-slate-50 text-xs text-slate-600"><tr><th scope="col" class="sticky left-0 z-10 min-w-56 bg-slate-50 px-5 py-4">User</th><th v-for="metric in activity.metrics" :key="metric.key" scope="col" class="min-w-28 px-4 py-4 text-right" :title="metric.description">{{ metric.label }}</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="row in rows" :key="row.id"><th scope="row" class="sticky left-0 bg-white px-5 py-4"><div class="font-semibold text-slate-900">{{ row.name }}</div><div class="mt-1 text-xs font-normal text-slate-500">{{ row.email }}<span v-if="row.status && row.status !== 'active'"> · {{ row.status }}</span></div></th><td v-for="metric in activity.metrics" :key="metric.key" class="px-4 py-4 text-right tabular-nums" :class="row.counts[metric.key] ? 'font-semibold text-slate-900' : 'text-slate-400'">{{ count(row.counts[metric.key]) }}</td></tr></tbody><tfoot class="border-t border-slate-200 bg-slate-50 font-bold"><tr><th scope="row" class="sticky left-0 bg-slate-50 px-5 py-4">Total</th><td v-for="metric in activity.metrics" :key="metric.key" class="px-4 py-4 text-right tabular-nums">{{ count(activity.totals[metric.key]) }}</td></tr></tfoot></table></div>
        </section>
        <p class="mt-3 text-sm text-slate-600">A record counts once when created, even if it is saved again. Historical names are matched only when they identify a single dealer user. Missing, ambiguous and automated authors appear under “Unattributed / system”. Parts and catalogue costs without historical creation data are tracked from this feature onward.</p>
        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4"><h2 class="flex items-center gap-2 font-bold text-slate-900"><Activity :size="18" /> Latest failed requests</h2><p class="mt-1 text-sm text-slate-500">Up to 20 requests in the selected period. Validation errors count failed submissions; system errors are failures experienced by a user. New requests are recorded from this feature onward, alongside available legacy logs.</p></div>
            <div class="overflow-x-auto"><table v-if="activity.recent_errors.length" class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs text-slate-600"><tr><th scope="col" class="px-5 py-3">Date</th><th scope="col" class="px-5 py-3">User</th><th scope="col" class="px-5 py-3">Type</th><th scope="col" class="px-5 py-3">Screen</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="error in activity.recent_errors" :key="error.id"><td class="whitespace-nowrap px-5 py-3">{{ error.date }}</td><td class="px-5 py-3">{{ error.user }}</td><td class="whitespace-nowrap px-5 py-3">{{ error.type }} · {{ error.code }}</td><td class="break-all px-5 py-3 text-slate-600">{{ error.screen }}</td></tr></tbody></table><p v-else class="p-6 text-sm text-slate-500">No failed requests recorded for these filters.</p></div>
        </section>
        <details class="mt-6 rounded-lg border border-slate-200 bg-white p-5"><summary class="cursor-pointer font-semibold text-slate-900">How the counts are calculated</summary><dl class="mt-4 grid gap-4 md:grid-cols-2"><div v-for="metric in activity.metrics" :key="metric.key"><dt class="text-sm font-semibold text-slate-800">{{ metric.label }}</dt><dd class="mt-1 text-sm text-slate-600">{{ metric.description }}</dd></div></dl></details>
    </BackofficeLayout>
</template>
