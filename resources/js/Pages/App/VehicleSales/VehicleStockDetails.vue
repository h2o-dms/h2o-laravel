<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CarFront, ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import CustomFieldsDisplay from '../../../Components/CustomFieldsDisplay.vue';
import VehicleWebsiteDetails, { type WebsiteDetails } from '../../../Components/VehicleWebsiteDetails.vue';
import type { AppPageProps } from '../../../types/page';

interface StockRecord {
    id: number; display_name: string; registration: string; stock_number: number; status_label: string;
    image: string | null; date_bought: string | null; days_in_stock: number | null;
    vehicle_category: string | null; stock_list: string | null; retail_price: number;
    year: number | null; first_reg: string | null; original_registration: string | null;
    odometer: number | null; odometer_type: string | null; chassis: string | null; reg_book: string | null;
    colour: string | null; engine: string | null; emissions: string | null; body: string | null;
    fuel: string | null; transmission: string | null; owners: string | null; doors: string | null;
    seats: string | null; bhp: string | null; mpg: string | null; road_tax: string | null;
    tax_class: string | null; nct_expiry: string | null; key_location_text: string | null;
    price_check: string | null; last_price_check: string | null;
    ready_for_sale: boolean; advertise: boolean; imported: boolean; trade_in: boolean;
    vehicle_description: string | null; added_by: string | null; created_date: string | null;
    website: WebsiteDetails;
    import_data: Record<string, string | number | null>; custom_fields: Record<string, unknown>;
    purchase: {
        date_purchased: string | null; supplier: { name: string; url: string | null } | null;
        vat_type: { name: string; rate: number; scheme: string } | null;
        price_excluding_vat: number; vat_content: number; price_including_vat: number;
        applied_costs_excluding_vat: number; applied_costs_vat: number; applied_costs_including_vat: number;
        cost_excluding_taxes: number; cost_including_taxes: number; xero_purchase_id: string | null;
    } | null;
    accounting: { stocking_balance: number | null; vehicle_equity: number | null } | null;
    applied_costs: Array<{ id: number; name: string; description: string | null; date_applied: string | null; net_amount: string; vat_amount: string; gross_amount: string }>;
    job_cards: Array<{ id: number; number: number; date: string | null; status_label: string; total: number }>;
    documents: Array<{ id: number; name: string; created_at: string | null; download_url: string }>;
    viewed_by_leads: Array<{ id: number; name: string; url: string; status_label: string }>;
    notes: Array<{ id: number; content: string; author: string; created_at: string | null }>;
    supplier_credit_note: { document: string | null; reason: string; url: string | null } | null;
}

const props = defineProps<{ vehicle: StockRecord; saleDate: string | null; saleStatus: string; vehicleUrl: string }>();
const page = usePage<AppPageProps>();
const money = (value: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency', currency: page.props.dealer?.currency || 'EUR',
}).format(value || 0);
const date = (value: string | null): string => value ? new Intl.DateTimeFormat('en-IE', {
    dateStyle: 'medium', timeZone: 'Europe/Dublin',
}).format(new Date(value)) : '-';
const value = (item: unknown): string => item === null || item === undefined || item === '' ? '-' : String(item);
const specs = computed(() => [
    ['Registration', props.vehicle.registration], ['Stock number', props.vehicle.stock_number],
    ['Vehicle category', props.vehicle.vehicle_category], ['Stock list', props.vehicle.stock_list],
    ['Registration year', props.vehicle.year], ['First registration', date(props.vehicle.first_reg)],
    ['Original registration', props.vehicle.original_registration],
    ['Odometer', props.vehicle.odometer === null ? null : `${props.vehicle.odometer.toLocaleString('en-IE')} ${props.vehicle.odometer_type || ''}`],
    ['Chassis / VIN', props.vehicle.chassis], ['Reg book', props.vehicle.reg_book],
    ['Fuel', props.vehicle.fuel], ['Engine CC', props.vehicle.engine], ['BHP', props.vehicle.bhp],
    ['CO2 emissions', props.vehicle.emissions], ['Colour', props.vehicle.colour],
    ['Body', props.vehicle.body], ['Transmission', props.vehicle.transmission],
    ['Owners', props.vehicle.owners], ['Doors', props.vehicle.doors], ['Seats', props.vehicle.seats],
    ['MPG', props.vehicle.mpg], ['Road tax', props.vehicle.road_tax], ['Tax class', props.vehicle.tax_class],
    ['NCT expiry', date(props.vehicle.nct_expiry)], ['Key location', props.vehicle.key_location_text],
    ['Price checker', props.vehicle.price_check], ['Last price check', date(props.vehicle.last_price_check)],
    ['Ready for sale', props.vehicle.ready_for_sale ? 'Yes' : 'No'],
    ['Advertised', props.vehicle.advertise ? 'Yes' : 'No'],
    ['Imported', props.vehicle.imported ? 'Yes' : 'No'], ['Trade in', props.vehicle.trade_in ? 'Yes' : 'No'],
    ['Added by', props.vehicle.added_by], ['Added at', date(props.vehicle.created_date)],
]);
const purchaseRows = computed(() => props.vehicle.purchase ? [
    ['Purchase excluding VAT', props.vehicle.purchase.price_excluding_vat],
    ['Purchase VAT', props.vehicle.purchase.vat_content],
    ['Purchase including VAT', props.vehicle.purchase.price_including_vat],
    ['Applied costs excluding VAT', props.vehicle.purchase.applied_costs_excluding_vat],
    ['Applied costs VAT', props.vehicle.purchase.applied_costs_vat],
    ['Applied costs including VAT', props.vehicle.purchase.applied_costs_including_vat],
    ['Total cost excluding taxes', props.vehicle.purchase.cost_excluding_taxes],
    ['Total cost including taxes', props.vehicle.purchase.cost_including_taxes],
] as const : []);
</script>

<template>
    <section id="vehicle-record" class="mt-6 space-y-5 scroll-mt-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><div class="text-xs font-bold uppercase text-h2o-700">Vehicle record</div><h2 class="mt-1 text-xl font-bold text-slate-950">Vehicle &amp; stock history</h2></div>
            <Link :href="vehicleUrl" class="h2o-button-secondary"><ExternalLink :size="16" /> Open full vehicle record</Link>
        </div>

        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="grid md:grid-cols-[16rem_minmax(0,1fr)]">
                <div class="relative grid min-h-52 place-items-center overflow-hidden bg-slate-100 text-slate-300"><CarFront :size="58" :stroke-width="1.4" /><img v-if="vehicle.image" :src="vehicle.image" :alt="vehicle.display_name" class="absolute inset-0 size-full object-cover" @error="($event.target as HTMLImageElement).classList.add('hidden')"></div>
                <div class="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="item in [
                        { label: 'Purchased', value: date(vehicle.date_bought) },
                        { label: saleStatus === 'sold' ? 'Sold' : 'Sale date', value: date(saleDate) },
                        { label: 'Time in stock', value: vehicle.days_in_stock === null ? '-' : `${vehicle.days_in_stock} days` },
                        { label: 'Listed retail price', value: money(vehicle.retail_price) },
                        { label: 'Vehicle status', value: vehicle.status_label },
                        { label: 'Category', value: vehicle.vehicle_category || '-' },
                    ]" :key="item.label" class="bg-white p-4"><div class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</div><div class="mt-2 text-base font-bold text-slate-900">{{ item.value }}</div></div>
                </div>
            </div>
        </div>

        <div class="grid gap-5 xl:grid-cols-2">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <h3 class="border-b px-5 py-4 font-bold text-slate-900">Vehicle details</h3>
                <dl class="grid gap-px bg-slate-200 sm:grid-cols-2"><div v-for="item in specs" :key="String(item[0])" class="bg-white px-5 py-3"><dt class="text-xs font-bold uppercase text-slate-500">{{ item[0] }}</dt><dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ value(item[1]) }}</dd></div></dl>
                <div v-if="vehicle.vehicle_description" class="border-t px-5 py-4"><div class="text-xs font-bold uppercase text-slate-500">Description</div><p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ vehicle.vehicle_description }}</p></div>
                <div v-if="Object.keys(vehicle.import_data).length" class="border-t px-5 py-4"><div class="text-xs font-bold uppercase text-slate-500">Import details</div><dl class="mt-3 grid gap-2 sm:grid-cols-2"><div v-for="(entry, key) in vehicle.import_data" :key="key"><dt class="text-xs capitalize text-slate-500">{{ String(key).replaceAll('_', ' ') }}</dt><dd class="text-sm font-semibold text-slate-800">{{ value(entry) }}</dd></div></dl></div>
            </section>

            <div class="space-y-5">
                <section v-if="vehicle.purchase" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <h3 class="border-b px-5 py-4 font-bold text-slate-900">Purchase &amp; stock costs</h3>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                        <dt class="text-slate-500">Purchased</dt><dd class="text-right font-semibold">{{ date(vehicle.purchase.date_purchased) }}</dd>
                        <dt class="text-slate-500">Supplier</dt><dd class="text-right font-semibold"><Link v-if="vehicle.purchase.supplier?.url" :href="vehicle.purchase.supplier.url" class="text-h2o-800">{{ vehicle.purchase.supplier.name }}</Link><span v-else>{{ vehicle.purchase.supplier?.name || '-' }}</span></dd>
                        <dt class="text-slate-500">Purchase VAT type</dt><dd class="text-right font-semibold">{{ vehicle.purchase.vat_type?.name || '-' }}</dd>
                        <dt v-if="vehicle.purchase.xero_purchase_id" class="text-slate-500">Xero purchase</dt><dd v-if="vehicle.purchase.xero_purchase_id" class="text-right font-semibold">{{ vehicle.purchase.xero_purchase_id }}</dd>
                        <template v-for="item in purchaseRows" :key="item[0]"><dt class="text-slate-500">{{ item[0] }}</dt><dd class="text-right font-semibold">{{ money(item[1]) }}</dd></template>
                        <template v-if="vehicle.accounting?.stocking_balance !== null && vehicle.accounting?.stocking_balance !== undefined"><dt class="text-slate-500">Stocking balance</dt><dd class="text-right font-semibold">{{ money(vehicle.accounting.stocking_balance) }}</dd></template>
                        <template v-if="vehicle.accounting?.vehicle_equity !== null && vehicle.accounting?.vehicle_equity !== undefined"><dt class="text-slate-500">Vehicle equity</dt><dd class="text-right font-semibold">{{ money(vehicle.accounting.vehicle_equity) }}</dd></template>
                    </dl>
                    <div v-if="vehicle.supplier_credit_note" class="border-t bg-sky-50 px-5 py-4 text-sm"><div class="font-bold">Supplier credit note: {{ vehicle.supplier_credit_note.document || '-' }}</div><div class="mt-1">{{ vehicle.supplier_credit_note.reason }}</div><Link v-if="vehicle.supplier_credit_note.url" :href="vehicle.supplier_credit_note.url" class="mt-2 inline-block font-semibold text-h2o-800">Open document</Link></div>
                </section>
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h3 class="border-b px-5 py-4 font-bold text-slate-900">Applied vehicle costs</h3><div v-if="vehicle.applied_costs.length" class="divide-y"><div v-for="cost in vehicle.applied_costs" :key="cost.id" class="flex justify-between gap-3 px-5 py-3 text-sm"><div><div class="font-semibold">{{ cost.name }}</div><div class="text-xs text-slate-500">{{ date(cost.date_applied) }}<span v-if="cost.description"> · {{ cost.description }}</span></div></div><div class="text-right font-bold">{{ money(Number(cost.gross_amount)) }}<div class="text-xs font-normal text-slate-500">Net {{ money(Number(cost.net_amount)) }} · VAT {{ money(Number(cost.vat_amount)) }}</div></div></div></div><div v-else class="px-5 py-4 text-sm text-slate-500">No applied costs.</div></section>
            </div>
        </div>

        <div class="grid gap-5 xl:grid-cols-2">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h3 class="border-b px-5 py-4 font-bold text-slate-900">Service &amp; documents</h3><div class="divide-y"><Link v-for="job in vehicle.job_cards" :key="`job-${job.id}`" :href="`/app/service/job-cards/${job.id}`" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-slate-50"><span class="font-semibold text-h2o-800">Job card #{{ job.number }}</span><span class="text-slate-500">{{ date(job.date) }} · {{ job.status_label }} · {{ money(job.total) }}</span></Link><a v-for="document in vehicle.documents" :key="`doc-${document.id}`" :href="document.download_url" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-slate-50"><span class="font-semibold text-h2o-800">{{ document.name }}</span><span class="text-slate-500">{{ date(document.created_at) }}</span></a><div v-if="!vehicle.job_cards.length && !vehicle.documents.length" class="px-5 py-4 text-sm text-slate-500">No service records or documents.</div></div></section>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h3 class="border-b px-5 py-4 font-bold text-slate-900">Leads &amp; notes</h3><div class="divide-y"><Link v-for="lead in vehicle.viewed_by_leads" :key="`lead-${lead.id}`" :href="lead.url" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-slate-50"><span class="font-semibold text-h2o-800">{{ lead.name }}</span><span class="text-slate-500">{{ lead.status_label }}</span></Link><div v-for="note in vehicle.notes" :key="`note-${note.id}`" class="px-5 py-3 text-sm"><p class="whitespace-pre-line text-slate-800">{{ note.content }}</p><div class="mt-1 text-xs text-slate-500">{{ note.author }} · {{ date(note.created_at) }}</div></div><div v-if="!vehicle.viewed_by_leads.length && !vehicle.notes.length" class="px-5 py-4 text-sm text-slate-500">No leads or notes.</div></div></section>
        </div>
        <VehicleWebsiteDetails :website="vehicle.website" />
        <CustomFieldsDisplay :values="vehicle.custom_fields" />
    </section>
</template>
