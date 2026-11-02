<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Bot, Plus } from '@lucide/vue';
import { reactive } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface AutomationRow { id: number; title: string; section_label: string; status: string; rules_count: number; actions_count: number; last_run_at: string | null; last_error: string | null; last_run_status: string | null; edit_url: string }
interface Props extends AppPageProps {
    category_counts: Record<string, number>; automations: AutomationRow[]; sections: Array<{ value: string; label: string }>; filters: Record<string, string>; create_url: string }
const page = usePage<Props>();
const filters = reactive({ section: page.props.filters.section || '', status: page.props.filters.status || '' });
const filter = (): void => router.get('/app/manage/automations', filters, { preserveState: true, replace: true });
const dateTime = (value: string | null): string => value ? new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : 'Never';
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => page.props.automations, { title: row => row.title, section: row => row.section_label, definition: row => row.rules_count + row.actions_count, last_run: row => row.last_run_at, status: row => row.status });
</script>

<template>
    <Head title="Automations" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Workflow control</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Automations</h1><p class="mt-1 text-sm text-slate-500">Apply stock preparation and schedule customer emails with an auditable run history.</p></div><Link :href="page.props.create_url" class="h2o-button-primary"><Plus :size="17" /> New automation</Link></div>
        <form class="mt-5 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" @submit.prevent="filter"><label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Section<select v-model="filters.section" class="h2o-field min-w-52"><option value="">All sections ({{ page.props.category_counts.all ?? 0 }})</option><option v-for="section in page.props.sections" :key="section.value" :value="section.value">{{ section.label }} ({{ page.props.category_counts[section.value] ?? 0 }})</option></select></label><label class="grid gap-1 text-xs font-bold uppercase text-slate-500">Status<select v-model="filters.status" class="h2o-field min-w-36"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label><button type="submit" class="h2o-button-secondary">Apply filters</button></form>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="overflow-x-auto"><table class="w-full min-w-[920px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="title" label="Automation" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="section" label="Section" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="definition" label="Definition" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="last_run" label="Last run" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" local :sort="tableSort" @sort="setSort" /><th class="px-5 py-3 text-right">Action</th></tr></thead><tbody class="divide-y divide-slate-100">
            <tr v-for="automation in sortedRows" :key="automation.id" class="hover:bg-slate-50"><td class="px-5 py-4"><Link :href="automation.edit_url" class="font-bold text-h2o-900 hover:underline">{{ automation.title }}</Link><p v-if="automation.last_error" class="mt-1 max-w-sm truncate text-xs text-red-600" :title="automation.last_error">{{ automation.last_error }}</p></td><td class="px-4 py-4 text-slate-700">{{ automation.section_label }}</td><td class="px-4 py-4 text-slate-600">{{ automation.rules_count }} rules · {{ automation.actions_count }} actions</td><td class="px-4 py-4"><span class="font-semibold capitalize text-slate-700">{{ automation.last_run_status || 'Not run' }}</span><small class="block text-slate-500">{{ dateTime(automation.last_run_at) }}</small></td><td class="px-4 py-4"><span class="rounded px-2 py-1 text-xs font-bold capitalize" :class="automation.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'">{{ automation.status }}</span></td><td class="px-5 py-4 text-right"><Link :href="automation.edit_url" class="font-semibold text-h2o-800 hover:underline">Edit</Link></td></tr>
            <tr v-if="!page.props.automations.length"><td colspan="6" class="px-5 py-12 text-center"><Bot :size="34" class="mx-auto text-slate-300" /><p class="mt-2 font-semibold text-slate-600">No automations match these filters.</p></td></tr>
        </tbody></table></div></section>
    </DealerLayout>
</template>
