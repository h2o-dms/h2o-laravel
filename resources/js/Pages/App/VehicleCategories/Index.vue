<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CarFront, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Row { id: number; name: string; type: string; status: 'active' | 'inactive'; vehicles_count: number; current_vehicles_count: number; url: string }
interface TypeSettings { description: string; include_retail_average: boolean }
const props = defineProps<{ vehicle_categories: Row[]; create_url: string; type_settings: Record<string, TypeSettings>; parent_types: string[]; edit_types: boolean; show_xero: boolean; xero_codes: Record<number, string[]> }>();
const settings = useForm({ type: '', description: '', include_retail_average: true });
function editType(type: string) {
    settings.clearErrors();
    settings.type = type;
    settings.description = props.type_settings[type]?.description ?? '';
    settings.include_retail_average = props.type_settings[type]?.include_retail_average ?? true;
}
const typeKey = (row: Row) => row.type.trim().toLowerCase();
const availableTypes = computed(() => [...new Set(props.vehicle_categories.map(typeKey).filter(Boolean))].sort());
const types = ref([...availableTypes.value]);
const visibleCategories = computed(() => types.value.length
    ? props.vehicle_categories.filter((row) => types.value.includes(typeKey(row)))
    : props.vehicle_categories);
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => visibleCategories.value, { name: row => row.name, type: row => row.type, vehicles: row => row.current_vehicles_count, status: row => row.status });
</script>
<template>
    <Head title="Vehicle Categories" /><DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Vehicle Categories</h1><p class="mt-1 text-sm text-slate-500">Control stock classification and reporting inclusion.</p></div><Link :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New category</Link></div>
        <details class="mt-4 rounded-lg border bg-white p-4">
            <summary class="cursor-pointer font-semibold">Vehicle type settings</summary>
            <div class="mt-3 divide-y">
                <div v-for="type in parent_types" :key="type" class="flex flex-wrap items-center gap-3 py-2 text-sm">
                    <strong class="capitalize">{{ type }}</strong>
                    <span>{{ type_settings[type]?.include_retail_average === false ? 'Excluded from retail average' : 'Included in retail average' }}</span>
                    <span class="whitespace-pre-wrap text-slate-600">{{ type_settings[type]?.description }}</span>
                    <button v-if="edit_types" type="button" class="h2o-button-secondary ml-auto" @click="editType(type)">Edit</button>
                </div>
            </div>
            <form v-if="edit_types && settings.type" class="mt-3 space-y-3 border-t pt-3" @submit.prevent="settings.put('/app/manage/vehicle-categories/type-settings', { preserveScroll: true, onSuccess: () => settings.reset() })">
                <h2 class="font-semibold capitalize">{{ settings.type }}</h2>
                <label class="block text-sm">Description<textarea v-model="settings.description" maxlength="2000" rows="3" class="h2o-field mt-1 w-full" /></label>
                <label class="flex items-center gap-2 text-sm"><input v-model="settings.include_retail_average" type="checkbox"> Include in retail average</label>
                <p v-for="error in settings.errors" :key="error" class="h2o-error">{{ error }}</p>
                <button class="h2o-button-primary" :disabled="settings.processing">Save vehicle type</button>
            </form>
        </details>
        <fieldset v-if="availableTypes.length > 1" class="mt-4 flex flex-wrap gap-x-4 gap-y-2 rounded-lg border bg-white px-4 pb-3 pt-1">
            <legend class="px-1 text-sm font-semibold">Vehicle types</legend>
            <label v-for="type in availableTypes" :key="type" class="flex items-center gap-2 text-sm capitalize"><input v-model="types" type="checkbox" :value="type">{{ type }}</label>
        </fieldset>
        <section class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm"><table class="min-w-[680px] w-full text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="name" label="Name" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="type" label="Type" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="vehicles" label="Vehicles" local :sort="tableSort" @sort="setSort" /><th v-if="show_xero" scope="col" class="px-4 py-3">Xero accounts</th><SortableTableHeading class="px-4 py-3" column="status" label="Status" local :sort="tableSort" @sort="setSort" /></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="category in sortedRows" :key="category.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="category.url" class="font-bold text-h2o-900">{{ category.name }}</Link></td><td class="px-4 py-4 capitalize text-slate-600">{{ category.type }}</td><td class="px-4 py-4 text-slate-600">{{ category.current_vehicles_count }} / {{ category.vehicles_count }}</td><td v-if="show_xero" class="px-4 py-4 text-slate-600">{{ xero_codes[category.id]?.join(", ") || "—" }}</td><td class="px-4 py-4"><span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="category.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ category.status }}</span></td></tr></tbody></table><div v-if="vehicle_categories.length === 0" class="p-10 text-center"><CarFront class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No vehicle categories configured</div></div></section>
    </DealerLayout>
</template>
