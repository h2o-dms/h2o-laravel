<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http, HttpError } from '../../../http';

interface Row { key: string; vehicle_id: number | null; chassis: string; registration: string; description: string; stock_number: string; stock_list: string; lender: string; flag: string; current_balance: string | null; balance: string | null; can_apply: boolean }
const uploads = ref<Array<{ key: number; file: File; lender: string; aliases: string }>>([]);
let nextKey = 1;
const rows = ref<Row[]>([]);
const summary = ref<Record<string, number>>({});
const labels: Record<string, string> = { matched: 'Reconciled', wrong_lender: 'Wrong lender / absent from lender file', missing_stock: 'Missing from stock', no_lender: 'No lender identified', ambiguous: 'Ambiguous match' };
const filter = ref('');
const visible = computed(() => rows.value.filter((row) => !filter.value || row.flag === filter.value));
const selected = ref<number[]>([]);
const token = ref('');
const busy = ref(false);
const message = ref('');
const error = ref('');
const reset = (): void => { token.value = ''; rows.value = []; summary.value = {}; selected.value = []; };
const add = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    for (const file of Array.from(input.files ?? [])) uploads.value.push({ key: nextKey++, file, lender: '', aliases: '' });
    input.value = '';
    reset();
};
const failure = (caught: unknown): void => {
    const details = caught instanceof HttpError ? caught.data.errors as Record<string, string[]> | undefined : undefined;
    error.value = details ? Object.values(details).flat().join(' ') : caught instanceof Error ? caught.message : 'The request failed.';
};
const reconcile = async (): Promise<void> => {
    busy.value = true; error.value = ''; message.value = ''; reset();
    const body = new FormData();
    uploads.value.forEach((upload, i) => { body.append(`files[${i}][file]`, upload.file); body.append(`files[${i}][lender]`, upload.lender); body.append(`files[${i}][aliases]`, upload.aliases); });
    try {
        const result = await http<{ rows: Row[]; summary: Record<string, number>; token: string }>('/app/manage/stock-check/reconcile', { method: 'POST', body });
        rows.value = result.rows; summary.value = result.summary; token.value = result.token;
    } catch (caught) { failure(caught); } finally { busy.value = false; }
};
const apply = async (): Promise<void> => {
    busy.value = true; error.value = '';
    try {
        const result = await http<{ updated: number }>('/app/manage/stock-check/apply', { method: 'POST', body: JSON.stringify({ token: token.value, vehicle_ids: selected.value }) });
        message.value = `${result.updated} stock balances updated. Reconcile again to review current balances.`; token.value = ''; selected.value = [];
    } catch (caught) { failure(caught); } finally { busy.value = false; }
};
const download = (): void => {
    const escape = (value: unknown): string => `"${String(value ?? '').replace(/"/g, '""').replace(/^[\t\r\n ]*[=+@-]/, "'$&")}"`;
    const csv = [['Status', 'Stock number', 'Registration', 'Chassis', 'Description', 'Stock list', 'Lender', 'Current balance', 'CSV balance'],
        ...visible.value.map((row) => [labels[row.flag], row.stock_number, row.registration, row.chassis, row.description, row.stock_list, row.lender, row.current_balance, row.balance])]
        .map((row) => row.map(escape).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a'); link.href = url; link.download = 'stock-check.csv'; link.click(); URL.revokeObjectURL(url);
};
</script>
<template>
    <Head title="Stock Check" /><DealerLayout>
        <h1 class="text-2xl font-bold">Stock Check</h1><p class="mt-1 text-sm text-slate-500">Reconcile current stock against lender CSVs by chassis. Balances are used as provided, without currency conversion.</p>
        <section class="mt-5 rounded-lg border bg-white p-5">
            <label for="lender-files" class="h2o-label">Lender CSV files (up to 10, 2 MB each)</label><input id="lender-files" type="file" multiple accept=".csv" :disabled="busy" class="ml-3" @change="add">
            <p class="mt-2 text-sm text-slate-500">Required: Chassis or VIN. Optional: Description, Registration, Utilised or Stock balance. Use “Also covers” for stock-list aliases.</p>
            <form class="mt-4 space-y-3" @submit.prevent="reconcile">
                <div v-for="(upload, index) in uploads" :key="upload.key" class="grid gap-3 sm:grid-cols-4"><div class="text-sm">{{ upload.file.name }}</div><label class="text-sm">Lender / stock list<input v-model="upload.lender" required maxlength="255" :disabled="busy" class="h2o-field w-full" @input="reset"></label><label class="text-sm">Also covers (comma separated)<input v-model="upload.aliases" maxlength="1000" :disabled="busy" class="h2o-field w-full" @input="reset"></label><button type="button" class="h2o-button-secondary" :disabled="busy" @click="uploads.splice(index, 1); reset()">Remove</button></div>
                <button class="h2o-button-primary" :disabled="busy || !uploads.length || uploads.length > 10">{{ busy ? 'Processing...' : 'Reconcile stock' }}</button>
            </form>
        </section>
        <p v-if="error" role="alert" class="mt-4 text-red-700">{{ error }}</p><p v-if="message" role="status" class="mt-4 text-emerald-700">{{ message }}</p>
        <section v-if="rows.length" class="mt-5 rounded-lg border bg-white p-5">
            <div class="flex flex-wrap gap-3"><button type="button" class="h2o-button-secondary" @click="filter = ''">All {{ rows.length }}</button><button v-for="(count, flag) in summary" :key="flag" type="button" class="h2o-button-secondary" @click="filter = String(flag)">{{ labels[flag] }}: {{ count }}</button><button class="h2o-button-secondary" @click="download">Download CSV</button></div>
            <div class="mt-4 overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-2">Update</th><th class="p-2">Status</th><th class="p-2">Vehicle / chassis</th><th class="p-2">Stock list / lender</th><th class="p-2">Current balance</th><th class="p-2">CSV balance</th></tr></thead><tbody><tr v-for="row in visible" :key="row.key" class="border-t"><td class="p-2"><input v-if="row.can_apply && row.vehicle_id" v-model="selected" type="checkbox" :value="row.vehicle_id" :disabled="busy || !token" :aria-label="`Update balance for ${row.chassis}`"></td><td class="p-2">{{ labels[row.flag] }}</td><td class="p-2"><a v-if="row.vehicle_id" :href="`/app/vehicles/${row.vehicle_id}`" class="font-semibold text-h2o-800">{{ row.registration || row.stock_number }}</a><div>{{ row.description }}</div><div class="font-mono text-xs">{{ row.chassis }}</div></td><td class="p-2">{{ row.stock_list || '—' }}<div>{{ row.lender || '—' }}</div></td><td class="p-2">{{ row.current_balance ?? '—' }}</td><td class="p-2">{{ row.balance ?? '—' }}</td></tr></tbody></table></div>
            <button class="h2o-button-primary mt-4" :disabled="busy || !token || !selected.length" @click="apply">Update {{ selected.length }} selected balances</button>
        </section>
    </DealerLayout>
</template>
