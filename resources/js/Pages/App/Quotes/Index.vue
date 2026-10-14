<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, FileText, Plus, RotateCcw, Search } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface QuoteRow {
    id: number; document: string; document_date: string; lead: string; status: string; reference: string | null;
    type: 'sales' | 'service';
    net_total: string; vat_total: string; gross_total: string; line_count: number; document_count: number;
    salesperson: string; custom_fields: Record<string, string | null>; url: string;
}
interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedQuotes {
    data: QuoteRow[]; current_page: number; from: number | null; last_page: number;
    links: PaginationLink[]; to: number | null; total: number;
}
interface Filters {
    search: string; type: string; lead_id: number | null; status: string; date_from: string; date_to: string;
    sort: string; per_page: number;
}

const props = defineProps<{
    quotes: PaginatedQuotes;
    filters: Filters;
    summary: { total: number; drafts: number; issued: number; gross_total: string };
    list_view: ListViewConfig;
}>();
const page = usePage<AppPageProps>();
const form = useForm<Filters>({ ...props.filters });
const money = (value: string): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(Number(value));
const date = (value: string): string => new Intl.DateTimeFormat('en-IE', {
    day: '2-digit', month: 'short', year: 'numeric',
}).format(new Date(`${value}T12:00:00Z`));
const applyFilters = (): void => form.get('/app/quotes', { preserveState: true, preserveScroll: true, replace: true });
const clearFilters = (): void => {
    Object.assign(form, { search: '', type: '', lead_id: null, status: '', date_from: '', date_to: '', sort: 'newest', per_page: 25 });
    applyFilters();
};
const paginationLabel = (label: string): string => label.replace('&laquo; Previous', 'Previous').replace('Next &raquo;', 'Next');
const quoteRow = (row: object): QuoteRow => row as QuoteRow;
</script>

<template>
    <Head title="Quotes" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales</div>
                <h1 class="text-2xl font-bold text-slate-950">Quotes</h1>
                <p class="mt-1 text-sm text-slate-500">Lead quotations with stored net, VAT and gross calculations.</p>
            </div>
            <Link v-if="page.props.auth.can.create_quotes" href="/app/quotes/create" class="h2o-button-primary"><Plus :size="18" /> New quote</Link>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">All quotes</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.total }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Drafts</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.drafts }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Imported / issued</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.issued }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Quoted gross</div><div class="mt-1 text-xl font-bold text-slate-950">{{ money(summary.gross_total) }}</div></div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />
            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
                <div class="relative"><label for="quote-search" class="sr-only">Search quotes</label><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" /><input id="quote-search" v-model="form.search" type="search" placeholder="Quote, lead, vehicle or part" class="h2o-field block w-full pl-10"></div>
                <select v-model="form.status" aria-label="Quote status" class="h2o-field w-full" @change="applyFilters"><option value="">All statuses</option><option value="draft">Draft</option><option value="issued">Imported / issued</option></select>
                <select v-model="form.type" aria-label="Quote type" class="h2o-field w-full" @change="applyFilters"><option value="">All quote types</option><option value="sales">Sales</option><option value="service">Service</option></select>
                <input v-model="form.date_from" type="date" aria-label="From date" class="h2o-field w-full" @change="applyFilters">
                <input v-model="form.date_to" type="date" aria-label="To date" class="h2o-field w-full" @change="applyFilters">
                <select v-model="form.sort" aria-label="Sort quotes" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" /><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="lead">Lead A-Z</option><option value="gross_high">Highest total</option><option value="gross_low">Lowest total</option></select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters"><option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option></select>
                <div class="flex gap-2"><button type="submit" class="h2o-button-primary flex-1 xl:flex-none"><Search :size="17" /> Search</button><button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters"><RotateCcw :size="17" /><span class="xl:sr-only">Clear</span></button></div>
            </form>

            <ConfigurableListTable :columns="list_view.selected_columns" :rows="quotes.data" :row-label="(row) => quoteRow(row).document" :row-url="(row) => quoteRow(row).url">
                <template #cell-document="{ row }"><Link :href="quoteRow(row).url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ quoteRow(row).document }}</Link><div class="text-xs text-slate-500">{{ quoteRow(row).type === 'service' ? 'Service' : 'Sales' }}</div></template>
                <template #cell-document_date="{ row }">{{ date(quoteRow(row).document_date) }}</template>
                <template #cell-status="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="quoteRow(row).status === 'draft' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'">{{ quoteRow(row).status === 'draft' ? 'Draft' : 'Issued' }}</span></template>
                <template #cell-net_total="{ row }">{{ money(quoteRow(row).net_total) }}</template>
                <template #cell-vat_total="{ row }">{{ money(quoteRow(row).vat_total) }}</template>
                <template #cell-gross_total="{ row }"><strong>{{ money(quoteRow(row).gross_total) }}</strong></template>
                <template #empty><FileText class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No quotes found</div><div class="mt-1 text-sm text-slate-500">Create a quote from here or directly from an open lead.</div></template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="quote in quotes.data" :key="quote.id" :href="quote.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50"><div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-900"><FileText :size="19" /></div><div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ quote.document }} · {{ quote.lead }}</div><div class="truncate text-xs text-slate-500">{{ date(quote.document_date) }} · {{ money(quote.gross_total) }}</div></div><ChevronRight :size="17" class="text-slate-400" /></Link>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5"><div class="text-slate-500"><template v-if="quotes.total">Showing {{ quotes.from }}-{{ quotes.to }} of {{ quotes.total }}</template><template v-else>No records</template></div><nav v-if="quotes.last_page > 1" aria-label="Quote pagination" class="flex flex-wrap gap-1"><template v-for="link in quotes.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link><span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span></template></nav></div>
        </section>
    </DealerLayout>
</template>
