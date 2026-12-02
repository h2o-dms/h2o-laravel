<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { CarFront, ChevronRight, CircleDollarSign, RotateCcw, Search } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import DateRangePicker from '../../../Components/DateRangePicker.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface SaleRow { id:number; vehicle:string; stock_number:number|null; registration:string|null; date_sold:string; customer:string; invoice_price:number; balance_due:number; vat:number; discount:number; net_profit:number; gross_profit:number; salesperson:string|null; payment_method:string|null; days_in_stock:number; status:string; url:string }
interface PageLink { url:string|null; label:string; active:boolean }
interface SalesPage { data:SaleRow[]; current_page:number; from:number|null; last_page:number; links:PageLink[]; to:number|null; total:number }
interface Filters { search:string|null; status:string|null; date_from:string|null; date_to:string|null; sort: string; per_page:number }
interface Option { value:string; label:string }
const props = defineProps<{ sales:SalesPage; filters:Filters; statuses:Option[]; summary:{total:number;sold:number;awaiting_invoice:number;awaiting_approval:number;cancelled:number;gross_sales:number}; list_view:ListViewConfig }>();
const page = usePage<AppPageProps>();
const form = useForm({ search:props.filters.search || '', status:props.filters.status || '', date_from:props.filters.date_from || '', date_to:props.filters.date_to || '', sort:props.filters.sort, per_page:props.filters.per_page });
const money = (value:number):string => new Intl.NumberFormat('en-IE',{style:'currency',currency:page.props.dealer?.currency||'EUR'}).format(value);
const apply = ():void => form.get('/app/sold-stock',{preserveState:true,preserveScroll:true,replace:true});
const clear = ():void => { Object.assign(form,{search:'',status:'',date_from:'',date_to:'',sort:'newest',per_page:25}); apply(); };
const label = (value:string):string => value.replace('&laquo; Previous','Previous').replace('Next &raquo;','Next');
const row = (value:object):SaleRow => value as SaleRow;
</script>

<template>
    <Head title="Sold Stock" />
    <DealerLayout>
        <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales</div><h1 class="text-2xl font-bold text-slate-950">Sold Stock</h1><p class="mt-1 text-sm text-slate-500">Vehicle sales, approvals and invoices awaiting completion.</p></div>
        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
            <div v-for="item in [{label:'All sales',value:summary.total},{label:'Sold',value:summary.sold},{label:'Awaiting invoice',value:summary.awaiting_invoice},{label:'Awaiting approval',value:summary.awaiting_approval},{label:'Cancelled',value:summary.cancelled}]" :key="item.label" class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</div><div class="mt-1 text-xl font-bold text-slate-950">{{ item.value }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm"><div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><CircleDollarSign :size="15" /> Sold gross</div><div class="mt-1 text-xl font-bold text-slate-950">{{ money(summary.gross_sales) }}</div></div>
        </div>
        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />
            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-[minmax(15rem,1fr)_10rem_17rem_11rem_8rem_auto]" @submit.prevent="apply">
                <div class="relative"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" /><input v-model="form.search" type="search" placeholder="Vehicle, reg, customer or salesperson" class="h2o-field w-full pl-10"></div>
                <select v-model="form.status" class="h2o-field" aria-label="Sale status" @change="apply"><option value="">All statuses</option><option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option></select>
                <DateRangePicker v-model:from="form.date_from" v-model:to="form.date_to" @change="apply" />
                <select v-model="form.sort" class="h2o-field" aria-label="Sort" @change="apply"><ColumnSortOption :sort="form.sort" /><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="price_desc">Highest price</option><option value="price_asc">Lowest price</option></select>
                <select v-model="form.per_page" class="h2o-field" aria-label="Rows" @change="apply"><option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option><option :value="200">200 rows</option></select>
                <div class="flex gap-2"><button class="h2o-button-primary" type="submit"><Search :size="17" /> Search</button><button class="h2o-button-secondary px-3" type="button" title="Clear filters" @click="clear"><RotateCcw :size="17" /></button></div>
            </form>
            <ConfigurableListTable :columns="list_view.selected_columns" :rows="sales.data" :row-label="value => row(value).vehicle" :row-url="value => row(value).url">
                <template #cell-vehicle="{row:value}"><Link :href="row(value).url" class="font-bold text-h2o-800">{{ row(value).vehicle }}</Link></template>
                <template #cell-invoice_price="{row:value}"><strong>{{ money(row(value).invoice_price) }}</strong></template><template #cell-balance_due="{row:value}">{{ money(row(value).balance_due) }}</template><template #cell-vat="{row:value}">{{ money(row(value).vat) }}</template><template #cell-discount="{row:value}">{{ money(row(value).discount) }}</template><template #cell-net_profit="{row:value}">{{ money(row(value).net_profit) }}</template><template #cell-gross_profit="{row:value}">{{ money(row(value).gross_profit) }}</template>
                <template #empty><CarFront class="mx-auto text-slate-300" :size="34" /><div class="mt-3 font-semibold text-slate-700">No vehicle sales found</div></template>
            </ConfigurableListTable>
            <div class="divide-y divide-slate-100 md:hidden"><Link v-for="sale in sales.data" :key="sale.id" :href="sale.url" class="flex items-center gap-3 px-4 py-3.5"><div class="grid size-10 place-items-center rounded-md bg-h2o-50 text-h2o-800"><CarFront :size="19" /></div><div class="min-w-0 flex-1"><div class="truncate font-bold text-slate-900">{{ sale.vehicle }}</div><div class="truncate text-xs text-slate-500">{{ sale.registration }} · {{ sale.customer }} · {{ money(sale.invoice_price) }}</div></div><ChevronRight :size="17" class="text-slate-400" /></Link></div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm"><div class="text-slate-500">{{ sales.total ? `Showing ${sales.from}-${sales.to} of ${sales.total}` : 'No records' }}</div><nav v-if="sales.last_page>1" class="flex flex-wrap gap-1"><template v-for="link in sales.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 font-semibold" :class="link.active?'border-h2o-800 bg-h2o-800 text-white':'border-slate-300 bg-white text-slate-600'">{{ label(link.label) }}</Link><span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 px-3 text-slate-400">{{ label(link.label) }}</span></template></nav></div>
        </section>
    </DealerLayout>
</template>
