<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link } from '@inertiajs/vue3';
import { CarFront, Check, Minus, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Row { id: number; name: string; type: string; status: 'active' | 'inactive'; vehicles_count: number; current_vehicles_count: number; include_current_stock_calc: boolean; include_days_in_stock_calc: boolean; include_vehicle_stock_calc: boolean; include_retail_average_calc: boolean; include_sold_days_in_stock_calc: boolean; url: string }
const props = defineProps<{ vehicle_categories: Row[]; create_url: string }>();
const typeKey = (row: Row) => row.type.trim().toLowerCase();
const availableTypes = computed(() => [...new Set(props.vehicle_categories.map(typeKey).filter(Boolean))].sort());
const types = ref([...availableTypes.value]);
const visibleCategories = computed(() => types.value.length
    ? props.vehicle_categories.filter((row) => types.value.includes(typeKey(row)))
    : props.vehicle_categories);
const flag = (value: boolean) => value ? Check : Minus;
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => visibleCategories.value, { name: row => row.name, type: row => row.type, current: row => Number(row.include_current_stock_calc), days: row => Number(row.include_days_in_stock_calc), stock: row => Number(row.include_vehicle_stock_calc), retail: row => Number(row.include_retail_average_calc), sold: row => Number(row.include_sold_days_in_stock_calc), vehicles: row => row.current_vehicles_count, status: row => row.status });
</script>
<template>
    <Head title="Vehicle Categories" /><DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Vehicle Categories</h1><p class="mt-1 text-sm text-slate-500">Control stock classification and reporting inclusion.</p></div><Link :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New category</Link></div>
        <fieldset v-if="availableTypes.length > 1" class="mt-4 flex flex-wrap gap-x-4 gap-y-2 rounded-lg border bg-white px-4 pb-3 pt-1">
            <legend class="px-1 text-sm font-semibold">Vehicle types</legend>
            <label v-for="type in availableTypes" :key="type" class="flex items-center gap-2 text-sm capitalize"><input v-model="types" type="checkbox" :value="type">{{ type }}</label>
        </fieldset>
        <section class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm"><table class="min-w-[1050px] w-full text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="name" label="Name" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="type" label="Type" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3 text-center" column="current" label="Current stock" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3 text-center" column="days" label="Days in stock" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3 text-center" column="stock" label="Vehicle stock" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3 text-center" column="retail" label="Retail average" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3 text-center" column="sold" label="Sold days" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="vehicles" label="Vehicles" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" local :sort="tableSort" @sort="setSort" /></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="category in sortedRows" :key="category.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="category.url" class="font-bold text-h2o-900">{{ category.name }}</Link></td><td class="px-4 py-4 capitalize text-slate-600">{{ category.type }}</td><td v-for="(value, index) in [category.include_current_stock_calc, category.include_days_in_stock_calc, category.include_vehicle_stock_calc, category.include_retail_average_calc, category.include_sold_days_in_stock_calc]" :key="index" class="px-4 py-4 text-center"><component :is="flag(value)" :size="17" class="mx-auto" :class="value ? 'text-emerald-600' : 'text-slate-300'" /></td><td class="px-4 py-4 text-slate-600">{{ category.current_vehicles_count }} / {{ category.vehicles_count }}</td><td class="px-4 py-4"><span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="category.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ category.status }}</span></td></tr></tbody></table><div v-if="vehicle_categories.length === 0" class="p-10 text-center"><CarFront class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No vehicle categories configured</div></div></section>
    </DealerLayout>
</template>
