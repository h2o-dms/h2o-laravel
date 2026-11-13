<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Save, X } from '@lucide/vue';
import { ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

type Status = 'active' | 'archived';
interface GlobalModel {
    id: number;
    make: string;
    name: string;
    status: Status;
}
interface CatalogueModel extends GlobalModel {
    motorcheck_make: string | null;
    motorcheck_model: string | null;
    update_url: string;
}
interface CatalogueType { name: string; motorcheck?: string | null; status: Status }
const props = defineProps<{
    models: CatalogueModel[];
    global_models: {
        data: GlobalModel[];
        from: number | null;
        to: number | null;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    global_search: string;
    catalogue_url: string;
    makes: string[];
    fuels: CatalogueType[];
    bodies: CatalogueType[];
    model_store_url: string;
    types_update_url: string;
}>();

const editedModel = ref<CatalogueModel | null>(null);
const makeInput = ref<HTMLInputElement | null>(null);
const modelForm = useForm({ make: '', name: '', motorcheck_make: '', motorcheck_model: '', status: 'active' as Status });
const globalSearch = useForm({ global_search: props.global_search });
const searchGlobalModels = (): void => globalSearch.get(props.catalogue_url, { preserveState: true, preserveScroll: true });
const typeForm = useForm({ fuels: props.fuels.map(row => ({ ...row })), bodies: props.bodies.map(row => ({ ...row })) });
const typeGroups = [
    { key: 'fuels', title: 'Fuel types', item: 'fuel type', maxLength: 35 },
    { key: 'bodies', title: 'Body types', item: 'body type', maxLength: 255 },
] as const;

const resetModel = (): void => {
    editedModel.value = null;
    modelForm.reset();
    modelForm.clearErrors();
};

const editModel = (model: CatalogueModel): void => {
    editedModel.value = model;
    modelForm.clearErrors();
    modelForm.make = model.make;
    modelForm.name = model.name;
    modelForm.motorcheck_make = model.motorcheck_make ?? '';
    modelForm.motorcheck_model = model.motorcheck_model ?? '';
    modelForm.status = model.status;
    makeInput.value?.focus();
};

const saveModel = (): void => {
    const options = { preserveScroll: true, onSuccess: resetModel };
    if (editedModel.value) {
        modelForm.put(editedModel.value.update_url, options);
    } else {
        modelForm.post(props.model_store_url, options);
    }
};
</script>

<template>
    <Head title="Vehicle Catalogue" />
    <DealerLayout>
        <div class="text-xs font-bold uppercase text-h2o-700">Manage</div>
        <h1 class="mt-1 text-2xl font-bold text-slate-950">Vehicle Catalogue</h1>
        <p class="mt-2 text-sm text-slate-600">Add options for this dealer alongside the global catalogue.</p>

        <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="dealer-models">
            <h2 id="dealer-models" class="font-bold text-slate-900">Dealer makes and models</h2>
            <form class="mt-4 space-y-4" @submit.prevent="saveModel">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label><span class="h2o-label">Make</span><input ref="makeInput" v-model="modelForm.make" list="catalogue-makes" required maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <datalist id="catalogue-makes"><option v-for="make in makes" :key="make" :value="make" /></datalist>
                    <label><span class="h2o-label">Model</span><input v-model="modelForm.name" required maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">MotorCheck make alias (optional)</span><input v-model="modelForm.motorcheck_make" maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">MotorCheck model alias (optional)</span><input v-model="modelForm.motorcheck_model" maxlength="255" class="h2o-field mt-1 w-full"></label>
                </div>
                <label v-if="editedModel" class="block max-w-60"><span class="h2o-label">Status</span><select v-model="modelForm.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="archived">Archived</option></select></label>
                <p v-for="(error, field) in modelForm.errors" :key="field" class="h2o-error" role="alert">{{ error }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="h2o-button-primary" :disabled="modelForm.processing"><component :is="editedModel ? Save : Plus" :size="16" /> {{ editedModel ? 'Save make and model' : 'Add make and model' }}</button>
                    <button v-if="editedModel" type="button" class="h2o-button-secondary" :disabled="modelForm.processing" @click="resetModel">Cancel</button>
                </div>
            </form>
            <ul v-if="models.length" class="mt-5 divide-y divide-slate-200 border-t border-slate-200">
                <li v-for="model in models" :key="model.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div><span class="font-semibold text-slate-900">{{ model.make }} {{ model.name }}</span><span v-if="model.status === 'archived'" class="ml-2 text-sm text-slate-500">Archived</span></div>
                    <button type="button" class="h2o-button-secondary" :disabled="modelForm.processing" @click="editModel(model)"><Pencil :size="14" /> Edit</button>
                </li>
            </ul>
            <p v-else class="mt-5 border-t border-slate-200 pt-4 text-sm text-slate-500">No dealer models have been added.</p>
        </section>

        <section class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="global-models">
            <h2 id="global-models" class="font-bold text-slate-900">Global makes and models</h2>
            <p class="mt-1 text-sm text-slate-600">Read-only · Managed in the back office</p>

            <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="searchGlobalModels">
                <label class="min-w-0 flex-1">
                    <span class="h2o-label">Search global models</span>
                    <input v-model="globalSearch.global_search" type="search" maxlength="100" placeholder="Make or model" class="h2o-field mt-1 w-full">
                </label>
                <button type="submit" class="h2o-button-secondary" :disabled="globalSearch.processing">Search</button>
            </form>

            <div v-if="global_models.data.length" class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm" aria-labelledby="global-models">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr><th scope="col" class="px-3 py-2">Make</th><th scope="col" class="px-3 py-2">Model</th><th scope="col" class="px-3 py-2">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="model in global_models.data" :key="model.id">
                            <td class="px-3 py-2">{{ model.make }}</td>
                            <td class="px-3 py-2 font-semibold">{{ model.name }}</td>
                            <td class="px-3 py-2 capitalize">{{ model.status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="mt-4 text-sm text-slate-500">
                {{ global_models.total ? 'No global models on this page.' : global_search ? 'No global models match your search.' : 'No global models available.' }}
            </p>

            <nav v-if="global_models.total" class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600" aria-label="Global model pages">
                <span v-if="global_models.from !== null">{{ global_models.from }}–{{ global_models.to }} of {{ global_models.total }} models</span>
                <div class="flex gap-2">
                    <Link v-if="global_models.prev_page_url" :href="global_models.prev_page_url" preserve-state preserve-scroll class="h2o-button-secondary">Previous</Link>
                    <Link v-if="global_models.next_page_url" :href="global_models.next_page_url" preserve-state preserve-scroll class="h2o-button-secondary">Next</Link>
                </div>
            </nav>
        </section>

        <form class="mt-5 space-y-4" @submit.prevent="typeForm.put(types_update_url, { preserveScroll: true })">
            <section v-for="group in typeGroups" :key="group.key" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm" :aria-labelledby="`dealer-${group.key}`">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 :id="`dealer-${group.key}`" class="font-bold text-slate-900">{{ group.title }}</h2>
                    <button type="button" class="h2o-button-secondary" :disabled="typeForm.processing || typeForm[group.key].length >= 200" @click="typeForm[group.key].push({ name: '', motorcheck: '', status: 'active' })"><Plus :size="16" /> Add {{ group.item }}</button>
                </div>
                <div v-for="(row, index) in typeForm[group.key]" :key="index" class="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-[1fr_1fr_9rem_auto] sm:items-end">
                    <label><span class="h2o-label">Name</span><input v-model="row.name" required :maxlength="group.maxLength" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">MotorCheck aliases (optional)</span><input v-model="row.motorcheck" maxlength="255" placeholder="Separate aliases with commas" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Status</span><select v-model="row.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="archived">Archived</option></select></label>
                    <button v-if="index >= props[group.key].length" type="button" class="h2o-button-secondary" :disabled="typeForm.processing" :aria-label="`Remove new ${group.item}`" @click="typeForm[group.key].splice(index, 1)"><X :size="16" /></button>
                </div>
            </section>
            <p v-for="(error, field) in typeForm.errors" :key="field" class="h2o-error" role="alert">{{ error }}</p>
            <button type="submit" class="h2o-button-primary" :disabled="typeForm.processing || !typeForm.isDirty"><Save :size="16" /> Save fuel and body types</button>
        </form>
    </DealerLayout>
</template>
