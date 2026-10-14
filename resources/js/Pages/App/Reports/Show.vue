<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, Pencil, Printer, TriangleAlert } from '@lucide/vue';
import { computed, reactive } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Column { key: string; label: string; type: string; group: string }
interface SummaryItem { key: string; label: string; value: number; type: string; percentage?: number }
interface Props extends AppPageProps { report: { title: string; description: string | null; section_label: string; created_by: string }; result: { columns: Column[]; rows: { data: Array<Record<string, unknown>>; links: Array<{ url: string | null; label: string; active: boolean }>; from: number; to: number; total: number }; range: { from: string; to: string; label: string }; unmapped_fields: string[]; unmapped_rules: string[]; summary: SummaryItem[] }; filters: Record<string, string | number>; actions: { vrt17_url: string | null; edit_url: string | null; export_url: string; print_url: string } }
const page = usePage<Props>();
const filters = reactive({ from: String(page.props.filters.from || page.props.result.range.from), to: String(page.props.filters.to || page.props.result.range.to), per_page: Number(page.props.filters.per_page || 50) });
const currency = computed(() => page.props.dealer?.currency || 'EUR');
const value = (row: Record<string, unknown>, column: Column): string => {
    const raw = row[column.key];
    if (raw === null || raw === undefined || raw === '') return '—';
    if (column.type === 'money') return new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value }).format(Number(raw));
    if (column.type === 'percentage') return `${new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(Number(raw))}%`;
    if (column.type === 'hours') return `${new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(Number(raw))} h`;
    if (column.type === 'number') return new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(Number(raw));
    return String(raw);
};
const run = (): void => router.get(window.location.pathname, filters, { preserveState: true, replace: true });
const summaryValue = (item: SummaryItem): string => value({ metric: item.value }, { key: 'metric', label: item.label, type: item.type, group: 'Summary' });
</script>

<template>
    <Head :title="page.props.report.title" />
    <DealerLayout><Link v-if="page.props.actions.vrt17_url" :href="page.props.actions.vrt17_url" class="mb-4 h2o-button-secondary">VRT17 form, PDF &amp; Excel</Link>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">{{ page.props.report.section_label }}</p><h1 class="mt-1 text-2xl font-bold text-slate-950">{{ page.props.report.title }}</h1><p class="mt-1 text-sm text-slate-500">{{ page.props.report.description || `Created by ${page.props.report.created_by}` }}</p></div><div class="flex flex-wrap gap-2"><Link v-if="page.props.actions.edit_url" :href="page.props.actions.edit_url" class="h2o-button-secondary"><Pencil :size="17" /> Edit</Link><a :href="page.props.actions.export_url" class="h2o-button-secondary"><Download :size="17" /> CSV</a><a :href="page.props.actions.print_url" target="_blank" class="h2o-button-primary"><Printer :size="17" /> Print / PDF</a></div></div>
        <form class="mt-5 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" @submit.prevent="run"><label class="grid gap-1 text-xs font-bold uppercase text-slate-500">From<input v-model="filters.from" class="h2o-field w-40" type="date" /></label><label class="grid gap-1 text-xs font-bold uppercase text-slate-500">To<input v-model="filters.to" class="h2o-field w-40" type="date" /></label><label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Rows<select v-model="filters.per_page" class="h2o-field w-24"><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option></select></label><button class="h2o-button-primary" type="submit">Run report</button><span class="ml-auto text-sm font-semibold text-slate-500">{{ page.props.result.rows.total.toLocaleString('en-IE') }} rows</span></form>
        <div v-if="page.props.result.unmapped_fields.length || page.props.result.unmapped_rules.length" class="mt-4 flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"><TriangleAlert :size="19" class="mt-0.5 shrink-0" /><div><p class="font-bold">Legacy definition needs review</p><p v-if="page.props.result.unmapped_fields.length" class="mt-1">Unmapped columns: {{ page.props.result.unmapped_fields.join(', ') }}</p><p v-if="page.props.result.unmapped_rules.length" class="mt-1">Unmapped rules: {{ page.props.result.unmapped_rules.join(', ') }}</p><p class="mt-1 text-xs text-amber-800">These items are shown explicitly and are never silently treated as zero.</p></div></div>
        <section v-if="page.props.result.summary.length" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm" aria-labelledby="report-summary-title">
            <div class="border-b border-slate-200 bg-h2o-50 px-5 py-3"><h2 id="report-summary-title" class="font-bold text-slate-950">{{ page.props.report.section_label }} summary</h2><p class="mt-1 text-xs text-slate-600">Totals for all matching records, across every page.</p></div>
            <dl class="grid sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="item in page.props.result.summary" :key="item.key" class="min-w-0 border-b border-slate-100 px-5 py-4">
                    <dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt>
                    <dd class="mt-1 break-words text-xl font-bold tabular-nums text-slate-950">{{ summaryValue(item) }}<span v-if="item.percentage !== undefined" class="ml-1 text-sm font-semibold text-slate-500">({{ item.percentage.toLocaleString('en-IE', { maximumFractionDigits: 2 }) }}%)</span></dd>
                </div>
            </dl>
        </section>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="max-h-[68vh] overflow-auto"><table class="w-full min-w-max text-left text-sm"><thead class="sticky top-0 z-10 bg-slate-100 text-xs uppercase text-slate-600"><tr><th v-for="column in page.props.result.columns" :key="column.key" class="whitespace-nowrap border-b border-slate-300 px-4 py-3">{{ column.label }}</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="(row, index) in page.props.result.rows.data" :key="index" class="hover:bg-slate-50"><td v-for="column in page.props.result.columns" :key="column.key" class="max-w-sm whitespace-nowrap px-4 py-2.5" :class="['money', 'number', 'hours', 'percentage'].includes(column.type) ? 'text-right tabular-nums' : ''">{{ value(row, column) }}</td></tr><tr v-if="!page.props.result.rows.data.length"><td :colspan="page.props.result.columns.length" class="px-5 py-12 text-center text-slate-500">No records match this report definition.</td></tr></tbody></table></div>
            <div v-if="page.props.result.rows.links.length > 3" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 text-sm"><span class="text-slate-500">{{ page.props.result.rows.from }}–{{ page.props.result.rows.to }} of {{ page.props.result.rows.total }}</span><div class="flex gap-1"><Link v-for="link in page.props.result.rows.links" :key="link.label" :href="link.url || '#'" class="rounded border px-3 py-1.5" :class="link.active ? 'border-h2o-700 bg-h2o-50 font-bold text-h2o-800' : link.url ? 'border-slate-200 text-slate-600 hover:bg-slate-50' : 'pointer-events-none border-slate-100 text-slate-300'" v-html="link.label" /></div></div>
        </section>
    </DealerLayout>
</template>
