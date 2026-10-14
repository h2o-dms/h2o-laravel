<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';
import type { UploaderVehicle } from './types';

const props = defineProps<{
    vehicles: { data: UploaderVehicle[]; total: number; from: number | null; to: number | null; links: Array<{ url: string | null; label: string; active: boolean }> };
    filters: { search: string; category: string; sort: string; direction: string; per_page: number };
    counts: Record<string, number>;
}>();
const filters = reactive({ ...props.filters });
const page = usePage<AppPageProps>();
const money = (amount: number | null): string => amount === null ? '—' : new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(amount);
const search = (): void => {
    if (filters.sort.includes(':')) filters.sort = `${filters.sort.split(':')[0]}:${filters.direction}`;
    router.get('/app/manage/uploader', filters, { preserveState: true, preserveScroll: true });
};
const category = (value: string): void => { filters.category = value; search(); };
const label = (value: string): string => value.replace('&laquo; Previous', 'Previous').replace('Next &raquo;', 'Next');
</script>

<template>
    <Head title="Uploader" />
    <DealerLayout>
        <div class="mb-6"><p class="text-xs font-bold uppercase text-h2o-700">Manage</p><h1 class="mt-1 text-2xl font-bold">Uploader</h1><p class="mt-2 text-sm text-slate-500">Prepare vehicle photos, website details and finance options.</p></div>
        <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <form class="flex flex-wrap items-end gap-3 border-b p-4" @submit.prevent="search">
                <label class="min-w-64 flex-1 text-sm font-semibold">Search<input v-model="filters.search" class="h2o-field mt-1 w-full" placeholder="Make, model, registration or stock number"></label>
                <label class="text-sm font-semibold">Sort by<select v-model="filters.sort" class="h2o-field mt-1 block" @change="search"><ColumnSortOption :sort="filters.sort" /><option value="newest">Newest</option><option value="registration">Registration</option><option value="make">Make</option><option value="model">Model</option><option value="colour">Colour</option><option value="odometer">Odometer</option><option value="retail_price">Retail price</option><option value="key_location">Key location</option></select></label>
                <label class="text-sm font-semibold">Order<select v-model="filters.direction" class="h2o-field mt-1 block" @change="search"><option value="asc">Ascending</option><option value="desc">Descending</option></select></label>
                <label class="text-sm font-semibold">Show<select v-model="filters.per_page" class="h2o-field mt-1 block" @change="search"><option v-for="size in [25, 50, 100, 200]" :key="size" :value="size">{{ size }}</option></select></label>
                <button class="h2o-button-primary">Search</button>
            </form>
            <nav aria-label="Advertising filters" class="flex flex-wrap gap-2 border-b p-4">
                <button v-for="tab in [{ value: 'all', label: 'All' }, { value: 'advertised', label: 'Advertised' }, { value: 'not-advertised', label: 'Not Advertised' }]" :key="tab.value" class="rounded-md border px-3 py-2 text-sm font-semibold" :class="filters.category === tab.value ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-200 text-slate-600'" :aria-pressed="filters.category === tab.value" @click="category(tab.value)">{{ tab.label }} <span class="ml-1">{{ counts[tab.value] }}</span></button>
            </nav>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><SortableTableHeading class="p-4" column="vehicle" label="Vehicle" /><SortableTableHeading class="p-4" column="colour" label="Colour / Derivative" /><SortableTableHeading class="p-4" column="odometer" label="Odometer" /><SortableTableHeading class="p-4" column="retail_price" label="Retail price" /><SortableTableHeading class="p-4" column="key_location" label="Key location" /><SortableTableHeading class="p-4" column="advertise" label="Advertised" /></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="vehicle in vehicles.data" :key="vehicle.id" class="hover:bg-slate-50">
                            <td class="p-4"><Link :href="vehicle.url" class="flex min-w-64 items-center gap-3"><img v-if="vehicle.image" :src="vehicle.image" alt="" loading="lazy" class="h-20 w-28 rounded-md object-cover"><span v-else class="grid h-20 w-28 shrink-0 place-items-center rounded-md bg-slate-100 text-xs text-slate-400">No photo</span><span><strong class="block text-h2o-800 underline">{{ vehicle.registration }}</strong><span class="mt-1 block">{{ vehicle.make }} {{ vehicle.model }}</span><span class="mt-1 block text-xs text-slate-500">Stock #{{ vehicle.stock_number }} · {{ vehicle.status_label }}</span></span></Link></td>
                            <td class="p-4">{{ vehicle.colour || '—' }}<span class="mt-1 block text-xs text-slate-500">{{ vehicle.derivative }}</span></td>
                            <td class="whitespace-nowrap p-4">{{ vehicle.odometer?.toLocaleString('en-IE') ?? '—' }} {{ vehicle.odometer_type === 'm' ? 'miles' : 'km' }}</td>
                            <td class="whitespace-nowrap p-4 font-semibold">{{ money(vehicle.retail_price) }}<span class="mt-1 block text-xs font-normal text-slate-500">{{ money(vehicle.website_price) }} Inc. VAT</span></td>
                            <td class="p-4">{{ vehicle.key_location || '—' }}</td><td class="p-4">{{ vehicle.advertise ? 'Yes' : 'No' }}</td>
                        </tr>
                        <tr v-if="!vehicles.data.length"><td colspan="6" class="p-12 text-center text-slate-500">No vehicles found.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm text-slate-500">
                <span>{{ vehicles.total ? `Showing ${vehicles.from}–${vehicles.to} of ${vehicles.total}` : 'No records' }}</span>
                <nav aria-label="Uploader pagination" class="flex flex-wrap gap-1"><template v-for="link in vehicles.links" :key="link.label"><Link v-if="link.url" :href="link.url" preserve-state preserve-scroll class="rounded border px-3 py-2" :class="link.active ? 'bg-h2o-800 text-white' : 'bg-white text-slate-600'" :aria-current="link.active ? 'page' : undefined">{{ label(link.label) }}</Link><span v-else class="rounded border px-3 py-2 text-slate-300">{{ label(link.label) }}</span></template></nav>
            </div>
        </section>
    </DealerLayout>
</template>
