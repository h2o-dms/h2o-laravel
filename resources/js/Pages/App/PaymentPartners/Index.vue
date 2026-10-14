<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { BadgePoundSterling, ChevronRight, CreditCard, Plus, RotateCcw, Search, ShieldCheck } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';

interface PaymentPartnerRow {
    id: number;
    payment_partner: string;
    name: string;
    email: string | null;
    phone_number: string | null;
    capability: string;
    supports_sales_finance: boolean;
    supports_warranty_claims: boolean;
    xero_status: 'linked' | 'not_linked';
    status: 'active' | 'archived';
    warranty_job_cards: number;
    custom_fields: Record<string, string | null>;
    url: string;
}

interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedPartners {
    data: PaymentPartnerRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}
interface Filters {
    search: string;
    capability: string;
    xero: string;
    status: 'active' | 'archived';
    sort: string;
    per_page: number;
}

const props = defineProps<{
    payment_partners: PaginatedPartners;
    filters: Filters;
    summary: { active: number; standard: number; sales_finance: number; warranty: number; archived: number };
    list_view: ListViewConfig;
}>();

const form = useForm<Filters>({ ...props.filters });
const applyFilters = (): void => {
    form.get('/app/manage/payment-partners', { preserveState: true, preserveScroll: true, replace: true });
};
const clearFilters = (): void => {
    Object.assign(form, { search: '', capability: '', xero: '', status: 'active', sort: 'name', per_page: 25 });
    applyFilters();
};
const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');
const partnerRow = (row: object): PaymentPartnerRow => row as PaymentPartnerRow;
</script>

<template>
    <Head title="Payment Partners" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Payment Partners</h1>
                <p class="mt-1 text-sm text-slate-500">Payment methods, sales finance companies and warranty claim providers.</p>
            </div>
            <Link href="/app/manage/payment-partners/create" class="h2o-button-primary"><Plus :size="18" /> New payment partner</Link>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Active partners</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.active }}</div><div class="mt-1 text-xs text-slate-500">{{ summary.standard }} standard payment methods</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><BadgePoundSterling :size="15" /> Sales finance</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.sales_finance }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><ShieldCheck :size="15" /> Warranty claims</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.warranty }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">Archived</div><div class="mt-1 text-xl font-bold text-slate-950">{{ summary.archived }}</div></div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />
            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(15rem,1fr)_13rem_11rem_10rem_11rem_8rem_auto]" @submit.prevent="applyFilters">
                <div class="relative"><label for="partner-search" class="sr-only">Search payment partners</label><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" /><input id="partner-search" v-model="form.search" type="search" placeholder="Name, email or phone" class="h2o-field block w-full pl-10"></div>
                <select v-model="form.capability" aria-label="Partner capability" class="h2o-field w-full" @change="applyFilters"><option value="">All capabilities</option><option value="standard">Standard payment</option><option value="sales_finance">Sales finance</option><option value="warranty">Warranty claims</option><option value="both">Finance and warranty</option></select>
                <select v-model="form.xero" aria-label="Xero contact" class="h2o-field w-full" @change="applyFilters"><option value="">All Xero states</option><option value="linked">Linked</option><option value="not_linked">Not linked</option></select>
                <select v-model="form.status" aria-label="Partner status" class="h2o-field w-full" @change="applyFilters"><option value="active">Active</option><option value="archived">Archived</option></select>
                <select v-model="form.sort" aria-label="Sort partners" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" /><option value="name">Name A-Z</option><option value="newest">Newest first</option><option value="capability">Capability</option></select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters"><option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option></select>
                <div class="flex gap-2"><button type="submit" class="h2o-button-primary flex-1 xl:flex-none"><Search :size="17" /> Search</button><button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters"><RotateCcw :size="17" /><span class="xl:sr-only">Clear</span></button></div>
            </form>

            <ConfigurableListTable :columns="list_view.selected_columns" :rows="payment_partners.data" :row-label="(row) => partnerRow(row).name" :row-url="(row) => partnerRow(row).url">
                <template #cell-payment_partner="{ row }"><Link :href="partnerRow(row).url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ partnerRow(row).name }}</Link></template>
                <template #cell-capability="{ row }">{{ partnerRow(row).capability }}</template>
                <template #cell-supports_sales_finance="{ row }">{{ partnerRow(row).supports_sales_finance ? 'Enabled' : 'No' }}</template>
                <template #cell-supports_warranty_claims="{ row }">{{ partnerRow(row).supports_warranty_claims ? 'Enabled' : 'No' }}</template>
                <template #cell-xero_status="{ row }">{{ partnerRow(row).xero_status === 'linked' ? 'Linked' : 'Not linked' }}</template>
                <template #cell-status="{ row }"><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="partnerRow(row).status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ partnerRow(row).status }}</span></template>
                <template #empty><CreditCard class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No payment partners found</div><div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div></template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="partner in payment_partners.data" :key="partner.id" :href="partner.url" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50"><div class="grid size-10 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-900"><CreditCard :size="19" /></div><div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ partner.name }}</div><div class="truncate text-xs text-slate-500">{{ partner.capability }} · {{ partner.xero_status === 'linked' ? 'Xero linked' : 'No Xero contact' }}</div></div><ChevronRight :size="17" class="text-slate-400" /></Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5"><div class="text-slate-500"><template v-if="payment_partners.total">Showing {{ payment_partners.from }}-{{ payment_partners.to }} of {{ payment_partners.total }}</template><template v-else>No records</template></div><nav v-if="payment_partners.last_page > 1" aria-label="Payment partners pagination" class="flex flex-wrap gap-1"><template v-for="link in payment_partners.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link><span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span></template></nav></div>
        </section>
    </DealerLayout>
</template>
