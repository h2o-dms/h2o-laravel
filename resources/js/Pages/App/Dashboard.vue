<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarClock, CarFront, CircleCheck, PackageX, ReceiptText, UserRoundSearch, Wrench } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DashboardSection, { type DashboardColumn, type DashboardRow } from '../../Components/Analytics/DashboardSection.vue';
import DateRangePicker from '../../Components/DateRangePicker.vue';
import MetricCard from '../../Components/Analytics/MetricCard.vue';
import DealerLayout from '../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../types/page';

interface DashboardProps extends AppPageProps {
    range: { from: string; to: string; label: string };
    summary: Record<string, number>;
    date_presets: Array<{ label: string; from: string; to: string }>;
    dashboard: {
        current_stock: Record<string, number> & { categories: DashboardRow[] };
        sold_stock: Record<string, number> & { categories: DashboardRow[] };
        job_cards: Record<string, number>;
        parts: Record<string, number>;
        closed_pipeline: { rows: DashboardRow[]; totals: DashboardRow };
        technicians: { rows: DashboardRow[]; totals: DashboardRow };
        salespeople: { rows: DashboardRow[]; totals: DashboardRow };
    };
    recent_sales: Array<{ id: number; date: string; registration: string; vehicle: string; salesperson: string; amount: number; url: string }>;
    upcoming_appointments: Array<{ id: number; start: string; job_number: number; registration: string; customer: string; technician: string; url: string | null }>;
}

const page = usePage<DashboardProps>();
const dealer = computed(() => page.props.dealer);
const currency = computed(() => dealer.value?.currency || 'EUR');
const dashboard = computed(() => page.props.dashboard);
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value }).format(value);
const number = (value: number): string => new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(value);
const percent = (value: number): string => `${number(value)}%`;
const dateTime = (value: string): string => new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
const from = ref(page.props.range.from);
const to = ref(page.props.range.to);
watch(() => page.props.range, (range) => { from.value = range.from; to.value = range.to; });
const applyRange = (): void => { router.get('/app', { from: from.value, to: to.value }, { preserveState: true, preserveScroll: true }); };
const applyPreset = (event: Event): void => {
    const preset = page.props.date_presets[Number((event.target as HTMLSelectElement).value)];
    if (!preset) return;
    from.value = preset.from;
    to.value = preset.to;
    applyRange();
};
type MetricDefinition = [string, string, ('money' | 'percent' | 'number')?];
const calculations: Record<string, string> = {
    value_net: 'Purchase value excluding VAT plus qualifying vehicle costs and closed job parts.',
    average_days: 'Average days in stock for the vehicles included in this period.',
    recovery_rate: 'Labour sales excluding VAT divided by hours sold.',
    hours_per_job: 'Hours sold divided by closed job cards.',
    efficiency: 'Hours sold divided by technician hours available.',
    productivity: 'Hours sold divided by hours clocked.',
    utilisation: 'Hours clocked divided by technician hours available.',
    capacity_utilisation: 'Hours sold divided by available hours after holidays.',
};
const metrics = (values: Record<string, number>, definitions: MetricDefinition[]) => definitions.map(([key, label, format]) => ({ label, calculation: calculations[key], value: format === 'money' ? money(values[key]) : format === 'percent' ? percent(values[key]) : number(values[key]) }));
const stockMetrics: MetricDefinition[] = [
    ['average_days', 'Average days in stock'], ['units', 'Vehicles in stock'], ['awaiting_invoice', 'Awaiting invoice'],
    ['value_net', 'Stock value (net)', 'money'], ['advertised', 'Advertised'],
];
const soldMetrics: MetricDefinition[] = [
    ['units', 'Vehicles sold'], ['actual_net_profit', 'Actual net profit', 'money'], ['average_days', 'Average days in stock'],
    ['finance_penetration', 'Finance penetration', 'percent'], ['finance_subsidy', 'Finance subsidy', 'money'], ['retail_average_profit', 'Retail net profit average', 'money'],
];
const jobMetrics: MetricDefinition[] = [
    ['reconditioning_internal', 'Reconditioning sales internal', 'money'], ['reconditioning_retail', 'Reconditioning sales retail', 'money'],
    ['labour_sales', 'Labour sales', 'money'], ['hours_sold', 'Hours sold'], ['recovery_rate', 'Recovery rate', 'money'],
    ['closed_job_cards', 'Closed job cards'], ['hours_per_job', 'Hours sold per job card'], ['active_job_cards', 'Active job cards'],
    ['efficiency', 'Efficiency', 'percent'], ['productivity', 'Productivity', 'percent'], ['utilisation', 'Utilisation', 'percent'], ['capacity_utilisation', 'Capacity utilisation', 'percent'],
];
const partMetrics: MetricDefinition[] = [
    ['total_sales', 'Part sales total', 'money'], ['job_card_sales', 'Parts sold on job cards', 'money'],
    ['retail_job_card_sales', 'Parts sold on retail job cards', 'money'], ['internal_job_card_sales', 'Parts sold on internal job cards', 'money'],
    ['per_job_card', 'Parts sold per job card', 'money'],
    ['job_card_margin', 'Parts margin (job card)', 'percent'], ['counter_margin', 'Parts margin (counter)', 'percent'],
    ['stock_value', 'Total parts stock value', 'money'], ['depreciated_value', 'Depreciated parts value', 'money'], ['accumulated_depreciation', 'Accumulated depreciation value', 'money'],
];
const stockColumns: DashboardColumn[] = [{ key: 'name', label: 'Vehicle category' }, { key: 'units', label: 'Vehicles', format: 'number' }, { key: 'average_days', label: 'Avg days in stock', format: 'number' }];
const soldColumns: DashboardColumn[] = [{ key: 'name', label: 'Vehicle category' }, { key: 'average_profit', label: 'Average actual net profit', format: 'money' }, { key: 'units', label: 'Vehicles sold', format: 'number' }, { key: 'average_days', label: 'Avg days in stock', format: 'number' }];
const pipelineColumns: DashboardColumn[] = [
    { key: 'name', label: 'Closed pipeline' }, { key: 'jobs', label: 'JC', format: 'number' }, { key: 'hours', label: 'Hours', format: 'number' },
    { key: 'hours_percent', label: '%', format: 'percent' }, { key: 'labour', label: 'Labour', format: 'money' },
    { key: 'parts', label: 'Parts', format: 'money' }, { key: 'reconditioning', label: 'Recon', format: 'money' },
    { key: 'efficiency', label: 'Efficiency', format: 'percent' }, { key: 'utilisation', label: 'Utilisation', format: 'percent' },
    { key: 'productivity', label: 'Productivity', format: 'percent' }, { key: 'capacity_utilisation', label: 'Capacity', format: 'percent' },
];
const technicianColumns: DashboardColumn[] = [
    { key: 'name', label: 'Technician' }, { key: 'workshop_hours', label: 'Workshop hours', format: 'number' },
    { key: 'holiday_hours', label: 'Holiday hours', format: 'number' }, { key: 'unavailable_hours', label: 'Unavailable hours', format: 'number' },
    { key: 'hours_available', label: 'Tech hours available', format: 'number' }, { key: 'job_cards', label: 'Closed job cards', format: 'number' },
    { key: 'hours_clocked', label: 'Hours clocked', format: 'number' }, { key: 'hours_sold', label: 'Hours sold', format: 'number' },
    { key: 'parts_per_hour', label: 'Parts sold/hour', format: 'money' }, { key: 'efficiency', label: 'Efficiency', format: 'percent' },
    { key: 'utilisation', label: 'Utilisation', format: 'percent' }, { key: 'productivity', label: 'Productivity', format: 'percent' },
    { key: 'lost_opportunity', label: 'Lost opportunity', format: 'money' }, { key: 'capacity_utilisation', label: 'Capacity utilisation', format: 'percent' },
];
const salespersonColumns: DashboardColumn[] = [
    { key: 'name', label: 'Salesperson' }, { key: 'units', label: 'Units', format: 'number' }, { key: 'profit', label: 'Total profit', format: 'money' },
    { key: 'average_profit', label: 'Average profit', format: 'money' }, { key: 'average_days', label: 'Average days in stock', format: 'number' },
    { key: 'finance_penetration', label: 'Finance penetration', format: 'percent' },
];
</script>

<template>
    <Head title="Dashboard" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase text-h2o-700">Operational overview</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-950">Dashboard</h1>
                <p class="mt-1 text-sm text-slate-500">{{ dealer?.name }} · {{ page.props.range.label }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <Link v-if="page.props.auth.can.view_performance_dashboard" href="/app/dashboard-2" class="h2o-button-secondary">Dashboard 2.0</Link>
                <div class="w-64"><DateRangePicker v-model:from="from" v-model:to="to" title="Dashboard date range" @change="applyRange" /></div>
                <select class="h2o-field w-auto" aria-label="Choose dashboard period" value="" @change="applyPreset">
                    <option value="" disabled>Choose period</option>
                    <option v-for="(preset, index) in page.props.date_presets" :key="preset.label" :value="index">{{ preset.label }}</option>
                </select>
            </div>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Operational metrics">
            <MetricCard label="Current stock" :value="page.props.summary.current_stock" :icon="CarFront" />
            <MetricCard label="Awaiting invoice" :value="page.props.summary.awaiting_invoice" :icon="ReceiptText" tone="warning" />
            <MetricCard label="Active job cards" :value="page.props.summary.active_job_cards" :icon="Wrench" />
            <MetricCard label="Open leads" :value="page.props.summary.open_leads" :icon="UserRoundSearch" />
            <MetricCard label="Units sold" :value="page.props.summary.units_sold" :detail="page.props.range.label" :icon="CircleCheck" />
            <MetricCard label="Vehicle revenue" :value="money(page.props.summary.sales_revenue)" :icon="ReceiptText" />
            <MetricCard label="Service revenue" :value="money(page.props.summary.service_revenue)" :icon="Wrench" />
            <MetricCard label="Parts out of stock" :value="page.props.summary.parts_out_of_stock" :icon="PackageX" :tone="page.props.summary.parts_out_of_stock ? 'negative' : 'positive'" />
        </section>

        <div class="mt-6 grid gap-5 xl:grid-cols-2">
            <DashboardSection title="Closing Stock" :detail="'Stock at ' + page.props.range.to" :currency="currency" :metrics="metrics(dashboard.current_stock, stockMetrics)" :columns="stockColumns" :rows="dashboard.current_stock.categories" />
            <DashboardSection title="Sold Stock" :detail="page.props.range.label" :currency="currency" :metrics="metrics(dashboard.sold_stock, soldMetrics)" :columns="soldColumns" :rows="dashboard.sold_stock.categories" />
            <DashboardSection title="Job Cards" :detail="page.props.range.label" :currency="currency" :metrics="metrics(dashboard.job_cards, jobMetrics)" />
            <DashboardSection title="Parts" :detail="`${page.props.range.label} · Stock values show the current position`" :currency="currency" :metrics="metrics(dashboard.parts, partMetrics)">
                <dl class="mt-4 flex justify-between gap-3 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm">
                    <dt>Parts sold over counter</dt><dd class="font-semibold tabular-nums">{{ money(dashboard.parts.counter_sales ?? 0) }}</dd>
                </dl>
            </DashboardSection>
        </div>
        <div class="mt-5 space-y-5">
            <DashboardSection title="Closed pipelines" :detail="page.props.range.label" :currency="currency" :columns="pipelineColumns" :rows="dashboard.closed_pipeline.rows" :totals="dashboard.closed_pipeline.totals" />
            <DashboardSection title="Technicians" :detail="page.props.range.label" :currency="currency" :columns="technicianColumns" :rows="dashboard.technicians.rows" :totals="dashboard.technicians.totals" />
            <DashboardSection title="Salespeople" :detail="page.props.range.label" :currency="currency" :columns="salespersonColumns" :rows="dashboard.salespeople.rows" :totals="dashboard.salespeople.totals" />
        </div>

        <div class="mt-6 grid gap-5 xl:grid-cols-2">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <h2 class="font-bold text-slate-900">Recent vehicle sales</h2>
                    <Link v-if="page.props.auth.can.view_vehicle_sales" href="/app/sold-stock" class="text-sm font-semibold text-h2o-800 hover:underline">View all</Link>
                </div>
                <div class="overflow-x-auto"><table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Vehicle</th><th class="px-3 py-3">Salesperson</th><th class="px-5 py-3 text-right">Gross</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="sale in page.props.recent_sales" :key="sale.id">
                            <td class="px-5 py-3">
                                <Link v-if="page.props.auth.can.view_vehicle_sales" :href="sale.url" class="font-bold text-h2o-800 hover:underline">{{ sale.registration }}</Link>
                                <span v-else class="font-bold text-slate-900">{{ sale.registration }}</span>
                                <div class="text-xs text-slate-500">{{ sale.vehicle }} · {{ sale.date }}</div>
                            </td>
                            <td class="px-3 py-3 text-slate-700">{{ sale.salesperson }}</td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ money(sale.amount) }}</td>
                        </tr>
                        <tr v-if="!page.props.recent_sales.length"><td colspan="3" class="px-5 py-8 text-center text-slate-500">No vehicle sales yet.</td></tr>
                    </tbody>
                </table></div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <h2 class="flex items-center gap-2 font-bold text-slate-900"><CalendarClock :size="18" /> Upcoming workshop</h2>
                    <Link v-if="page.props.auth.can.view_scheduler" href="/app/service/scheduler" class="text-sm font-semibold text-h2o-800 hover:underline">Open scheduler</Link>
                </div>
                <div class="divide-y divide-slate-100">
                    <template v-for="event in page.props.upcoming_appointments" :key="event.id">
                        <Link v-if="page.props.auth.can.view_job_cards && event.url" :href="event.url" class="flex items-center justify-between gap-4 px-5 py-3 hover:bg-slate-50">
                            <div><p class="font-bold text-slate-900">JC #{{ event.job_number }} · {{ event.registration }}</p><p class="text-xs text-slate-500">{{ event.customer }} · {{ event.technician }}</p></div>
                            <time class="shrink-0 text-right text-xs font-semibold text-slate-600">{{ dateTime(event.start) }}</time>
                        </Link>
                        <div v-else class="flex items-center justify-between gap-4 px-5 py-3">
                            <div><p class="font-bold text-slate-900">JC #{{ event.job_number }} · {{ event.registration }}</p><p class="text-xs text-slate-500">{{ event.customer }} · {{ event.technician }}</p></div>
                            <time class="shrink-0 text-right text-xs font-semibold text-slate-600">{{ dateTime(event.start) }}</time>
                        </div>
                    </template>
                    <p v-if="!page.props.upcoming_appointments.length" class="px-5 py-8 text-center text-sm text-slate-500">No upcoming appointments.</p>
                </div>
            </section>
        </div>
    </DealerLayout>
</template>
