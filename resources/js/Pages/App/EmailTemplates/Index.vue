<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link } from '@inertiajs/vue3';
import { Mail, Plus } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Row { id: number; name: string; subject: string; reply_address: string | null; alias: string | null; status: 'active' | 'inactive'; url: string }
const props = defineProps<{ email_templates: Row[]; create_url: string }>();
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => props.email_templates, { name: row => row.name, subject: row => row.subject, alias: row => row.alias, reply_address: row => row.reply_address, status: row => row.status });
</script>
<template>
    <Head title="Email Templates" /><DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Email Templates</h1></div><Link :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New template</Link></div>
        <section class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm"><table class="w-full min-w-[760px] text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="name" label="Department" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="subject" label="Subject" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="alias" label="Alias" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="reply_address" label="Reply address" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" local :sort="tableSort" @sort="setSort" /></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="template in sortedRows" :key="template.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="template.url" class="font-bold text-h2o-900">{{ template.name }}</Link></td><td class="px-4 py-4 text-slate-700">{{ template.subject }}</td><td class="px-4 py-4 text-slate-500">{{ template.alias || '-' }}</td><td class="px-4 py-4 text-slate-500">{{ template.reply_address || '-' }}</td><td class="px-4 py-4"><span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="template.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ template.status }}</span></td></tr></tbody></table><div v-if="email_templates.length === 0" class="p-10 text-center"><Mail class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No email templates configured</div></div></section>
    </DealerLayout>
</template>
