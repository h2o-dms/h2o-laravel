<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http, HttpError } from '../../../http';

type Kind = 'vehicle' | 'cost' | 'parts';
interface Option { code: string; name: string }
interface Item {
    scope: string; name: string; kind: Kind; codes: string[]; defaults: Record<string, string>;
    fields: Record<string, [string, string]>; allowed: Option[];
}
interface MappingData {
    tenant: string; items: Item[]; choices: Record<string, Option[]>;
    vat: { id: number; name: string; rate: string; selected: string; options: Option[] }[];
}

const data = ref<MappingData>();
const kind = ref<Kind>('vehicle');
const scope = ref('');
const search = ref('');
const busy = ref(false);
const error = ref('');
const status = ref('');
const items = computed(() => data.value?.items.filter((entry) => entry.kind === kind.value) ?? []);
const item = computed(() => items.value.find((entry) => entry.scope === scope.value));
const allowed = computed(() => item.value?.allowed.filter((account) => item.value?.codes.includes(account.code)
    || (account.code + ' ' + account.name).toLowerCase().includes(search.value.trim().toLowerCase())) ?? []);
const missing = computed(() => item.value?.codes.filter((code) => !item.value?.allowed.some((option) => option.code === code)) ?? []);
const defaultsFor = (field: string) => (data.value?.choices[field] ?? []).filter((option) =>
    !item.value?.codes.length || item.value.codes.includes(option.code));
const costAccount = computed({
    get: () => item.value?.codes[0] ?? '',
    set: (code: string) => { if (item.value) item.value.codes = code ? [code] : []; },
});

function failure(caught: unknown): void {
    const errors = caught instanceof HttpError ? caught.data.errors as Record<string, string[]> | undefined : undefined;
    error.value = errors ? Object.values(errors).flat().join(' ') : caught instanceof Error ? caught.message : 'The Xero request failed.';
}

async function load(): Promise<void> {
    busy.value = true;
    error.value = '';
    status.value = '';
    try {
        data.value = await http<MappingData>('/app/manage/xero/mappings/data');
        if (!item.value) scope.value = items.value[0]?.scope ?? '';
    } catch (caught) {
        failure(caught);
    } finally {
        busy.value = false;
    }
}

async function save(vat = false): Promise<void> {
    if (!data.value || (!vat && !item.value)) return;
    busy.value = true;
    error.value = '';
    status.value = '';
    try {
        const payload = vat
            ? { scope: 'parts-vat', vat: Object.fromEntries(data.value.vat.map((rate) => [rate.id, rate.selected])) }
            : { scope: scope.value, codes: item.value?.codes, defaults: item.value?.defaults };
        const response = await http<{ message: string }>('/app/manage/xero/mappings', {
            method: 'PUT', body: JSON.stringify({ tenant: data.value.tenant, ...payload }),
        });
        status.value = response.message;
    } catch (caught) {
        failure(caught);
    } finally {
        busy.value = false;
    }
}

onMounted(load);
</script>

<template>
    <Head title="Xero Mappings" />
    <DealerLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Xero Mappings</h1>
            <div class="flex gap-2">
                <Link href="/app/manage/xero/catalogue/view" class="h2o-button-secondary">Catalogue</Link>
                <Link href="/app/manage/integrations" class="h2o-button-secondary">Dealer defaults</Link>
                <button type="button" class="h2o-button-secondary" :disabled="busy" @click="load">{{ busy ? 'Working…' : 'Refresh' }}</button>
            </div>
        </div>
        <p v-if="error" class="h2o-error mt-3" role="alert">{{ error }}</p>
        <p v-if="status" class="mt-3 text-sm text-emerald-700" role="status">{{ status }}</p>

        <form v-if="data" class="mt-4 space-y-4 rounded-lg border bg-white p-4" @submit.prevent="save()">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-semibold">Mapping type
                    <select v-model="kind" class="h2o-field mt-1 w-full" :disabled="busy" @change="scope = items[0]?.scope ?? ''; search = ''">
                        <option value="vehicle">Vehicle categories</option><option value="cost">Costs</option><option value="parts">Parts</option>
                    </select>
                </label>
                <label class="block text-sm font-semibold">Item
                    <select v-model="scope" class="h2o-field mt-1 w-full" :disabled="busy" @change="search = ''">
                        <option v-if="!items.length" value="">No items available</option>
                        <option v-for="entry in items" :key="entry.scope" :value="entry.scope">{{ entry.name }}</option>
                    </select>
                </label>
            </div>
            <template v-if="item">
                <label v-if="kind === 'cost'" class="block max-w-lg text-sm font-semibold">Xero account
                    <select v-model="costAccount" class="h2o-field mt-1 w-full">
                        <option value="">Use the existing account or dealer default</option>
                        <option v-for="code in missing" :key="code" :value="code" disabled>{{ code }} · unavailable</option>
                        <option v-for="option in item.allowed" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                    </select>
                </label>
                <fieldset v-else class="space-y-2">
                    <legend class="text-sm font-semibold">Allowed accounts</legend>
                    <p class="text-sm text-slate-600">Leave all accounts unchecked to allow any eligible account.</p>
                    <input v-model="search" type="search" aria-label="Search accounts" placeholder="Search accounts" class="h2o-field w-full max-w-md">
                    <div class="grid max-h-48 gap-1 overflow-y-auto rounded border p-2 sm:grid-cols-2">
                        <label v-for="code in missing" :key="code" class="flex gap-2 p-1 text-sm"><input v-model="item.codes" type="checkbox" :value="code">{{ code }} · unavailable</label>
                        <label v-for="account in allowed" :key="account.code" class="flex gap-2 p-1 text-sm"><input v-model="item.codes" type="checkbox" :value="account.code">{{ account.code }} · {{ account.name }}</label>
                        <p v-if="!allowed.length && !missing.length" class="text-sm text-slate-500">No matching accounts.</p>
                    </div>
                </fieldset>
                <div v-if="Object.keys(item.fields).length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <label v-for="([label, field], key) in item.fields" :key="key" class="block text-sm font-semibold">{{ label }}
                        <select v-model="item.defaults[key]" class="h2o-field mt-1 w-full">
                            <option :value="undefined">Use the existing account or dealer default</option>
                            <option v-if="item.defaults[key] && !defaultsFor(field).some((option) => option.code === item?.defaults[key])" :value="item.defaults[key]" disabled>{{ item.defaults[key] }} · unavailable</option>
                            <option v-for="option in defaultsFor(field)" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                        </select>
                    </label>
                </div>
                <button type="submit" class="h2o-button-primary" :disabled="busy">Save account mapping</button>
            </template>
        </form>

        <form v-if="data && kind === 'parts' && data.vat.length" class="mt-4 space-y-3 rounded-lg border bg-white p-4" @submit.prevent="save(true)">
            <h2 class="font-semibold">Parts purchase VAT</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <label v-for="rate in data.vat" :key="rate.id" class="block text-sm font-semibold">{{ rate.name }} · {{ rate.rate }}%
                    <select v-model="rate.selected" class="h2o-field mt-1 w-full">
                        <option value="">Use the default Xero VAT rate</option>
                        <option v-if="rate.selected && !rate.options.some((option) => option.code === rate.selected)" :value="rate.selected" disabled>{{ rate.selected }} · unavailable</option>
                        <option v-for="option in rate.options" :key="option.code" :value="option.code">{{ option.name }} · {{ option.code }}</option>
                    </select>
                </label>
            </div>
            <button type="submit" class="h2o-button-primary" :disabled="busy">Save VAT mappings</button>
        </form>
    </DealerLayout>
</template>
