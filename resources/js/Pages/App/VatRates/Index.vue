<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ChevronRight, CirclePoundSterling, LockKeyhole, Percent, Plus, RotateCcw, Search } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';

interface SelectOption {
    value: string;
    label: string;
}

interface VatRateRow {
    id: number;
    vat_rate: string;
    name: string;
    type: string;
    type_label: string;
    scheme: string;
    scheme_label: string;
    rate: string;
    parts: boolean;
    parts_type: string | null;
    parts_label: string;
    include_in_tax_report: boolean;
    status: 'active' | 'archived';
    usage_count: number;
    locked: boolean;
    custom_fields: Record<string, string | null>;
    url: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedVatRates {
    data: VatRateRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}

interface VatRateFilters {
    search: string;
    type: string;
    scheme: string;
    parts: string;
    status: 'active' | 'archived';
    sort: string;
    per_page: number;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    vat_rates: PaginatedVatRates;
    filters: VatRateFilters;
    types: SelectOption[];
    schemes: SelectOption[];
    summary: {
        active: number;
        margin: number;
        parts: number;
        archived: number;
    };
    list_view: ListViewConfig;
}>();

const form = useForm<VatRateFilters>({ ...props.filters });

const applyFilters = (): void => {
    form.get('/app/manage/vat-rates', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = '';
    form.type = '';
    form.scheme = '';
    form.parts = '';
    form.status = 'active';
    form.sort = 'name';
    form.per_page = 25;
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const vatRateRow = (row: object): VatRateRow => row as VatRateRow;
</script>

<template>
    <Head title="VAT Rates" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">VAT Rates</h1>
                <p class="mt-1 text-sm text-slate-500">Dealer VAT schemes for vehicles, parts, job cards and overheads.</p>
            </div>
            <Link href="/app/manage/vat-rates/create" class="h2o-button-primary"><Plus :size="18" /> New VAT rate</Link>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Active rates</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.active }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><CirclePoundSterling :size="15" /> Margin schemes</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.margin }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><Percent :size="15" /> Parts rates</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.parts }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Archived</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.archived }}</div>
            </div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />

            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(15rem,1fr)_11rem_11rem_11rem_10rem_11rem_8rem_auto]" @submit.prevent="applyFilters">
                <div class="relative">
                    <label for="vat-search" class="sr-only">Search VAT rates</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input id="vat-search" v-model="form.search" type="search" placeholder="Search rate name" class="h2o-field block w-full pl-10">
                </div>
                <select v-model="form.type" aria-label="VAT type" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All types ({{ category_counts.all ?? 0 }})</option>
                    <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }} ({{ category_counts[type.value] ?? 0 }})</option>
                </select>
                <select v-model="form.scheme" aria-label="VAT scheme" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All schemes</option>
                    <option v-for="scheme in schemes" :key="scheme.value" :value="scheme.value">{{ scheme.label }}</option>
                </select>
                <select v-model="form.parts" aria-label="Parts use" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All uses</option>
                    <option value="retail">Parts retail</option>
                    <option value="service">Job cards</option>
                    <option value="not_parts">Not for parts</option>
                </select>
                <select v-model="form.status" aria-label="VAT status" class="h2o-field w-full" @change="applyFilters">
                    <option value="active">Active</option>
                    <option value="archived">Archived</option>
                </select>
                <select v-model="form.sort" aria-label="Sort VAT rates" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="name">Name A-Z</option>
                    <option value="newest">Newest first</option>
                    <option value="type">Type and scheme</option>
                    <option value="rate_high">Highest rate</option>
                    <option value="rate_low">Lowest rate</option>
                </select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none"><Search :size="17" /> Search</button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters"><RotateCcw :size="17" /><span class="xl:sr-only">Clear</span></button>
                </div>
            </form>

            <ConfigurableListTable :columns="list_view.selected_columns" :rows="vat_rates.data" :row-label="(row) => vatRateRow(row).name" :row-url="(row) => vatRateRow(row).url">
                <template #cell-vat_rate="{ row }"><Link :href="vatRateRow(row).url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ vatRateRow(row).name }}</Link></template>
                <template #cell-type="{ row }">{{ vatRateRow(row).type_label }}</template>
                <template #cell-scheme="{ row }">{{ vatRateRow(row).scheme_label }}</template>
                <template #cell-rate="{ row }"><span class="whitespace-nowrap font-bold text-slate-900">{{ vatRateRow(row).rate }}%</span></template>
                <template #cell-parts="{ row }">{{ vatRateRow(row).parts_label }}</template>
                <template #cell-include_in_tax_report="{ row }">{{ vatRateRow(row).include_in_tax_report ? 'Included' : 'Excluded' }}</template>
                <template #cell-status="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vatRateRow(row).status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ vatRateRow(row).status }}</span></template>
                <template #cell-usage_count="{ row }"><span class="inline-flex items-center gap-1.5 whitespace-nowrap"><LockKeyhole v-if="vatRateRow(row).locked" :size="14" class="text-amber-600" />{{ vatRateRow(row).usage_count }}</span></template>
                <template #cell-locked="{ row }">{{ vatRateRow(row).locked ? 'Yes' : 'No' }}</template>
                <template #empty><Percent class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No VAT rates found</div><div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div></template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="vatRate in vat_rates.data" :key="vatRate.id" :href="vatRate.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 font-bold text-h2o-900">{{ Number(vatRate.rate).toLocaleString('en-IE') }}%</div>
                    <div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ vatRate.name }}</div><div class="truncate text-xs text-slate-500">{{ vatRate.type_label }} | {{ vatRate.scheme_label }} | {{ vatRate.parts_label }}</div></div>
                    <LockKeyhole v-if="vatRate.locked" :size="16" class="text-amber-600" />
                    <ChevronRight :size="17" class="text-slate-400" />
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500"><template v-if="vat_rates.total">Showing {{ vat_rates.from }}-{{ vat_rates.to }} of {{ vat_rates.total }}</template><template v-else>No records</template></div>
                <nav v-if="vat_rates.last_page > 1" aria-label="VAT rates pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in vat_rates.links" :key="link.label">
                        <Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold transition" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link>
                        <span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span>
                    </template>
                </nav>
            </div>
        </section>
    </DealerLayout>
</template>
