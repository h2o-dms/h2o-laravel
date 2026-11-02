<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, Pencil, Plus, ReceiptText, RotateCcw, Search, Undo2 } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface CostCategoryOption {
    value: string;
    label: string;
}

interface CostRow {
    id: number;
    name: string;
    description: string;
    category: string;
    category_label: string;
    default_amount: string;
    is_internal_warranty: boolean;
    vat_rate: string;
    purchase_vat: VatSummary | null;
    sales_vat: VatSummary | null;
    overhead_vat: VatSummary | null;
    xero_code: string | null;
    status: 'active' | 'archived';
    usage_count: number;
    edit_url: string;
}

interface VatSummary {
    id: number;
    name: string;
    rate: string;
    status: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedCosts {
    data: CostRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}

interface CostFilters {
    search: string;
    category: string;
    status: 'active' | 'archived';
    sort: string;
    per_page: number;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    costs: PaginatedCosts;
    categories: CostCategoryOption[];
    filters: CostFilters;
}>();

const page = usePage<AppPageProps>();
const form = useForm<CostFilters>({ ...props.filters });

const applyFilters = (): void => {
    form.get('/app/manage/costs', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = '';
    form.category = '';
    form.status = 'active';
    form.sort = 'name';
    form.per_page = 25;
    applyFilters();
};

const formatMoney = (amount: string): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(Number(amount));

const vatSummary = (cost: CostRow): string => [
    cost.purchase_vat ? `Purchase ${cost.purchase_vat.rate}%` : null,
    cost.sales_vat ? `Sales ${cost.sales_vat.rate}%` : null,
    cost.overhead_vat ? `Overhead ${cost.overhead_vat.rate}%` : null,
].filter(Boolean).join(' · ') || `Legacy ${cost.vat_rate}%`;

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const archiveCost = (cost: CostRow): void => {
    if (!window.confirm(`Archive ${cost.name}? It will no longer be available for new transactions.`)) {
        return;
    }

    router.patch(`/app/manage/costs/${cost.id}/archive`, {}, { preserveScroll: true });
};

const restoreCost = (cost: CostRow): void => {
    router.patch(`/app/manage/costs/${cost.id}/restore`, {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Costs" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Costs</h1>
                <p class="mt-1 text-sm text-slate-500">Reusable cost items for vehicles, job cards and quotes.</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="rounded-md border border-h2o-100 bg-h2o-50 px-3 py-2 text-sm font-semibold text-h2o-900">
                    {{ costs.total.toLocaleString('en-IE') }} {{ filters.status }}
                </div>
                <Link v-if="page.props.auth.can.manage_costs" href="/app/manage/costs/create" class="h2o-button-primary">
                    <Plus :size="18" />
                    New cost
                </Link>
            </div>
        </div>

        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(18rem,1fr)_14rem_11rem_12rem_8rem_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <label for="cost-search" class="sr-only">Search costs</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input
                        id="cost-search"
                        v-model="form.search"
                        type="search"
                        placeholder="Search name, description or Xero code"
                        class="h2o-field block w-full pl-10"
                    >
                </div>

                <select v-model="form.category" aria-label="Cost category" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All categories ({{ category_counts.all ?? 0 }})</option>
                    <option v-for="category in categories" :key="category.value" :value="category.value">
                        {{ category.label }} ({{ category_counts[category.value] ?? 0 }})
                    </option>
                </select>

                <select v-model="form.status" aria-label="Cost status" class="h2o-field w-full" @change="applyFilters">
                    <option value="active">Active</option>
                    <option value="archived">Archived</option>
                </select>

                <select v-model="form.sort" aria-label="Sort costs" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="name">Name A-Z</option>
                    <option value="newest">Newest first</option>
                    <option value="amount_high">Highest amount</option>
                    <option value="amount_low">Lowest amount</option>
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

            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-white text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <SortableTableHeading class="px-5 py-3" column="name" label="Cost" />
                            <SortableTableHeading class="px-5 py-3" column="category" label="Category" />
                            <SortableTableHeading class="px-5 py-3 text-right" column="default_amount" label="Default net" />
                            <SortableTableHeading class="px-5 py-3" column="vat_rate" label="VAT defaults" />
                            <SortableTableHeading class="px-5 py-3" column="xero_code" label="Xero code" />
                            <SortableTableHeading class="px-5 py-3 text-right" column="usage_count" label="Used" />
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="cost in costs.data" :key="cost.id" class="hover:bg-h2o-50/40">
                            <td class="px-5 py-4">
                                <div class="font-semibold text-slate-900">{{ cost.name }}</div>
                                <div v-if="cost.is_internal_warranty" class="mt-1 inline-flex rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-800">Internal warranty</div>
                                <div class="mt-0.5 max-w-md truncate text-xs text-slate-500">{{ cost.description || 'No description' }}</div>
                            </td>
                            <td class="px-5 py-4">
                                <span class="whitespace-nowrap rounded-full border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-semibold text-h2o-800">
                                    {{ cost.category_label }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-800">{{ formatMoney(cost.default_amount) }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-xs text-slate-600">{{ vatSummary(cost) }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ cost.xero_code || '-' }}</td>
                            <td class="px-5 py-4 text-right text-slate-600">{{ cost.usage_count }}</td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-1.5">
                                    <Link
                                        v-if="cost.status === 'active'"
                                        :href="cost.edit_url"
                                        class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-h2o-300 hover:text-h2o-800"
                                        title="Edit cost"
                                    >
                                        <Pencil :size="17" />
                                        <span class="sr-only">Edit {{ cost.name }}</span>
                                    </Link>
                                    <button
                                        v-if="cost.status === 'active'"
                                        type="button"
                                        class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-amber-300 hover:text-amber-700"
                                        title="Archive cost"
                                        @click="archiveCost(cost)"
                                    >
                                        <Archive :size="17" />
                                        <span class="sr-only">Archive {{ cost.name }}</span>
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-emerald-300 hover:text-emerald-700"
                                        title="Restore cost"
                                        @click="restoreCost(cost)"
                                    >
                                        <Undo2 :size="17" />
                                        <span class="sr-only">Restore {{ cost.name }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="costs.data.length === 0">
                            <td colspan="7" class="px-5 py-14 text-center">
                                <ReceiptText class="mx-auto text-slate-300" :size="34" />
                                <div class="mt-3 font-semibold text-slate-700">No costs found</div>
                                <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-slate-100 md:hidden">
                <div v-for="cost in costs.data" :key="cost.id" class="p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="truncate font-semibold text-slate-900">{{ cost.name }}</div>
                            <div class="mt-1 text-xs font-semibold text-h2o-800">{{ cost.category_label }}</div>
                            <div v-if="cost.is_internal_warranty" class="mt-1 text-[11px] font-bold text-amber-700">Internal warranty</div>
                        </div>
                        <div class="whitespace-nowrap font-bold text-slate-900">{{ formatMoney(cost.default_amount) }}</div>
                    </div>
                    <div class="mt-3 flex items-center justify-between text-xs text-slate-500">
                        <span>{{ vatSummary(cost) }} | Used {{ cost.usage_count }} times</span>
                        <div class="flex gap-2">
                            <Link v-if="cost.status === 'active'" :href="cost.edit_url" class="h2o-button-secondary px-3 py-1.5">Edit</Link>
                            <button v-if="cost.status === 'active'" type="button" class="h2o-button-secondary px-3 py-1.5" @click="archiveCost(cost)">Archive</button>
                            <button v-else type="button" class="h2o-button-secondary px-3 py-1.5" @click="restoreCost(cost)">Restore</button>
                        </div>
                    </div>
                </div>
                <div v-if="costs.data.length === 0" class="px-4 py-14 text-center">
                    <ReceiptText class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No costs found</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500">
                    <template v-if="costs.total">Showing {{ costs.from }}-{{ costs.to }} of {{ costs.total }}</template>
                    <template v-else>No records</template>
                </div>
                <nav v-if="costs.last_page > 1" aria-label="Costs pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in costs.links" :key="link.label">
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
