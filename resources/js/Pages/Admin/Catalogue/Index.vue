<script setup lang="ts">
import { useTableSort } from '../../../composables/useTableSort';
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
interface Apr { id: number; name: string; periods: Record<string, string | number>; status: string; quotes_count: number }
interface Model { id: number; make: string; name: string; motorcheck_make: string | null; motorcheck_model: string | null; status: string; vehicles_count: number }
interface Type { name: string; motorcheck: string; status: string }
const props = defineProps<{ aprs: Apr[]; models: { data: Model[]; links: { url: string | null; label: string; active: boolean }[] }; search: string; sort: string | null; fuels: Type[]; bodies: Type[] }>();
const tab = ref(props.sort ? 'models' : 'aprs');
const aprId = ref<number | null>(null);
const modelId = ref<number | null>(null);
const search = ref(props.search);
const apr = useForm({ name: '', status: 'active', periods: { '3 years': '', '4 years': '', '5 years': '' } });
const model = useForm({ make: '', name: '', motorcheck_make: '', motorcheck_model: '', status: 'active' });
const types = useForm({ fuels: props.fuels.map(row => ({ ...row })), bodies: props.bodies.map(row => ({ ...row })) });
function editApr(row?: Apr) {
    aprId.value = row?.id ?? null;
    apr.name = row?.name ?? ''; apr.status = row?.status ?? 'active';
    apr.periods = { '3 years': String(row?.periods['3 years'] ?? ''), '4 years': String(row?.periods['4 years'] ?? ''), '5 years': String(row?.periods['5 years'] ?? '') };
    apr.clearErrors();
}
function saveApr() {
    const options = { preserveScroll: true, onSuccess: () => editApr() };
    if (aprId.value) apr.put(`/admin/catalogue/aprs/${aprId.value}`, options); else apr.post('/admin/catalogue/aprs', options);
}
function editModel(row?: Model) {
    modelId.value = row?.id ?? null;
    model.make = row?.make ?? ''; model.name = row?.name ?? ''; model.motorcheck_make = row?.motorcheck_make ?? ''; model.motorcheck_model = row?.motorcheck_model ?? ''; model.status = row?.status ?? 'active'; model.clearErrors();
}
function saveModel() {
    const options = { preserveScroll: true, onSuccess: () => editModel() };
    if (modelId.value) model.put(`/admin/catalogue/models/${modelId.value}`, options); else model.post('/admin/catalogue/models', options);
}
const { rows: sortedAprs, sort: aprSort, setSort: sortAprs } = useTableSort(() => props.aprs, { name: row => row.name, three: row => Number(row.periods['3 years']), four: row => Number(row.periods['4 years']), five: row => Number(row.periods['5 years']), quotes: row => row.quotes_count, status: row => row.status });
</script>
<template>
    <Head title="Vehicle and finance catalogue" />
    <BackofficeLayout>
        <h1 class="text-2xl font-bold text-slate-950">Vehicle and finance catalogue</h1>
        <p class="mt-2 text-sm text-slate-600">Shared options for all dealers. Archive an option to stop new selections while preserving existing records.</p>
        <div class="mt-5 flex gap-2 border-b border-slate-200 pb-3"><button v-for="item in [['aprs', 'APR & finance factors'], ['models', 'Makes & models'], ['types', 'Fuel & body types']]" :key="item[0]" type="button" :class="tab === item[0] ? 'h2o-button-primary' : 'h2o-button-secondary'" @click="tab = item[0]">{{ item[1] }}</button></div>
        <section v-if="tab === 'aprs'" class="mt-5 grid gap-5 lg:grid-cols-[1fr_350px]">
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><SortableTableHeading column="name" label="APR" local :sort="aprSort" @sort="sortAprs" /><SortableTableHeading column="three" label="3 years" local :sort="aprSort" @sort="sortAprs" /><SortableTableHeading column="four" label="4 years" local :sort="aprSort" @sort="sortAprs" /><SortableTableHeading column="five" label="5 years" local :sort="aprSort" @sort="sortAprs" /><SortableTableHeading column="quotes" label="Quotes" local :sort="aprSort" @sort="sortAprs" /><SortableTableHeading column="status" label="Status" local :sort="aprSort" @sort="sortAprs" /><th></th></tr></thead><tbody><tr v-for="row in sortedAprs" :key="row.id" class="border-t border-slate-200"><td class="py-3 font-bold">{{ row.name }}</td><td v-for="term in ['3 years', '4 years', '5 years']" :key="term">{{ row.periods[term] }}</td><td>{{ row.quotes_count }}</td><td>{{ row.status }}</td><td><button class="h2o-button-secondary" @click="editApr(row)">Edit</button></td></tr></tbody></table><p v-if="!aprs.length" class="py-6 text-slate-500">No APRs configured.</p></div>
            <form class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm space-y-3" @submit.prevent="saveApr"><h2 class="font-bold">{{ aprId ? 'Edit APR' : 'Add APR' }}</h2><label class="block text-sm font-semibold">Name<input v-model="apr.name" class="h2o-field w-full mt-1" required maxlength="255" /></label><label v-for="term in (['3 years', '4 years', '5 years'] as const)" :key="term" class="block text-sm font-semibold">{{ term }} factor per €1,000<input v-model="apr.periods[term]" type="number" min="0.000001" max="10000" step="any" required class="h2o-field w-full mt-1" /></label><label class="block text-sm font-semibold">Status<select v-model="apr.status" class="h2o-field w-full mt-1"><option value="active">Active</option><option value="archived">Archived</option></select></label><p v-for="(error, key) in apr.errors" :key="key" role="alert" class="text-sm text-red-700">{{ error }}</p><div class="flex gap-2"><button :disabled="apr.processing" class="h2o-button-primary">Save APR</button><button v-if="aprId" type="button" class="h2o-button-secondary" @click="editApr()">Cancel</button></div></form>
        </section>
        <section v-if="tab === 'models'" class="mt-5 grid gap-5 lg:grid-cols-[1fr_350px]">
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><form class="mb-4 flex gap-2" @submit.prevent="router.get('/admin/catalogue', { search, sort: props.sort }, { preserveState: true })"><input v-model="search" class="h2o-field w-full" placeholder="Search makes or models" aria-label="Search makes or models" /><button class="h2o-button-secondary">Search</button></form><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><SortableTableHeading column="model" label="Make / model" /><SortableTableHeading column="motorcheck" label="Motorcheck" /><SortableTableHeading column="vehicles" label="Vehicles" /><SortableTableHeading column="status" label="Status" /><th></th></tr></thead><tbody><tr v-for="row in models.data" :key="row.id" class="border-t border-slate-200"><td class="py-3 font-bold">{{ row.make }} {{ row.name }}</td><td>{{ row.motorcheck_make }} / {{ row.motorcheck_model }}</td><td>{{ row.vehicles_count }}</td><td>{{ row.status }}</td><td><button class="h2o-button-secondary" @click="editModel(row)">Edit</button></td></tr></tbody></table></div><nav class="mt-4 flex flex-wrap gap-2" aria-label="Catalogue pages"><template v-for="(link, index) in models.links" :key="index"><Link v-if="link.url" :href="link.url" preserve-state :class="link.active ? 'h2o-button-primary' : 'h2o-button-secondary'"><span v-html="link.label" /></Link></template></nav></div>
            <form class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm space-y-3" @submit.prevent="saveModel"><h2 class="font-bold">{{ modelId ? 'Edit model' : 'Add make / model' }}</h2><label class="block text-sm font-semibold">Make<input v-model="model.make" class="h2o-field w-full mt-1" required maxlength="255" /></label><label class="block text-sm font-semibold">Model<input v-model="model.name" class="h2o-field w-full mt-1" required maxlength="255" /></label><label class="block text-sm font-semibold">Motorcheck make<input v-model="model.motorcheck_make" class="h2o-field w-full mt-1" maxlength="255" /></label><label class="block text-sm font-semibold">Motorcheck model<input v-model="model.motorcheck_model" class="h2o-field w-full mt-1" maxlength="255" /></label><label class="block text-sm font-semibold">Status<select v-model="model.status" class="h2o-field w-full mt-1"><option value="active">Active</option><option value="archived">Archived</option></select></label><p v-for="(error, key) in model.errors" :key="key" role="alert" class="text-sm text-red-700">{{ error }}</p><div class="flex gap-2"><button :disabled="model.processing" class="h2o-button-primary">Save model</button><button v-if="modelId" type="button" class="h2o-button-secondary" @click="editModel()">Cancel</button></div></form>
        </section>
        <form v-if="tab === 'types'" class="mt-5 space-y-5" @submit.prevent="types.put('/admin/catalogue/types', { preserveScroll: true })"><div class="grid gap-5 lg:grid-cols-2"><section v-for="kind in (['fuels', 'bodies'] as const)" :key="kind" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm space-y-3"><div class="flex items-center justify-between"><h2 class="font-bold">{{ kind === 'fuels' ? 'Fuel types' : 'Body types' }}</h2><button type="button" class="h2o-button-secondary" @click="types[kind].push({ name: '', motorcheck: '', status: 'active' })">Add type</button></div><p class="text-xs text-slate-500">Motorcheck names may be separated by commas.</p><div v-for="(row, index) in types[kind]" :key="index" class="grid gap-2 border-t border-slate-200 pt-3 sm:grid-cols-[1fr_1fr_100px]"><input v-model="row.name" class="h2o-field w-full" aria-label="Type name" placeholder="Name" required :maxlength="kind === 'fuels' ? 35 : 255" /><input v-model="row.motorcheck" class="h2o-field w-full" aria-label="Motorcheck names" placeholder="Motorcheck names" maxlength="255" /><select v-model="row.status" class="h2o-field w-full" aria-label="Type status"><option value="active">Active</option><option value="archived">Archived</option></select></div></section></div><p v-for="(error, key) in types.errors" :key="key" role="alert" class="text-sm text-red-700">{{ error }}</p><button class="h2o-button-primary" :disabled="types.processing">Save fuel and body types</button></form>
    </BackofficeLayout>
</template>
