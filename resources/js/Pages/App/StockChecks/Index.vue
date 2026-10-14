<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { useTableSort } from '../../../composables/useTableSort';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http, HttpError } from '../../../http';

type Flag = 'missing_stock' | 'wrong_lender' | 'matched' | 'no_lender';
interface Row {
    key: string; vehicle_id: number | null; chassis: string; registration: string; description: string;
    stock_number: string; stock_list: string; lender: string; flag: Flag; note: string; ambiguous: boolean;
    current_balance: string | null; balance: string | null; can_apply: boolean;
    days_in_stock: number | ''; odometer: number | ''; colour: string;
}
const props = defineProps<{ inventory: { count: number; stock_lists: Array<{ name: string; count: number }> } }>();
const flags: Flag[] = ['missing_stock', 'wrong_lender', 'matched', 'no_lender'];
const labels: Record<Flag, string> = { missing_stock: 'Missing from stock', wrong_lender: 'Wrong lender', matched: 'Reconciled', no_lender: 'No lender' };
const colours: Record<Flag, string> = { missing_stock: 'bg-red-50', wrong_lender: 'bg-orange-50', matched: 'bg-emerald-50', no_lender: 'bg-blue-50' };
const glyphs: Record<Flag, string> = { missing_stock: '🔴', wrong_lender: '🟠', matched: '🟢', no_lender: '🔵' };
const uploads = ref<Array<{ key: number; file: File; lender: string; aliases: string; count?: number }>>([]);
const lenderNames = computed(() => props.inventory.stock_lists.map((list) => list.name).filter((name) => name !== 'None').sort());
const rows = ref<Row[]>([]);
const summary = ref<Record<string, number>>({});
const shownFlags = ref<Flag[]>([...flags]);
const visible = computed(() => rows.value.filter((row) => shownFlags.value.includes(row.flag)));
const eligible = computed(() => rows.value.filter((row) => row.can_apply && row.vehicle_id !== null).map((row) => row.vehicle_id as number));
const selected = ref<number[]>([]);
const token = ref('');
const applied = ref(false);
const busy = ref(false);
const message = ref('');
const error = ref('');
const confirmIds = ref<number[]>([]);
const confirmOpen = ref(false);
let nextKey = 1;

const reset = (): void => { token.value = ''; rows.value = []; summary.value = {}; selected.value = []; applied.value = false; };
const add = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const normalise = (name: string): string => name.replace(/\.[^/.]+$/, '').trim().toLowerCase().replace(/[\s_/-]+/g, '');
    for (const file of Array.from(input.files ?? [])) {
        const filename = normalise(file.name);
        const lender = lenderNames.value.find((name) => filename.includes(normalise(name)) || normalise(name).includes(filename)) ?? '';
        uploads.value.push({ key: nextKey++, file, lender, aliases: '' });
    }
    input.value = ''; reset();
};
const failure = (caught: unknown): void => {
    const details = caught instanceof HttpError ? caught.data.errors as Record<string, string[]> | undefined : undefined;
    error.value = details ? Object.values(details).flat().join(' ') : caught instanceof Error ? caught.message : 'The request failed.';
};
const reconcile = async (): Promise<void> => {
    busy.value = true; error.value = ''; message.value = ''; reset();
    const body = new FormData();
    uploads.value.forEach((upload, i) => {
        body.append('files[' + i + '][file]', upload.file); body.append('files[' + i + '][lender]', upload.lender); body.append('files[' + i + '][aliases]', upload.aliases);
    });
    try {
        const result = await http<{ rows: Row[]; summary: Record<string, number>; token: string; uploads: Array<{ count: number }> }>('/app/manage/stock-check/reconcile', { method: 'POST', body });
        rows.value = result.rows; summary.value = result.summary; token.value = result.token;
        result.uploads.forEach((upload, i) => { if (uploads.value[i]) uploads.value[i]!.count = upload.count; });
    } catch (caught) { failure(caught); } finally { busy.value = false; }
};
const requestApply = (ids: number[]): void => { confirmIds.value = [...ids]; confirmOpen.value = true; };
const apply = async (): Promise<void> => {
    busy.value = true; error.value = '';
    try {
        const result = await http<{ updated: number }>('/app/manage/stock-check/apply', { method: 'POST', body: JSON.stringify({ token: token.value, vehicle_ids: confirmIds.value }) });
        message.value = result.updated ? result.updated + ' stock balances updated. Reconcile again to review current balances.' : 'All selected stock balances are up to date.';
        applied.value = true; selected.value = []; confirmOpen.value = false;
    } catch (caught) { failure(caught); confirmOpen.value = false; } finally { busy.value = false; }
};
const save = (blob: Blob, filename: string): void => {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a'); link.href = url; link.download = filename;
    document.body.appendChild(link); link.click(); link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
};
const downloadCsv = (): void => {
    const escape = (value: unknown): string => '"' + String(value ?? '').replace(/"/g, '""').replace(/^[\t\r\n ]*[=+@-]/, "'$&") + '"';
    const csv = [['Flag', 'Stock No', 'Description', 'Vehicle Reg', 'Chassis', 'Stock List', 'Note', 'Stock Balance', 'Days In Stock', 'Odometer', 'Colour'],
        ...visible.value.map((row) => [labels[row.flag], row.stock_number, row.description, row.registration, row.chassis, row.stock_list, row.note, row.balance, row.days_in_stock, row.odometer, row.colour])]
        .map((row) => row.map(escape).join(',')).join('\r\n');
    save(new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' }), 'stock-check.csv');
};
const downloadReport = async (format: 'xlsx' | 'pdf'): Promise<void> => {
    busy.value = true; error.value = '';
    try {
        const query = new URLSearchParams({ token: token.value, format });
        shownFlags.value.forEach((flag) => query.append('flags[]', flag));
        const response = await fetch('/app/manage/stock-check/export?' + query, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) throw new HttpError(response.status, await response.json());
        if (response.redirected || !response.headers.get('Content-Type')?.includes(format === 'pdf' ? 'application/pdf' : 'spreadsheetml.sheet')) throw new Error('Your session expired. Sign in and reconcile again.');
        save(await response.blob(), 'stock-reconciled-' + new Date().toISOString().slice(0, 10) + '.' + format);
    } catch (caught) { failure(caught); } finally { busy.value = false; }
};
const { rows: sortedRows, sort: tableSort, setSort } = useTableSort(() => visible.value, { flag: row => labels[row.flag], stock_number: row => row.stock_number, description: row => row.description, registration: row => row.registration, chassis: row => row.chassis, stock_list: row => row.stock_list, note: row => row.note, balance: row => row.balance === null ? null : Number(row.balance), current_balance: row => row.current_balance === null ? null : Number(row.current_balance) });
</script>

<template>
    <Head title="Stock Check" />
    <DealerLayout>
        <h1 class="text-2xl font-bold">Stock Reconciler</h1>
        <p class="mt-1 text-sm text-slate-500">Match your current stock against lender files by chassis number. Balances are used without currency conversion.</p>
        <section class="mt-5 rounded-lg border bg-slate-50 p-4">
            <strong>Current Stock: {{ inventory.count }} vehicles</strong>
            <div class="mt-2 flex flex-wrap gap-2">
                <span v-for="list in inventory.stock_lists" :key="list.name" class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold">{{ list.name }}: {{ list.count }}</span>
            </div>
        </section>
        <section class="mt-5 rounded-lg border bg-white p-5">
            <h2 class="text-lg font-bold">Upload Lender File</h2>
            <label for="lender-files" class="mt-3 block text-sm font-semibold">CSV / XLS / XLSX (up to 10 files, 2 MB each)</label>
            <input id="lender-files" type="file" multiple accept=".csv,.xls,.xlsx" :disabled="busy" class="mt-2" @change="add">
            <p class="mt-2 text-sm text-slate-500">Add multiple files for the same lender. Use “Also covers” for stock-list aliases. Excel files use the first worksheet.</p>
            <datalist id="stock-check-lenders"><option v-for="name in lenderNames" :key="name" :value="name" /></datalist>
            <form id="stock-check-upload" class="mt-4 space-y-3" @submit.prevent="reconcile">
                <div v-for="(upload, index) in uploads" :key="upload.key" class="grid gap-3 rounded border bg-slate-50 p-3 sm:grid-cols-4">
                    <div class="text-sm">{{ upload.file.name }}<div v-if="upload.count !== undefined" class="mt-1 text-xs text-slate-500">{{ upload.count }} chassis numbers</div></div>
                    <label class="text-sm font-semibold">Lender name<input v-model="upload.lender" list="stock-check-lenders" required maxlength="255" :disabled="busy" class="h2o-field w-full" @input="reset"></label>
                    <label class="text-sm font-semibold">Also covers (comma separated)<input v-model="upload.aliases" list="stock-check-lenders" maxlength="1000" :disabled="busy" class="h2o-field w-full" @input="reset"></label>
                    <button type="button" class="h2o-button-secondary self-end" :disabled="busy" @click="uploads.splice(index, 1); reset()">Remove</button>
                </div>
            </form>
        </section>
        <p v-if="error" role="alert" class="mt-4 text-red-700">{{ error }}</p>
        <p v-if="message" role="status" class="mt-4 text-emerald-700">{{ message }}</p>
        <section class="mt-5 rounded-lg border bg-white p-5">
            <h2 class="text-lg font-bold">Reconcile</h2>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" form="stock-check-upload" class="h2o-button-primary" :disabled="busy || !uploads.length || uploads.length > 10">{{ busy ? 'Processing...' : 'Run Reconciliation' }}</button>
                <button type="button" class="h2o-button-secondary" :disabled="busy || !token || !visible.length" @click="downloadReport('xlsx')">Download Excel</button>
                <button type="button" class="h2o-button-secondary" :disabled="busy || !token || !visible.length" @click="downloadReport('pdf')">Download PDF</button>
                <button type="button" class="h2o-button-secondary" :disabled="busy || !visible.length" @click="downloadCsv">Download CSV</button>
                <button type="button" class="h2o-button-primary sm:ml-auto" :disabled="busy || !token || applied || !eligible.length" @click="requestApply(eligible)">Update Stock Balances<span v-if="token"> ({{ eligible.length }})</span></button>
            </div>
            <p v-if="!rows.length" class="mt-3 text-sm text-slate-500">Upload lender files and run reconciliation to enable downloads and balance updates.</p>
            <div v-if="rows.length" class="mt-5">
                <div class="grid gap-3 sm:grid-cols-4">
                    <div v-for="flag in flags" :key="flag" class="rounded border p-3" :class="colours[flag]">
                        <div class="text-sm font-semibold">{{ glyphs[flag] }} {{ labels[flag] }}</div><div class="mt-1 text-2xl font-bold">{{ summary[flag] ?? 0 }}</div>
                    </div>
                </div>
                <p v-if="summary.ambiguous" class="mt-3 text-sm text-amber-800">{{ summary.ambiguous }} ambiguous matches cannot update balances. Check duplicate chassis or conflicting lender balances.</p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <label v-for="flag in flags" :key="flag" class="flex items-center gap-1.5 text-sm"><input v-model="shownFlags" type="checkbox" :value="flag">{{ glyphs[flag] }} {{ labels[flag] }}</label>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr><th class="p-2">Select</th><SortableTableHeading class="p-2" column="flag" label="Flag" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="stock_number" label="Stock No" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="description" label="Description" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="registration" label="Vehicle Reg" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="chassis" label="Chassis" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="stock_list" label="Stock List" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="note" label="Note" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="balance" label="Stock Balance" local :sort="tableSort" @sort="setSort" /><SortableTableHeading class="p-2" column="current_balance" label="Current Balance" local :sort="tableSort" @sort="setSort" /></tr></thead>
                        <tbody>
                            <tr v-for="row in sortedRows" :key="row.key" class="border-t" :class="colours[row.flag]">
                                <td class="p-2"><input v-if="row.can_apply && row.vehicle_id" v-model="selected" type="checkbox" :value="row.vehicle_id" :disabled="busy || applied" :aria-label="'Update balance for ' + row.chassis"></td>
                                <td class="p-2 whitespace-nowrap">{{ glyphs[row.flag] }} {{ labels[row.flag] }}</td><td class="p-2">{{ row.stock_number || '—' }}</td>
                                <td class="p-2">{{ row.description }}</td>
                                <td class="p-2"><Link v-if="row.vehicle_id" :href="'/app/vehicles/' + row.vehicle_id" class="font-semibold text-h2o-800">{{ row.registration || '—' }}</Link><span v-else>{{ row.registration || '—' }}</span></td>
                                <td class="p-2 font-mono text-xs">{{ row.chassis || '—' }}</td><td class="p-2">{{ row.stock_list || '—' }}</td>
                                <td class="p-2 text-xs">{{ row.note }}<strong v-if="row.ambiguous" class="mt-1 block text-amber-800">Ambiguous match — update blocked</strong></td>
                                <td class="p-2">{{ row.balance ?? '—' }}</td><td class="p-2">{{ row.current_balance ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <p class="text-sm text-slate-500">Showing {{ visible.length }} of {{ rows.length }} rows.</p>
                    <button v-if="selected.length" type="button" class="h2o-button-secondary ml-auto" :disabled="busy || applied" @click="requestApply(selected)">Update {{ selected.length }} selected balances</button>
                </div>
            </div>
        </section>
        <ConfirmDialog :open="confirmOpen" title="Update stock balances" :description="'Apply lender balances to ' + confirmIds.length + ' vehicles? This updates stocking balances only. The batch includes the selected eligible vehicles regardless of the colour filters.'" confirm-label="Update balances" :processing="busy" @close="confirmOpen = false" @confirm="apply" />
    </DealerLayout>
</template>
