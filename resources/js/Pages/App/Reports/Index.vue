<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { FileBarChart, Plus, Search } from '@lucide/vue';
import { reactive } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface ReportRow { id: number; title: string; description: string | null; section_label: string; status: string; is_system: boolean; created_by: string; created_date: string; url: string; edit_url: string | null }
interface Props extends AppPageProps {
    category_counts: Record<string, number>; reports: { data: ReportRow[]; links: Array<{ url: string | null; label: string; active: boolean }>; from: number; to: number; total: number }; filters: Record<string, string>; sections: Array<{ value: string; label: string }>; create_url: string }
const page = usePage<Props>();
const filters = reactive({ sort: page.props.filters.sort || '', search: page.props.filters.search || '', section: page.props.filters.section || '', status: page.props.filters.status || '' });
const search = (): void => router.get('/app/manage/reports', filters, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Reports" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Analysis and exports</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Reports</h1><p class="mt-1 text-sm text-slate-500">Saved definitions remain live and always use the latest permitted data.</p></div><Link :href="page.props.create_url" class="h2o-button-primary"><Plus :size="17" /> New report</Link></div>
        <form class="mt-5 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]" @submit.prevent="search">
            <label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Search<input v-model="filters.search" class="h2o-field" placeholder="Report title" /></label>
            <label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Section<select v-model="filters.section" class="h2o-field"><option value="">All sections ({{ page.props.category_counts.all ?? 0 }})</option><option v-for="section in page.props.sections" :key="section.value" :value="section.value">{{ section.label }} ({{ page.props.category_counts[section.value] ?? 0 }})</option></select></label>
            <label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Status<select v-model="filters.status" class="h2o-field"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
            <button class="h2o-button-secondary self-end" type="submit"><Search :size="17" /> Search</button>
        </form>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="title" label="Report" /><SortableTableHeading class="px-4 py-3" column="section_label" label="Section" /><SortableTableHeading class="px-4 py-3" column="created_by" label="Owner" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" /><th class="px-5 py-3 text-right">Actions</th></tr></thead><tbody class="divide-y divide-slate-100">
                <tr v-for="report in page.props.reports.data" :key="report.id"><td class="px-5 py-3"><Link :href="report.url" class="font-bold text-h2o-800 hover:underline">{{ report.title }}</Link><p v-if="report.description" class="mt-0.5 max-w-xl truncate text-xs text-slate-500">{{ report.description }}</p></td><td class="px-4 py-3 text-slate-700">{{ report.section_label }}</td><td class="px-4 py-3"><span class="font-semibold text-slate-700">{{ report.is_system ? 'H2O system' : report.created_by }}</span><small class="block text-slate-500">{{ report.created_date }}</small></td><td class="px-4 py-3"><span class="rounded px-2 py-1 text-xs font-bold capitalize" :class="report.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'">{{ report.status }}</span></td><td class="px-5 py-3 text-right"><Link :href="report.url" class="font-semibold text-h2o-800 hover:underline">Run</Link><Link v-if="report.edit_url" :href="report.edit_url" class="ml-4 font-semibold text-slate-600 hover:underline">Edit</Link></td></tr>
                <tr v-if="!page.props.reports.data.length"><td colspan="5" class="px-5 py-12 text-center"><FileBarChart :size="32" class="mx-auto text-slate-300" /><p class="mt-2 font-semibold text-slate-600">No reports match these filters.</p></td></tr>
            </tbody></table></div>
            <div v-if="page.props.reports.links.length > 3" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 text-sm"><span class="text-slate-500">{{ page.props.reports.from }}–{{ page.props.reports.to }} of {{ page.props.reports.total }}</span><div class="flex gap-1"><Link v-for="link in page.props.reports.links" :key="link.label" :href="link.url || '#'" class="rounded border px-3 py-1.5" :class="link.active ? 'border-h2o-700 bg-h2o-50 font-bold text-h2o-800' : link.url ? 'border-slate-200 text-slate-600 hover:bg-slate-50' : 'pointer-events-none border-slate-100 text-slate-300'" v-html="link.label" /></div></div>
        </section>
    </DealerLayout>
</template>
