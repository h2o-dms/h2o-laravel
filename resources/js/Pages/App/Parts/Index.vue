<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, PackageSearch, Plus, RotateCcw, Search, TriangleAlert } from '@lucide/vue';
import { ref } from 'vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface PartSummary {
    id: number;
    code: string;
    description: string;
    status: string;
    stock: string;
    booked_stock: string;
    bin: string | null;
    cost_price: string;
    retail_price: string;
    retail_price_gross: string;
    retail_vat: string;
    service_vat: string;
    last_supplier: string | null;
    last_order: string | null;
    last_sale: string | null;
    rep_code: string | null;
    stock_value: string;
    movement_count: number;
    custom_fields: Record<string, string | null>;
    url: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedParts {
    data: PartSummary[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}

interface PartFilters {
    search: string;
    status: 'active' | 'archived';
    stock: '' | 'in_stock' | 'out_of_stock' | 'negative';
    sort: string;
    per_page: number;
    valuation_date: string | null;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    parts: PaginatedParts;
    filters: PartFilters;
    list_view: ListViewConfig;
    summary: {
        active_parts: number;
        total_units: string;
        negative_stock: number;
        stock_value: string;
    };
    stock_valuation: { date: string | null; today: string; available_from: string | null; value: string | null };
}>();

const page = usePage<AppPageProps>();
const form = useForm<PartFilters>({ ...props.filters });
const valuationDate = ref(props.stock_valuation.date ?? props.stock_valuation.today);

const applyFilters = (): void => {
    form.get('/app/parts', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const showValuation = (): void => {
    form.valuation_date = valuationDate.value;
    applyFilters();
};

const clearFilters = (): void => {
    form.search = '';
    form.status = 'active';
    form.stock = '';
    form.sort = 'code';
    form.per_page = 25;
    applyFilters();
};

const formatMoney = (amount: string): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(Number(amount));

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const partRow = (row: object): PartSummary => row as PartSummary;
</script>

<template>
    <Head title="Parts" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service</div>
                <h1 class="text-2xl font-bold text-slate-950">Parts</h1>
                <p class="mt-1 text-sm text-slate-500">Catalog, current inventory and movement history.</p>
            </div>
            <Link v-if="page.props.auth.can.manage_parts" href="/app/parts/create" class="h2o-button-primary">
                <Plus :size="18" />
                New part
            </Link>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Active parts</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.active_parts.toLocaleString('en-IE') }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Units on hand</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ Number(summary.total_units).toLocaleString('en-IE', { maximumFractionDigits: 3 }) }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Stock value</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ formatMoney(summary.stock_value) }}</div>
            </div>
            <div class="rounded-lg border px-4 py-3 shadow-sm" :class="summary.negative_stock ? 'border-red-200 bg-red-50' : 'border-slate-200 bg-white'">
                <div class="flex items-center gap-2 text-xs font-bold uppercase" :class="summary.negative_stock ? 'text-red-700' : 'text-slate-500'">
                    <TriangleAlert v-if="summary.negative_stock" :size="15" />
                    Negative stock
                </div>
                <div class="mt-1 text-xl font-bold" :class="summary.negative_stock ? 'text-red-900' : 'text-slate-950'">{{ summary.negative_stock }}</div>
            </div>
        </div>

        <section class="mt-5 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="stock-valuation-title">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="stock-valuation-title" class="font-bold text-slate-900">Stock value on a date</h2>
                    <p class="mt-1 text-sm text-slate-500">Active parts at cost, excluding VAT. Closing time is 23:59:59 in {{ page.props.locale.timezone }}.</p>
                    <p v-if="stock_valuation.available_from" class="mt-1 text-sm text-slate-500">History available from {{ formatDate(`${stock_valuation.available_from}T12:00:00Z`) }}.</p>
                </div>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="showValuation">
                    <div>
                        <label for="stock-valuation-date" class="h2o-label">Valuation date</label>
                        <input id="stock-valuation-date" v-model="valuationDate" type="date" required :max="stock_valuation.today" class="h2o-field mt-1 block">
                    </div>
                    <button type="submit" class="h2o-button-secondary" :disabled="form.processing">Show value</button>
                </form>
            </div>
            <p v-if="form.errors.valuation_date" class="h2o-error mt-2" role="alert">{{ form.errors.valuation_date }}</p>
            <div v-if="stock_valuation.date" class="mt-3 border-t border-slate-200 pt-3" aria-live="polite">
                <template v-if="stock_valuation.value !== null">
                    <p class="text-sm text-slate-600">{{ formatDate(`${stock_valuation.date}T12:00:00Z`) }}{{ stock_valuation.date === stock_valuation.today ? ' · Today so far' : '' }}</p>
                    <p class="mt-1 text-xl font-bold text-slate-950">{{ formatMoney(stock_valuation.value) }}</p>
                </template>
                <p v-else class="text-sm text-slate-600">Stock value history is unavailable for {{ formatDate(`${stock_valuation.date}T12:00:00Z`) }}.</p>
            </div>
        </section>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />

            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(18rem,1fr)_11rem_12rem_13rem_8rem_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <label for="part-search" class="sr-only">Search parts</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input
                        id="part-search"
                        v-model="form.search"
                        type="search"
                        placeholder="Search code, description, bin or rep code"
                        class="h2o-field block w-full pl-10"
                    >
                </div>

                <select v-model="form.status" aria-label="Part status" class="h2o-field w-full" @change="applyFilters">
                    <option value="active">Active</option>
                    <option value="archived">Archived</option>
                </select>

                <select v-model="form.stock" aria-label="Stock filter" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All stock levels ({{ category_counts['all'] ?? 0 }})</option>
                    <option value="in_stock">In stock ({{ category_counts['in_stock'] ?? 0 }})</option>
                    <option value="out_of_stock">Out of stock ({{ category_counts['out_of_stock'] ?? 0 }})</option>
                    <option value="negative">Negative stock ({{ category_counts['negative'] ?? 0 }})</option>
                </select>

                <select v-model="form.sort" aria-label="Sort parts" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="code">Part code</option>
                    <option value="description">Description</option>
                    <option value="stock_high">Highest stock</option>
                    <option value="stock_low">Lowest stock</option>
                    <option value="recently_bought">Recently bought</option>
                </select>

                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option>
                    <option :value="50">50 rows</option>
                    <option :value="100">100 rows</option>
                </select>

                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none">
                        <Search :size="17" />
                        Search
                    </button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters">
                        <RotateCcw :size="17" />
                        <span class="xl:sr-only">Clear</span>
                    </button>
                </div>
            </form>

            <ConfigurableListTable
                :columns="list_view.selected_columns"
                :rows="parts.data"
                :row-label="(row) => partRow(row).code"
                :row-url="(row) => partRow(row).url"
            >
                <template #cell-bin="{ row }">{{ partRow(row).bin || '-' }}</template>
                <template #cell-code="{ row }">
                    <Link :href="partRow(row).url" class="whitespace-nowrap font-bold text-h2o-800 hover:text-h2o-950">
                        {{ partRow(row).code }}
                    </Link>
                </template>
                <template #cell-description="{ row }"><span class="block min-w-56 font-semibold text-slate-900">{{ partRow(row).description }}</span></template>
                <template #cell-stock="{ row }">
                    <span class="font-bold" :class="Number(partRow(row).stock) < 0 ? 'text-red-700' : 'text-slate-900'">
                        {{ Number(partRow(row).stock).toLocaleString('en-IE', { maximumFractionDigits: 3 }) }}
                    </span>
                    <span v-if="Number(partRow(row).booked_stock)" class="ml-1 text-xs text-amber-700">({{ partRow(row).booked_stock }} on open jobs)</span>
                </template>
                <template #cell-cost_price="{ row }"><span class="whitespace-nowrap">{{ formatMoney(partRow(row).cost_price) }}</span></template>
                <template #cell-retail_price="{ row }"><span class="whitespace-nowrap">{{ formatMoney(partRow(row).retail_price) }}</span></template>
                <template #cell-last_supplier="{ row }">{{ partRow(row).last_supplier || '-' }}</template>
                <template #cell-last_order="{ row }"><span class="whitespace-nowrap">{{ formatDate(partRow(row).last_order) }}</span></template>
                <template #cell-last_sale="{ row }"><span class="whitespace-nowrap">{{ formatDate(partRow(row).last_sale) }}</span></template>
                <template #cell-rep_code="{ row }">{{ partRow(row).rep_code || '-' }}</template>
                <template #empty>
                    <PackageSearch class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No parts found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="part in parts.data" :key="part.id" :href="part.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <PackageSearch :size="20" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-bold text-slate-900">{{ part.code }} / {{ part.description }}</div>
                        <div class="mt-0.5 text-xs text-slate-500">Bin {{ part.bin || '-' }} | {{ formatMoney(part.retail_price) }} net</div>
                    </div>
                    <div class="text-right">
                        <div class="font-bold" :class="Number(part.stock) < 0 ? 'text-red-700' : 'text-slate-900'">{{ part.stock }}</div>
                        <div class="text-xs text-slate-500">in stock</div>
                    </div>
                    <ChevronRight :size="17" class="text-slate-400" />
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500">
                    <template v-if="parts.total">Showing {{ parts.from }}-{{ parts.to }} of {{ parts.total }}</template>
                    <template v-else>No records</template>
                </div>
                <nav v-if="parts.last_page > 1" aria-label="Parts pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in parts.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold transition"
                            :class="link.active
                                ? 'border-h2o-800 bg-h2o-800 text-white'
                                : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'"
                        >
                            {{ paginationLabel(link.label) }}
                        </Link>
                        <span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">
                            {{ paginationLabel(link.label) }}
                        </span>
                    </template>
                </nav>
            </div>
        </section>
    </DealerLayout>
</template>
