<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';

interface Catalogue {
    accounts: { id: string; code: string; name: string; type: string }[];
    rates: { code: string; name: string; rate: string }[];
}

const catalogue = ref<Catalogue>();
const search = ref('');
const tab = ref<'accounts' | 'vat'>('accounts');
const busy = ref(false);
const error = ref('');
const matches = (...fields: string[]) => fields.join(' ').toLowerCase().includes(search.value.trim().toLowerCase());
const accounts = computed(() => catalogue.value?.accounts.filter((row) => matches(row.code, row.name, row.type)) ?? []);
const rates = computed(() => catalogue.value?.rates.filter((row) => matches(row.code, row.name, row.rate)) ?? []);

async function load(): Promise<void> {
    busy.value = true;
    error.value = '';
    try {
        catalogue.value = await http<Catalogue>('/app/manage/xero/catalogue');
    } catch (caught) {
        error.value = caught instanceof Error ? caught.message : 'Unable to load the Xero catalogue.';
    } finally {
        busy.value = false;
    }
}

onMounted(load);
</script>

<template>
    <Head title="Xero Catalogue" />
    <DealerLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Xero Catalogue</h1>
            <div class="flex gap-2">
                <Link href="/app/manage/xero/mappings" class="h2o-button-secondary">Mappings</Link>
                <button type="button" class="h2o-button-primary" :disabled="busy" @click="load">{{ busy ? 'Loading…' : 'Refresh' }}</button>
            </div>
        </div>
        <p v-if="error" class="h2o-error mt-3" role="alert">{{ error }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="h2o-button-secondary" :aria-pressed="tab === 'accounts'" @click="tab = 'accounts'; search = ''">Chart of accounts</button>
            <button type="button" class="h2o-button-secondary" :aria-pressed="tab === 'vat'" @click="tab = 'vat'; search = ''">VAT rates</button>
        </div>
        <label class="mt-4 block max-w-md text-sm font-semibold">{{ tab === 'accounts' ? 'Search accounts' : 'Search VAT rates' }}
            <input v-model="search" type="search" class="h2o-field mt-1 w-full">
        </label>
        <div v-if="catalogue" class="mt-4">
            <section v-if="tab === 'accounts'" class="overflow-x-auto rounded-lg border bg-white p-4">
                <h2 class="mb-3 font-semibold">Chart of accounts</h2>
                <table class="w-full text-left text-sm">
                    <thead><tr><th class="p-2">Code</th><th class="p-2">Account</th><th class="p-2">Type</th></tr></thead>
                    <tbody class="divide-y"><tr v-for="row in accounts" :key="row.id"><td class="p-2">{{ row.code }}</td><td class="p-2">{{ row.name }}</td><td class="p-2">{{ row.type }}</td></tr></tbody>
                </table>
                <p v-if="!accounts.length" class="p-2 text-sm text-slate-500">No matching accounts.</p>
            </section>
            <section v-else class="overflow-x-auto rounded-lg border bg-white p-4">
                <h2 class="mb-3 font-semibold">VAT rates</h2>
                <table class="w-full text-left text-sm">
                    <thead><tr><th class="p-2">Code</th><th class="p-2">Rate name</th><th class="p-2 text-right">VAT</th></tr></thead>
                    <tbody class="divide-y"><tr v-for="row in rates" :key="row.code"><td class="p-2">{{ row.code }}</td><td class="p-2">{{ row.name }}</td><td class="p-2 text-right">{{ row.rate }}%</td></tr></tbody>
                </table>
                <p v-if="!rates.length" class="p-2 text-sm text-slate-500">No matching VAT rates.</p>
            </section>
        </div>
    </DealerLayout>
</template>
