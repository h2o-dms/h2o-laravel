<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, SlidersHorizontal } from '@lucide/vue';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Row { id: number; name: string; section: string; type: string; category: string; required: boolean; status: 'active' | 'inactive'; url: string }
const props = defineProps<{ custom_fields: Row[]; sections: Record<string, string>; create_url: string }>();
const section = ref('');
const filtered = computed(() => section.value ? props.custom_fields.filter((field) => field.section === section.value) : props.custom_fields);
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => filtered.value, { name: row => row.name, section: row => props.sections[row.section] ?? row.section, category: row => row.category, type: row => row.type, required: row => Number(row.required), status: row => row.status });
</script>

<template>
    <Head title="Custom Fields" />
    <DealerLayout>
        <Link href="/app/manage/custom-field-groups" class="mb-4 inline-flex h2o-button-secondary">Manage groups</Link>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Custom Fields</h1></div>
            <Link :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New custom field</Link>
        </div>
        <div class="mt-5 max-w-xs"><label for="custom-section-filter" class="h2o-label">Section</label><select id="custom-section-filter" v-model="section" class="h2o-field mt-1 w-full"><option value="">All sections ({{ custom_fields.length }})</option><option v-for="(label, value) in sections" :key="value" :value="value">{{ label }} ({{ custom_fields.filter(field => field.section === value).length }})</option></select></div>
        <section class="mt-5 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[760px] text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="name" label="Field" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="section" label="Section" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="category" label="Category" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="type" label="Type" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="required" label="Required" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" local :sort="tableSort" @sort="setSort" /></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="field in sortedRows" :key="field.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="field.url" class="font-bold text-h2o-900">{{ field.name }}</Link></td><td class="px-4 py-4 text-slate-600">{{ sections[field.section] ?? field.section }}</td><td class="px-4 py-4 text-slate-600">{{ field.category }}</td><td class="px-4 py-4 capitalize text-slate-600">{{ field.type }}</td><td class="px-4 py-4 text-slate-600">{{ field.required ? 'Yes' : 'No' }}</td><td class="px-4 py-4"><span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="field.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ field.status }}</span></td></tr></tbody></table>
            <div v-if="filtered.length === 0" class="p-10 text-center"><SlidersHorizontal class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No custom fields found</div></div>
        </section>
    </DealerLayout>
</template>
