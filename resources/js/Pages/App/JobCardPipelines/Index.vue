<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, ChevronRight, Columns3, Plus, RotateCcw, Search } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';

interface PipelineRow {
    id: number;
    pipeline: string;
    name: string;
    job_status: string;
    is_default: boolean;
    status: 'active' | 'inactive';
    job_cards: number;
    created_by: string | null;
    url: string;
}

interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedPipelines {
    data: PipelineRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}
interface Filters {
    job_status: string;
    search: string;
    status: 'active' | 'inactive';
    sort: string;
    per_page: number;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    job_card_pipelines: PaginatedPipelines;
    filters: Filters;
    summary: { active: number; defaults: number; in_use: number; inactive: number };
    list_view: ListViewConfig;
}>();

const form = useForm<Filters>({ ...props.filters });
const applyFilters = (): void => {
    form.get('/app/manage/job-card-pipelines', { preserveState: true, preserveScroll: true, replace: true });
};
const clearFilters = (): void => {
    Object.assign(form, { search: '', status: 'active', sort: 'name', per_page: 25 });
    applyFilters();
};
const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');
const pipelineRow = (row: object): PipelineRow => row as PipelineRow;
</script>

<template>
    <Head title="System Pipelines" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">System Pipelines</h1>
                <p class="mt-1 text-sm text-slate-500">Dealer-specific workflow stages used by active job cards.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link href="/app/leads/board?status=all" class="h2o-button-secondary">Lead pipelines</Link>
                <Link href="/app/manage/job-card-pipelines/create" class="h2o-button-primary"><Plus :size="18" /> New job card pipeline</Link>
            </div>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Active pipelines</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.active }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><CheckCircle2 :size="15" /> Default</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.defaults }}</div>
                <div class="mt-1 text-xs text-slate-500">One default is maintained automatically</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">In use</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.in_use }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Inactive</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.inactive }}</div>
            </div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />
            <div class="mt-5 flex flex-wrap gap-2"><button v-for="tab in [{ value: '', label: 'All' }, { value: 'active', label: 'Active' }, { value: 'closed', label: 'Closed' }]" :key="tab.value" type="button" class="h2o-button-secondary" :aria-pressed="form.job_status === tab.value" :class="form.job_status === tab.value ? 'border-h2o-700 bg-h2o-50 text-h2o-900' : ''" @click="form.job_status = tab.value; applyFilters()">{{ tab.label }} ({{ category_counts[tab.value || 'all'] ?? 0 }})</button></div>
        <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 lg:grid-cols-[minmax(15rem,1fr)_11rem_11rem_8rem_auto]" @submit.prevent="applyFilters">
                <div class="relative">
                    <label for="pipeline-search" class="sr-only">Search pipelines</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input id="pipeline-search" v-model="form.search" type="search" placeholder="Pipeline name" class="h2o-field block w-full pl-10">
                </div>
                <select v-model="form.status" aria-label="Pipeline status" class="h2o-field w-full" @change="applyFilters">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <select v-model="form.sort" aria-label="Sort pipelines" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="name">Default, then name</option>
                    <option value="newest">Newest first</option>
                    <option value="usage">Most used</option>
                </select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option>
                    <option :value="50">50 rows</option>
                    <option :value="100">100 rows</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 lg:flex-none"><Search :size="17" /> Search</button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters"><RotateCcw :size="17" /><span class="lg:sr-only">Clear</span></button>
                </div>
            </form>

            <ConfigurableListTable :columns="list_view.selected_columns" :rows="job_card_pipelines.data" :row-label="(row) => pipelineRow(row).name" :row-url="(row) => pipelineRow(row).url">
                <template #cell-pipeline="{ row }"><Link :href="pipelineRow(row).url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ pipelineRow(row).name }}</Link></template>
                <template #cell-is_default="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="pipelineRow(row).is_default ? 'border-h2o-200 bg-h2o-50 text-h2o-900' : 'border-slate-200 bg-slate-50 text-slate-600'">{{ pipelineRow(row).is_default ? 'Default' : 'Standard' }}</span></template>
                <template #cell-status="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="pipelineRow(row).status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ pipelineRow(row).status }}</span></template>
                <template #empty><Columns3 class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No pipelines found</div><div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div></template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="pipeline in job_card_pipelines.data" :key="pipeline.id" :href="pipeline.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-900"><Columns3 :size="19" /></div>
                    <div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ pipeline.name }}</div><div class="truncate text-xs text-slate-500">{{ pipeline.is_default ? 'Default pipeline' : pipeline.job_status }} | {{ pipeline.job_cards }} job cards</div></div>
                    <ChevronRight :size="17" class="text-slate-400" />
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500"><template v-if="job_card_pipelines.total">Showing {{ job_card_pipelines.from }}-{{ job_card_pipelines.to }} of {{ job_card_pipelines.total }}</template><template v-else>No records</template></div>
                <nav v-if="job_card_pipelines.last_page > 1" aria-label="Job card pipeline pagination" class="flex flex-wrap gap-1"><template v-for="link in job_card_pipelines.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link><span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span></template></nav>
            </div>
        </section>
    </DealerLayout>
</template>
