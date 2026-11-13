<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
import { http, HttpError } from '../../../http';
const props = defineProps<{ dealer: { id: number; name: string }; connected: boolean; organisation: string | null; connection_error: string | null; total: number; syncs: Array<{ entity_id: number; status: string; remote_number: string | null; error: string | null }> }>();
const busy = ref(false); const stopping = ref(false); const processed = ref(0); const error = ref('');
const results = ref<Array<{ id?: number; name?: string; status: string; error: string | null }>>([]);
const direction = ref<'from-xero' | 'to-xero'>('to-xero');
const totals = () => results.value.reduce<Record<string, number>>((counts, row) => ({ ...counts, [row.status]: (counts[row.status] ?? 0) + 1 }), {});
const importContacts = async (): Promise<void> => {
    if (!window.confirm(`Import active contacts from Xero into ${props.dealer.name}? Linked contacts will be updated. Consent preferences are preserved.`)) return;
    direction.value = 'from-xero'; busy.value = true; stopping.value = false; error.value = ''; processed.value = 0; results.value = [];
    try {
        let currentPage = 1;
        do {
            const batch: { results: typeof results.value; has_more: boolean } = await http(`/admin/dealers/${props.dealer.id}/xero-contacts/import`, { method: 'POST', body: JSON.stringify({ page: currentPage }) });
            results.value.push(...batch.results); processed.value += batch.results.length;
            if (!batch.has_more) break;
            currentPage++;
        } while (!stopping.value);
    } catch (caught) { error.value = caught instanceof HttpError ? Object.values(caught.data.errors ?? {}).flat().join(' ') || caught.message : 'Import stopped. Completed contacts are retained; restarting safely rechecks them.'; }
    finally { busy.value = false; }
};
const run = async (): Promise<void> => {
    direction.value = 'to-xero';
    busy.value = true; stopping.value = false; error.value = ''; processed.value = 0; results.value = [];
    let after = 0; let last: number | null = null;
    try {
        do {
            const batch: { results: typeof results.value; after_id: number; last_id: number; has_more: boolean } = await http(`/admin/dealers/${props.dealer.id}/xero-contacts`, { method: 'POST', body: JSON.stringify({ after_id: after, last_id: last }) });
            results.value.push(...batch.results); processed.value += batch.results.length; after = batch.after_id; last = batch.last_id;
            if (!batch.has_more) break;
        } while (!stopping.value);
    } catch (caught) { error.value = caught instanceof HttpError ? Object.values(caught.data.errors ?? {}).flat().join(' ') || caught.message : caught instanceof Error ? caught.message : 'Synchronisation stopped.'; }
    finally { busy.value = false; }
};
</script>
<template><Head title="Xero contact sync" /><BackofficeLayout><Link :href="`/admin/dealers/${dealer.id}/edit`" class="text-h2o-800 underline">Back to dealer</Link><h1 class="mt-3 text-2xl font-bold">Xero contacts · {{ dealer.name }}</h1><p class="mt-2">{{ total }} active contacts. Import contacts from Xero, then synchronise local changes to the connected organisation.</p><p v-if="organisation" class="mt-3 text-sm text-slate-700">Xero organisation {{ organisation }} · {{ connected ? 'Connected' : 'Disconnected' }}</p><p v-if="connection_error || !connected" role="alert" class="mt-3 text-amber-800">{{ connection_error || 'Connect this dealer to Xero before running synchronisation.' }}</p><div class="mt-4 flex flex-wrap gap-3"><button class="h2o-button-primary" :disabled="busy || !connected" @click="importContacts">Import contacts from Xero</button><button class="h2o-button-primary" :disabled="busy || !connected" @click="run">Synchronise dealer contacts</button><button v-if="busy" class="h2o-button-secondary" @click="stopping = true">Stop after current batch</button></div><p v-if="busy || processed" role="status" class="mt-3">{{ direction === 'from-xero' ? 'Import' : 'Export' }}: {{ processed }} contacts processed{{ busy ? ' · running' : ' · stopped' }}</p><p v-if="error" role="alert" class="mt-3 text-red-700">{{ error }}</p><div v-if="processed" class="mt-3 flex flex-wrap gap-4 text-sm"><span v-for="(count, status) in totals()" :key="status" class="capitalize">{{ status }}: {{ count }}</span></div><ul class="mt-4 space-y-2"><li v-for="(row, index) in results" :key="index">{{ row.name || `Contact #${row.id}` }} · {{ row.status }} <span class="text-red-700">{{ row.error }}</span></li></ul><h2 class="mt-6 font-bold">Recent attempts</h2><ul class="mt-3 space-y-2"><li v-for="row in syncs" :key="row.entity_id">Contact #{{ row.entity_id }} · {{ row.remote_number }} · {{ row.status }} <span class="text-red-700">{{ row.error }}</span></li></ul></BackofficeLayout></template>
