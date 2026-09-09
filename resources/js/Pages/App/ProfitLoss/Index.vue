<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Download, Info } from '@lucide/vue';
import { computed } from 'vue';
import DateRangeForm from '../../../Components/Analytics/DateRangeForm.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Row { label: string; total: number; sales: number; service: number }
interface Section { key: string; label: string; rows: Row[]; totals: Omit<Row, 'label'> }
interface ProfitLossProps extends AppPageProps {
    statement: { range: { from: string; to: string; label: string }; methodology: string[]; sections: Section[]; source_counts: Record<string, number> };
    export_url: string;
}

const page = usePage<ProfitLossProps>();
const currency = computed(() => page.props.dealer?.currency || 'EUR');
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value }).format(value || 0);
</script>

<template>
    <Head title="Profit & Loss" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-xs font-bold uppercase text-h2o-700">Management accounts</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Profit & Loss</h1><p class="mt-1 text-sm text-slate-500">{{ page.props.statement.range.label }} · values exclude VAT</p></div>
            <div class="flex flex-wrap items-end gap-3"><a :href="page.props.export_url" class="h2o-button-secondary"><Download :size="17" /> Export CSV</a><DateRangeForm action="/app/profit-loss" :from="page.props.statement.range.from" :to="page.props.statement.range.to" /></div>
        </div>

        <section class="mt-5 rounded-lg border border-h2o-200 bg-h2o-50 px-4 py-3 text-sm text-h2o-950">
            <div class="flex gap-3"><Info :size="19" class="mt-0.5 shrink-0" /><div><p class="font-bold">How this statement is calculated</p><ul class="mt-1 grid gap-1 md:grid-cols-2"><li v-for="item in page.props.statement.methodology" :key="item">{{ item }}</li></ul></div></div>
        </section>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Account</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Sales Department</th><th class="px-5 py-3 text-right">Service Department</th></tr></thead>
                    <tbody>
                        <template v-for="section in page.props.statement.sections" :key="section.key">
                            <tr class="border-t border-slate-300" :class="section.key === 'net_profit' ? 'bg-h2o-50' : 'bg-slate-50/70'"><th colspan="4" class="px-5 py-3 text-left text-sm font-bold text-slate-950">{{ section.label }}</th></tr>
                            <tr v-for="row in section.rows" :key="`${section.key}-${row.label}`" class="border-t border-slate-100"><td class="px-8 py-2.5 text-slate-700">{{ row.label }}</td><td class="px-4 py-2.5 text-right tabular-nums" :class="row.total < 0 ? 'text-red-700' : ''">{{ money(row.total) }}</td><td class="px-4 py-2.5 text-right tabular-nums" :class="row.sales < 0 ? 'text-red-700' : ''">{{ money(row.sales) }}</td><td class="px-5 py-2.5 text-right tabular-nums" :class="row.service < 0 ? 'text-red-700' : ''">{{ money(row.service) }}</td></tr>
                            <tr class="border-y border-slate-200 font-bold" :class="section.key === 'net_profit' ? 'bg-h2o-100 text-h2o-950' : 'bg-white text-slate-950'"><td class="px-5 py-3">Total {{ section.label }}</td><td class="px-4 py-3 text-right tabular-nums">{{ money(section.totals.total) }}</td><td class="px-4 py-3 text-right tabular-nums">{{ money(section.totals.sales) }}</td><td class="px-5 py-3 text-right tabular-nums">{{ money(section.totals.service) }}</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="mt-4 flex flex-wrap gap-2 text-xs text-slate-500"><span v-for="(count, key) in page.props.statement.source_counts" :key="key" class="rounded border border-slate-200 bg-white px-2.5 py-1.5"><b class="text-slate-800">{{ count }}</b> {{ String(key).replaceAll('_', ' ') }}</span></div>
    </DealerLayout>
</template>
