<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useTableSort } from '../../../composables/useTableSort';
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Group { id: number; name: string; status: string; fields: number }
const props = defineProps<{ groups: Group[] }>();
const table = useTableSort(() => props.groups, {name: row => row.name, fields: row => row.fields, status: row => row.status});
const editing = ref<number | null>(null);
const form = useForm({ name: '', status: 'active' });
function edit(group?: Group): void { editing.value = group?.id ?? null; form.name = group?.name ?? ''; form.status = group?.status ?? 'active'; form.clearErrors(); }
function save(): void { const options = { preserveScroll: true, onSuccess: () => edit() }; if (editing.value) form.put(`/app/manage/custom-field-groups/${editing.value}`, options); else form.post('/app/manage/custom-field-groups', options); }
</script>
<template>
    <Head title="Custom field groups" /><DealerLayout>
        <Link href="/app/manage/custom-fields" class="text-sm font-semibold text-h2o-800">Back to custom fields</Link>
        <h1 class="mt-3 text-2xl font-bold">Custom field groups</h1>
        <p class="mt-2 text-sm text-slate-600">Renaming a group updates its fields. Inactive groups stay on existing fields and are unavailable for new selections.</p>
        <div class="mt-5 grid gap-5 lg:grid-cols-[1fr_360px]">
            <section class="overflow-x-auto rounded-lg border bg-white p-5"><table class="w-full text-left text-sm"><thead><tr><SortableTableHeading class="py-2" column="name" label="Group" local :sort="table.sort.value" @sort="table.setSort" /><SortableTableHeading column="fields" label="Fields" local :sort="table.sort.value" @sort="table.setSort" /><SortableTableHeading column="status" label="Status" local :sort="table.sort.value" @sort="table.setSort" /><th></th></tr></thead><tbody><tr v-for="group in table.rows.value" :key="group.id" class="border-t"><td class="py-3 font-semibold">{{ group.name }}</td><td>{{ group.fields }}</td><td class="capitalize">{{ group.status }}</td><td class="text-right"><button type="button" class="h2o-button-secondary" @click="edit(group)">Edit</button></td></tr></tbody></table><p v-if="!groups.length" class="py-6 text-slate-500">No groups configured.</p></section>
            <form class="space-y-4 rounded-lg border bg-white p-5" @submit.prevent="save"><h2 class="font-bold">{{ editing ? 'Edit group' : 'Add group' }}</h2><label class="block h2o-label">Name<input v-model="form.name" required maxlength="100" class="h2o-field mt-1 w-full"></label><label class="block h2o-label">Status<select v-model="form.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="inactive">Inactive</option></select></label><p v-for="error in form.errors" :key="error" role="alert" class="h2o-error">{{ error }}</p><div class="flex gap-2"><button class="h2o-button-primary" :disabled="form.processing">Save group</button><button v-if="editing" type="button" class="h2o-button-secondary" @click="edit()">Cancel</button></div></form>
        </div>
    </DealerLayout>
</template>
