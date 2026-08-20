<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDownToLine, BadgePoundSterling, ChevronRight, Plus, ReceiptText, RotateCcw, Search } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface PurchaseRow {
    id: number;
    document: string;
    type: 'invoice' | 'credit_note';
    type_label: string;
    supplier: string;
    supplier_reference: string | null;
    document_date: string;
    net_total: string;
    vat_total: string;
    gross_total: string;
    line_count: number;
    xero_status: 'synced' | 'not_synced';
    status: string;
    custom_fields: Record<string, string | null>;
    url: string;
}

interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedPurchases {
    data: PurchaseRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}

interface Filters {
    search: string;
    type: string;
    xero: string;
    date_from: string;
    date_to: string;
    sort: 'newest' | 'oldest' | 'supplier' | 'gross_high' | 'gross_low';
    per_page: number;
}

const props = defineProps<{
    purchases: PaginatedPurchases;
    filters: Filters;
    summary: {
        invoices: number;
        credit_notes: number;
        invoice_gross: string;
        credit_gross: string;
        not_synced: number;
    };
    list_view: ListViewConfig;
}>();

const page = usePage<AppPageProps>();
const form = useForm<Filters>({ ...props.filters });

const money = (value: string): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(Number(value));

const date = (value: string): string => new Intl.DateTimeFormat('en-IE', {
    day: '2-digit', month: 'short', year: 'numeric',
}).format(new Date(`${value}T12:00:00Z`));

const applyFilters = (): void => {
    form.get('/app/parts/purchases', { preserveState: true, preserveScroll: true, replace: true });
};

const clearFilters = (): void => {
    Object.assign(form, {
        search: '', type: '', xero: '', date_from: '', date_to: '', sort: 'newest', per_page: 25,
    });
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');
const purchaseRow = (row: object): PurchaseRow => row as PurchaseRow;
</script>

<template>
    <Head title="Parts Purchases" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service / Parts</div>
                <h1 class="text-2xl font-bold text-slate-950">Parts Purchases</h1>
                <p class="mt-1 text-sm text-slate-500">Posted supplier invoices and credit notes with inventory movements.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link href="/app/parts/purchases/create?type=credit_note" class="h2o-button-secondary"><ReceiptText :size="18" /> Supplier credit note</Link>
                <Link href="/app/parts/purchases/create" class="h2o-button-primary"><Plus :size="18" /> Buy parts</Link>
            </div>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Purchase invoices</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.invoices }}</div><div class="mt-1 text-xs text-slate-500">{{ money(summary.invoice_gross) }} gross</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Supplier credits</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.credit_notes }}</div><div class="mt-1 text-xs text-slate-500">{{ money(summary.credit_gross) }} gross</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><ArrowDownToLine :size="15" /> Gross after credits</div><div class="mt-1 text-xl font-bold text-slate-950">{{ money(String(Number(summary.invoice_gross) - Number(summary.credit_gross))) }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><BadgePoundSterling :size="15" /> Not synced to Xero</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.not_synced }}</div></div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />
            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(15rem,1fr)_11rem_11rem_10rem_10rem_11rem_8rem_auto]" @submit.prevent="applyFilters">
                <div class="relative"><label for="purchase-search" class="sr-only">Search purchases</label><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" /><input id="purchase-search" v-model="form.search" type="search" placeholder="Supplier, reference or part" class="h2o-field block w-full pl-10"></div>
                <select v-model="form.type" aria-label="Document type" class="h2o-field w-full" @change="applyFilters"><option value="">All documents</option><option value="invoice">Purchase invoices</option><option value="credit_note">Credit notes</option></select>
                <select v-model="form.xero" aria-label="Xero status" class="h2o-field w-full" @change="applyFilters"><option value="">All Xero states</option><option value="synced">Synced</option><option value="not_synced">Not synced</option></select>
                <input v-model="form.date_from" type="date" aria-label="From date" class="h2o-field w-full" @change="applyFilters">
                <input v-model="form.date_to" type="date" aria-label="To date" class="h2o-field w-full" @change="applyFilters">
                <select v-model="form.sort" aria-label="Sort purchases" class="h2o-field w-full" @change="applyFilters"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="supplier">Supplier A-Z</option><option value="gross_high">Highest total</option><option value="gross_low">Lowest total</option></select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters"><option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option></select>
                <div class="flex gap-2"><button type="submit" class="h2o-button-primary flex-1 xl:flex-none"><Search :size="17" /> Search</button><button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters"><RotateCcw :size="17" /><span class="xl:sr-only">Clear</span></button></div>
            </form>

            <ConfigurableListTable :columns="list_view.selected_columns" :rows="purchases.data" :row-label="(row) => purchaseRow(row).document" :row-url="(row) => purchaseRow(row).url">
                <template #cell-document="{ row }"><Link :href="purchaseRow(row).url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ purchaseRow(row).document }}</Link></template>
                <template #cell-document_date="{ row }">{{ date(purchaseRow(row).document_date) }}</template>
                <template #cell-type="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="purchaseRow(row).type === 'credit_note' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-sky-200 bg-sky-50 text-sky-800'">{{ purchaseRow(row).type_label }}</span></template>
                <template #cell-net_total="{ row }">{{ money(purchaseRow(row).net_total) }}</template>
                <template #cell-vat_total="{ row }">{{ money(purchaseRow(row).vat_total) }}</template>
                <template #cell-gross_total="{ row }"><strong>{{ money(purchaseRow(row).gross_total) }}</strong></template>
                <template #cell-xero_status="{ row }">{{ purchaseRow(row).xero_status === 'synced' ? 'Synced' : 'Not synced' }}</template>
                <template #empty><ReceiptText class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No purchase documents found</div><div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div></template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="purchase in purchases.data" :key="purchase.id" :href="purchase.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-900"><ReceiptText :size="19" /></div>
                    <div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ purchase.document }} · {{ purchase.supplier }}</div><div class="truncate text-xs text-slate-500">{{ date(purchase.document_date) }} · {{ purchase.type_label }} · {{ money(purchase.gross_total) }}</div></div><ChevronRight :size="17" class="text-slate-400" />
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500"><template v-if="purchases.total">Showing {{ purchases.from }}-{{ purchases.to }} of {{ purchases.total }}</template><template v-else>No records</template></div>
                <nav v-if="purchases.last_page > 1" aria-label="Purchases pagination" class="flex flex-wrap gap-1"><template v-for="link in purchases.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link><span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span></template></nav>
            </div>
        </section>
    </DealerLayout>
</template>
