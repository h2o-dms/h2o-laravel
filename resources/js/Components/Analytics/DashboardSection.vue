<script setup lang="ts">
import MetricCard from './MetricCard.vue';

export interface DashboardColumn { key: string; label: string; format?: 'money' | 'percent' | 'number' }
export type DashboardRow = Record<string, string | number>;

const props = defineProps<{
    title: string;
    detail?: string;
    metrics?: Array<{ label: string; value: string | number; calculation?: string }>;
    columns?: DashboardColumn[];
    rows?: DashboardRow[];
    totals?: DashboardRow;
    tableTitle?: string;
    currency: string;
}>();
const format = (value: string | number | undefined, column: DashboardColumn): string => {
    if (!column.format) return String(value ?? '');
    const number = Number(value ?? 0);
    if (column.format === 'money') return new Intl.NumberFormat('en-IE', { style: 'currency', currency: props.currency }).format(number);
    const formatted = new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(number);
    return column.format === 'percent' ? `${formatted}%` : formatted;
};
</script>

<template>
    <section class="min-w-0 rounded-lg border border-slate-200 bg-slate-50 p-4 shadow-sm" :aria-label="title">
        <h2 class="text-lg font-bold text-slate-950">{{ title }}</h2>
        <p v-if="detail" class="mt-1 text-xs text-slate-500">{{ detail }}</p>
        <div v-if="metrics?.length" class="mt-4 grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
            <MetricCard v-for="metric in metrics" :key="metric.label" :label="metric.label" :value="metric.value" :calculation="metric.calculation" />
        </div>
        <slot />
        <div v-if="columns?.length" class="mt-4 overflow-x-auto rounded-md border border-slate-200 bg-white">
            <table class="w-full whitespace-nowrap text-left text-sm">
                <caption class="sr-only">{{ tableTitle || title }}</caption>
                <thead class="border-b border-slate-200 bg-slate-100 text-xs text-slate-600"><tr>
                    <th v-for="column in columns" :key="column.key" scope="col" class="px-3 py-3" :class="column.format ? 'text-right' : ''">{{ column.label }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(row, index) in rows" :key="String(row.id ?? row.name ?? index)">
                        <td v-for="column in columns" :key="column.key" class="px-3 py-3" :class="column.format ? 'text-right tabular-nums' : 'font-semibold'">{{ format(row[column.key], column) }}</td>
                    </tr>
                    <tr v-if="!rows?.length"><td :colspan="columns.length" class="px-3 py-6 text-center text-slate-500">No data for this period.</td></tr>
                </tbody>
                <tfoot v-if="totals" class="border-t border-slate-200 bg-slate-100 font-bold"><tr>
                    <td v-for="(column, index) in columns" :key="column.key" class="px-3 py-3" :class="column.format ? 'text-right tabular-nums' : ''">{{ index === 0 ? 'Total' : format(totals[column.key], column) }}</td>
                </tr></tfoot>
            </table>
        </div>
    </section>
</template>
