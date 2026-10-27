<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { computed, ref, toRef, watch } from 'vue';
import { Head, Link, useForm, usePage, useRemember } from '@inertiajs/vue3';
import { ArrowDownToLine, ArrowUpFromLine, ChevronRight, FileText, Search, TriangleAlert } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface DocumentRow { id: number; document: string; direction: 'receivable' | 'payable'; direction_label: string; type: 'invoice' | 'credit_note' | 'quote'; type_label: string; source_label: string; counterparty: string; reference: string | null; document_date: string; currency: string; net_total: string; vat_total: string; gross_total: string; line_count: number; xero_status: string; url: string }
interface PaginationLink { url: string | null; label: string; active: boolean }
interface Documents { data: DocumentRow[]; links: PaginationLink[]; total: number; from: number | null; to: number | null; last_page: number }
interface SourceRow { id: number; date: string | null; name: string; make?: string | null; model?: string | null; registration?: string | null; reference?: string | null; amount: string; status: string; completed_by?: string | null; completed_date?: string | null; xero?: string | null; line_count?: number; document?: string; url: string; invoice_url?: string | null }
interface SourceRows { data: SourceRow[]; links: PaginationLink[]; total: number; from: number | null; to: number | null; last_page: number }
interface Filters { category: 'documents' | 'vehicles' | 'services' | 'part_sales' | 'part_purchases' | 'lead_quotes'; search: string; direction: string; type: string; source: string; xero: string; date_from: string; date_to: string; sort: string; per_page: number }

const props = defineProps<{ documents: Documents | null; source_rows: SourceRows | null; filters: Filters; summary: { receivable_documents: number; payable_documents: number; receivable_gross: string; payable_gross: string; not_synced: number } }>();
const page = usePage<AppPageProps>();
const selectedInvoices = toRef(useRemember<number[]>([], `invoice-selection:${page.props.auth.user?.id}:${page.props.dealer?.id}`));
watch(() => [props.filters.category, page.props.dealer?.id], () => selectedInvoices.value = []);
const batchType = computed(() => ({ documents: 'document', vehicles: 'vehicle_sale', services: 'job_card', part_sales: 'part_sale', part_purchases: 'part_purchase', lead_quotes: '' })[props.filters.category]);
const batchUrl = computed(() => '/app/invoice-pdf/batch?' + selectedInvoices.value.map((id, i) => `items[${i}][type]=${batchType.value}&items[${i}][id]=${id}`).join('&'));

const excelUrl = computed(() => '/app/manage/invoices/export.xlsx?' + (page.url.split('?')[1] ?? ''));
const form = useForm({ ...props.filters });
const applyFilters = (): void => form.get('/app/manage/invoices', { preserveState: true, preserveScroll: true, replace: true });
const selectCategory = (category: Filters['category']): void => { form.category = category; form.sort = 'newest'; applyFilters(); };
const categories: { key: Filters['category']; label: string }[] = [{ key: 'vehicles', label: 'Vehicles' }, { key: 'services', label: 'Services' }, { key: 'part_sales', label: 'Parts Sales' }, { key: 'part_purchases', label: 'Parts Purchases' }, { key: 'lead_quotes', label: 'Lead Quotes' }, { key: 'documents', label: 'All documents' }];
const documentRows = computed(() => props.documents?.data ?? []);
const sourceRows = computed(() => props.source_rows?.data ?? []);
const listing = computed(() => props.filters.category === 'documents' ? props.documents : props.source_rows);
const isPartsCategory = computed(() => props.filters.category === 'part_sales' || props.filters.category === 'part_purchases');
const money = (value: string, currency?: string): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency || page.props.dealer?.currency || 'EUR' }).format(Number(value));
const date = (value: string | null): string => value ? new Intl.DateTimeFormat('en-IE', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(`${value}T12:00:00Z`)) : '—';
const paginationLabel = (label: string): string => label.replace('&laquo;', '').replace('&raquo;', '').replace('Previous', 'Prev').trim();
</script>

<template>
    <Head title="Invoices" />
    <DealerLayout>
        <div class="mb-4 flex flex-wrap items-center justify-end gap-3"><p v-if="page.props.errors.export" role="alert" class="text-sm text-red-700">{{ page.props.errors.export }}</p><a :href="excelUrl" class="h2o-button-secondary">Download Excel</a></div>
        <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Invoices</h1><p class="mt-1 text-sm text-slate-500">Vehicle and parts sales, service work, purchases and quotes.</p></div>

        <nav class="mt-6 flex flex-wrap gap-2" aria-label="Invoice listings">
            <button v-for="category in categories" :key="category.key" type="button" class="rounded-lg border px-4 py-2 text-sm font-semibold" :class="form.category === category.key ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-h2o-400'" :aria-pressed="form.category === category.key" @click="selectCategory(category.key)">{{ category.label }}</button>
        </nav>

        <div v-if="form.category === 'documents'" class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><ArrowUpFromLine :size="15" /> Sales documents</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.receivable_documents }}</div><div class="text-xs text-slate-500">{{ money(summary.receivable_gross) }} net of credits</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><ArrowDownToLine :size="15" /> Purchase documents</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.payable_documents }}</div><div class="text-xs text-slate-500">{{ money(summary.payable_gross) }} net of credits</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm sm:col-span-2 xl:col-span-3"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><TriangleAlert :size="15" /> Awaiting Xero</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.not_synced }}</div><div class="text-xs text-slate-500">Includes imported and newly posted documents not yet transferred.</div></div>
        </div>

        <form class="mt-5 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-2 xl:grid-cols-8" @submit.prevent="applyFilters">
            <div class="relative md:col-span-2 xl:col-span-2"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" /><input v-model="form.search" type="search" :placeholder="form.category === 'lead_quotes' ? 'Lead, quote number or reference' : form.category === 'part_sales' ? 'Customer, part or reference' : form.category === 'part_purchases' ? 'Supplier, amount or reference' : form.category === 'documents' ? 'Counterparty, reference or line' : 'Customer, vehicle or Xero reference'" class="h2o-field w-full pl-10"></div>
            <select v-if="form.category === 'documents'" v-model="form.direction" class="h2o-field w-full" aria-label="Direction"><option value="">Sales and purchases</option><option value="receivable">Sales</option><option value="payable">Purchases</option></select>
            <select v-if="form.category === 'documents'" v-model="form.type" class="h2o-field w-full" aria-label="Document type"><option value="">All document types</option><option value="invoice">Invoices</option><option value="credit_note">Credit notes</option><option value="quote">Quotes</option></select>
            <select v-if="form.category === 'documents'" v-model="form.source" class="h2o-field w-full" aria-label="Source"><option value="">All sources</option><option value="vehicle_sale">Vehicle sales</option><option value="vehicle_sale_credit_note">Vehicle credit notes</option><option value="job_card">Services</option><option value="job_card_credit_note">Service credit notes</option><option value="part_sale">Parts sales</option><option value="part_purchase">Parts purchases</option><option value="overhead">Overheads</option><option value="vehicle_supplier_credit_note">Vehicle supplier returns</option></select>
            <select v-if="form.category === 'documents'" v-model="form.xero" class="h2o-field w-full" aria-label="Xero status"><option value="">All Xero states</option><option value="synced">Synced</option><option value="not_synced">Not synced</option><option value="failed">Failed</option><option value="unknown">Unconfirmed</option></select>
            <input v-model="form.date_from" type="date" class="h2o-field w-full" aria-label="From date"><input v-model="form.date_to" type="date" class="h2o-field w-full" aria-label="To date">
            <div class="flex gap-2 md:col-span-2 xl:col-span-8"><select v-model="form.sort" class="h2o-field max-w-48" aria-label="Sort"><ColumnSortOption :sort="form.sort" /><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="counterparty">{{ form.category === 'lead_quotes' ? 'Lead' : 'Counterparty' }} A-Z</option><option value="gross_high">Highest total</option><option value="gross_low">Lowest total</option></select><button class="h2o-button-primary">Apply filters</button></div>
        </form>

        <div v-if="batchType" class="mt-5 flex flex-wrap items-center gap-3"><a v-if="selectedInvoices.length" :href="batchUrl" target="_blank" rel="noopener" class="h2o-button-primary">Download selected PDFs ({{ selectedInvoices.length }})</a><span class="text-sm text-slate-500">Select up to 50 issued invoices or credit notes.</span></div>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div v-if="filters.category === 'documents'" class="overflow-x-auto">
                <table class="min-w-[1050px] w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><th class="px-3 py-3">Select</th><SortableTableHeading class="px-5 py-3" column="document" label="Document" /><SortableTableHeading class="px-4 py-3" column="counterparty" label="Counterparty" /><SortableTableHeading class="px-4 py-3" column="source" label="Source" /><SortableTableHeading class="px-4 py-3" column="document_date" label="Date" /><SortableTableHeading class="px-4 py-3 text-right" column="net_total" label="Net" /><SortableTableHeading class="px-4 py-3 text-right" column="vat_total" label="VAT" /><SortableTableHeading class="px-4 py-3 text-right" column="gross_total" label="Gross" /><SortableTableHeading class="px-4 py-3" column="xero_status" label="Xero" /><th class="w-10"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100"><tr v-for="document in documentRows" :key="document.id" class="hover:bg-h2o-50/40"><td class="px-3 py-3"><input v-if="document.type !== 'quote'" v-model="selectedInvoices" :value="document.id" type="checkbox" :aria-label="`Select ${document.document}`" :disabled="selectedInvoices.length >= 50 && !selectedInvoices.includes(document.id)" /></td><td class="px-5 py-3"><Link :href="document.url" class="font-bold text-h2o-900">{{ document.document }}</Link><div class="mt-1"><span class="rounded border px-2 py-0.5 text-xs font-semibold" :class="document.type === 'credit_note' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-sky-200 bg-sky-50 text-sky-800'">{{ document.type_label }}</span></div></td><td class="px-4 py-3"><div class="font-semibold text-slate-800">{{ document.counterparty }}</div><div class="text-xs text-slate-500">{{ document.reference || 'No reference' }}</div></td><td class="px-4 py-3 text-slate-600">{{ document.source_label }}</td><td class="px-4 py-3 text-slate-600">{{ date(document.document_date) }}</td><td class="px-4 py-3 text-right text-slate-700">{{ money(document.net_total, document.currency) }}</td><td class="px-4 py-3 text-right text-slate-700">{{ money(document.vat_total, document.currency) }}</td><td class="px-4 py-3 text-right font-bold text-slate-900">{{ money(document.gross_total, document.currency) }}</td><td class="px-4 py-3"><span class="rounded-full px-2 py-1 text-xs font-semibold" :class="document.xero_status === 'synced' ? 'bg-emerald-50 text-emerald-700' : document.xero_status === 'failed' ? 'bg-red-50 text-red-700' : 'bg-slate-100 text-slate-600'">{{ document.xero_status.replace('_', ' ') }}</span></td><td><Link :href="document.url" class="text-slate-400 hover:text-h2o-800"><ChevronRight :size="18" /></Link></td></tr></tbody>
                </table>
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-[1050px] w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr>
                        <th v-if="batchType" class="px-3 py-3">Select</th><SortableTableHeading class="px-5 py-3" column="record" :label="filters.category === 'lead_quotes' ? 'Quote number' : isPartsCategory ? 'Document' : 'Record'" />
                        <SortableTableHeading class="px-4 py-3" column="date" label="Date" /><SortableTableHeading class="px-4 py-3" column="name" :label="filters.category === 'lead_quotes' ? 'Lead' : filters.category === 'part_purchases' ? 'Supplier' : 'Customer'" />
                        <template v-if="filters.category === 'lead_quotes'"><SortableTableHeading class="px-4 py-3 text-right" column="line_count" label="Line items" /><SortableTableHeading class="px-4 py-3" column="completed_by" label="Created by" /><SortableTableHeading class="px-4 py-3" column="completed_date" label="Updated" /></template>
                        <template v-else-if="isPartsCategory"><SortableTableHeading class="px-4 py-3" column="reference" label="Reference" /><SortableTableHeading class="px-4 py-3 text-right" column="line_count" label="Line items" /><SortableTableHeading class="px-4 py-3" column="completed_by" label="Created by" /><SortableTableHeading class="px-4 py-3" column="completed_date" label="Completed" /><SortableTableHeading class="px-4 py-3" column="xero" label="Xero" /></template>
                        <template v-else><SortableTableHeading class="px-4 py-3" column="make" label="Make" /><SortableTableHeading class="px-4 py-3" column="model" label="Model" /><SortableTableHeading class="px-4 py-3" column="registration" label="Registration" /><SortableTableHeading v-if="filters.category === 'vehicles'" class="px-4 py-3" column="completed_by" label="Completed by" /><SortableTableHeading class="px-4 py-3" column="xero" label="Xero" /></template>
                        <SortableTableHeading class="px-4 py-3 text-right" column="amount" label="Amount" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" /><th class="px-4 py-3">{{ filters.category === 'lead_quotes' ? 'Details' : isPartsCategory ? 'View' : 'Invoice' }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100"><tr v-for="row in sourceRows" :key="row.id" class="hover:bg-h2o-50/40">
                        <td v-if="batchType" class="px-3 py-3"><input v-if="(filters.category === 'vehicles' && row.status === 'sold') || (filters.category === 'services' && row.status === 'closed') || (isPartsCategory && ['invoiced', 'credited', 'purchase invoice', 'credit note'].includes(row.status))" v-model="selectedInvoices" :value="row.id" type="checkbox" :aria-label="`Select record ${row.id}`" :disabled="selectedInvoices.length >= 50 && !selectedInvoices.includes(row.id)" /></td><td class="px-5 py-3"><Link :href="row.url" class="font-bold text-h2o-900">{{ row.document || (filters.category === 'vehicles' ? `Sale #${row.id}` : `Job card #${row.id}`) }}</Link></td>
                        <td class="px-4 py-3 text-slate-600">{{ date(row.date) }}</td><td class="px-4 py-3 font-semibold text-slate-800">{{ row.name }}</td>
                        <template v-if="filters.category === 'lead_quotes'"><td class="px-4 py-3 text-right">{{ row.line_count }}</td><td class="px-4 py-3">{{ row.completed_by || '—' }}</td><td class="px-4 py-3">{{ date(row.completed_date ?? null) }}</td></template>
                        <template v-else-if="isPartsCategory"><td class="px-4 py-3">{{ row.reference || '—' }}</td><td class="px-4 py-3 text-right">{{ row.line_count }}</td><td class="px-4 py-3">{{ row.completed_by || '—' }}</td><td class="px-4 py-3">{{ date(row.completed_date ?? null) }}</td><td class="px-4 py-3">{{ row.xero || '—' }}</td></template>
                        <template v-else><td class="px-4 py-3">{{ row.make || '—' }}</td><td class="px-4 py-3">{{ row.model || '—' }}</td><td class="px-4 py-3">{{ row.registration || '—' }}</td><td v-if="filters.category === 'vehicles'" class="px-4 py-3">{{ row.completed_by || '—' }}</td><td class="px-4 py-3">{{ row.xero || '—' }}</td></template>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">{{ money(row.amount) }}</td><td class="px-4 py-3 capitalize text-slate-600">{{ row.status }}</td>
                        <td class="px-4 py-3"><Link v-if="row.invoice_url" :href="row.invoice_url" class="font-semibold text-h2o-800 hover:underline">View document</Link><Link v-else :href="row.url" class="font-semibold text-h2o-800 hover:underline">View {{ filters.category === 'lead_quotes' || row.status === 'quoted' ? 'quote' : 'record' }}</Link></td>
                    </tr></tbody>
                </table>
            </div>
            <div v-if="!listing?.total" class="p-12 text-center"><FileText class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No {{ filters.category === 'documents' ? 'financial documents' : filters.category === 'lead_quotes' ? 'lead quotes' : filters.category }} found</div></div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm"><div class="text-slate-500"><template v-if="listing?.total">Showing {{ listing.from }}-{{ listing.to }} of {{ listing.total }}</template><template v-else>No records</template></div><nav v-if="listing && listing.last_page > 1" class="flex flex-wrap gap-1"><template v-for="link in listing.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600'">{{ paginationLabel(link.label) }}</Link></template></nav></div>
        </section>
    </DealerLayout>
</template>
