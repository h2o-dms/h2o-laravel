<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CalendarClock, CarFront, CircleCheck, PackageX, ReceiptText, UserRoundSearch, Wrench } from '@lucide/vue';
import { computed } from 'vue';
import DateRangeForm from '../../Components/Analytics/DateRangeForm.vue';
import MetricCard from '../../Components/Analytics/MetricCard.vue';
import DealerLayout from '../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../types/page';

interface DashboardProps extends AppPageProps {
    range: { from: string; to: string; label: string };
    summary: Record<string, number>;
    recent_sales: Array<{ id: number; date: string; registration: string; vehicle: string; salesperson: string; amount: number; url: string }>;
    upcoming_appointments: Array<{ id: number; start: string; job_number: number; registration: string; customer: string; technician: string; url: string | null }>;
}

const page = usePage<DashboardProps>();
const dealer = computed(() => page.props.dealer);
const currency = computed(() => dealer.value?.currency || 'EUR');
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value }).format(value);
const dateTime = (value: string): string => new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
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
                <DateRangeForm action="/app" :from="page.props.range.from" :to="page.props.range.to" />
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
