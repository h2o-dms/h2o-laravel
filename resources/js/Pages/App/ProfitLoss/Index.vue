<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Download, Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import DateRangeForm from '../../../Components/Analytics/DateRangeForm.vue';
import ProfitLossRows from '../../../Components/Analytics/ProfitLossRows.vue';
import type { ProfitLossDepartment, ProfitLossRow } from '../../../Components/Analytics/profitLoss';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Section { key: string; label: string; rows: ProfitLossRow[]; totals: { total: number; sales: number; service: number } }
interface Activity { key: string; label: string; description: string; rows: ProfitLossRow[] }
interface ProfitLossProps extends AppPageProps {
    statement: { has_activity: boolean; range: { from: string; to: string; label: string }; methodology: string[]; sections: Section[]; activity: Activity[]; source_counts: Record<string, number> };
    department: ProfitLossDepartment;
    export_url: string;
}

const page = usePage<ProfitLossProps>();
const currency = computed(() => page.props.dealer?.currency || 'EUR');
const department = ref<ProfitLossDepartment>(page.props.department);
const columns = computed<Array<{ key: 'total' | 'sales' | 'service'; label: string }>>(() => department.value === 'compare'
    ? [{ key: 'total', label: 'Total' }, { key: 'sales', label: 'Sales Department' }, { key: 'service', label: 'Service Department' }]
    : [{ key: department.value === 'all' ? 'total' : department.value, label: department.value === 'all' ? 'Total' : `${department.value === 'sales' ? 'Sales' : 'Service'} Department` }]);
const sectionCalculations: Record<string, string> = {
    gross_profit: 'Income less cost of sales, excluding VAT.',
    net_profit: 'Gross profit less operating expenses, excluding VAT.',
};
const margin = (section: Section, column: 'total' | 'sales' | 'service'): string => {
    const income = page.props.statement.sections.find(item => item.key === 'income')?.totals[column] ?? 0;
    return ['gross_profit', 'net_profit'].includes(section.key) && income > 0 ? ` (${(section.totals[column] / income * 100).toFixed(1)}%)` : '';
};
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value }).format(value || 0);
</script>

<template>
    <Head title="Profit & Loss" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-xs font-bold uppercase text-h2o-700">Management accounts</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Profit & Loss</h1><p class="mt-1 text-sm text-slate-500">{{ page.props.statement.range.label }} · values exclude VAT</p></div>
            <div class="flex flex-wrap items-end gap-3"><a :href="page.props.export_url" class="h2o-button-secondary"><Download :size="17" /> Export CSV</a><DateRangeForm action="/app/profit-loss" :from="page.props.statement.range.from" :to="page.props.statement.range.to" :extra="{ department }" /></div>
        </div>

        <label class="mt-5 grid w-full max-w-xs gap-1 text-xs font-bold uppercase text-slate-500">Department
            <select v-model="department" class="h2o-field"><option value="all">All departments</option><option value="sales">Sales department</option><option value="service">Service department</option><option value="compare">Compare departments</option></select>
        </label>

        <section class="mt-5 rounded-lg border border-h2o-200 bg-h2o-50 px-4 py-3 text-sm text-h2o-950">
            <div class="flex gap-3"><Info :size="19" class="mt-0.5 shrink-0" /><div><p class="font-bold">How this statement is calculated</p><ul class="mt-1 grid gap-1 md:grid-cols-2"><li v-for="item in page.props.statement.methodology" :key="item">{{ item }}</li></ul></div></div>
        </section>

        <p v-if="!page.props.statement.has_activity" class="mt-5 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm" role="status">No sales, service or parts activity in this period.</p>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-sm" :class="department === 'compare' ? 'min-w-[760px]' : 'min-w-[480px]'">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Account</th><th v-for="column in columns" :key="column.key" class="px-5 py-3 text-right">{{ column.label }}</th></tr></thead>
                    <tbody>
                        <template v-for="section in page.props.statement.sections" :key="section.key">
                            <tr class="border-t border-slate-300" :class="section.key === 'net_profit' ? 'bg-h2o-50' : 'bg-slate-50/70'"><th :colspan="columns.length + 1" class="px-5 py-3 text-left text-sm font-bold text-slate-950" :title="sectionCalculations[section.key]">{{ section.label }}</th></tr>
                            <ProfitLossRows :rows="section.rows" :currency="currency" :department="department" />
                            <tr class="border-y border-slate-200 font-bold" :class="section.key === 'net_profit' ? 'bg-h2o-100 text-h2o-950' : 'bg-white text-slate-950'"><th scope="row" class="px-5 py-3 text-left">Total {{ section.label }}</th><td v-for="column in columns" :key="column.key" class="px-5 py-3 text-right tabular-nums">{{ money(section.totals[column.key]) }}<span class="ml-1 text-xs font-semibold">{{ margin(section, column.key) }}</span></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-for="activity in page.props.statement.activity" :key="activity.key" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-950">{{ activity.label }}</h2><p class="mt-1 text-sm text-slate-500">{{ activity.description }}</p></div>
            <div v-if="activity.rows.length" class="overflow-x-auto">
                <table class="w-full text-sm" :class="department === 'compare' ? 'min-w-[760px]' : 'min-w-[480px]'">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Account</th><th v-for="column in columns" :key="column.key" class="px-5 py-3 text-right">{{ column.label }}</th></tr></thead>
                    <tbody><ProfitLossRows :rows="activity.rows" :currency="currency" :department="department" /></tbody>
                </table>
            </div>
            <p v-else class="px-5 py-4 text-sm text-slate-500">No internal workshop activity in this period.</p>
        </section>

        <div class="mt-4 flex flex-wrap gap-2 text-xs text-slate-500"><span v-for="(count, key) in page.props.statement.source_counts" :key="key" class="rounded border border-slate-200 bg-white px-2.5 py-1.5"><b class="text-slate-800">{{ count }}</b> {{ String(key).replaceAll('_', ' ') }}</span></div>
    </DealerLayout>
</template>
