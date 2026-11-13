<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { http, HttpError } from '../http';
import XeroSyncPanel, { type XeroRecord } from './XeroSyncPanel.vue';

interface PurchaseState {
    document_url: string | null;
    legacy_xero_id: string | null;
    document: { id: number; label: string; currency: string; gross_total: string; status: string | null; lines: Array<{ id: number; description: string; vat_rate: string; xero_code: string | null }> } | null;
    sync: XeroRecord | null;
}
interface ExistingInvoice { remote_id: string; remote_number: string | null; status: string; currency: string; total: number; amount_due: number | null; message: string }
const props = defineProps<{ url: string; allowManagement: boolean; review?: boolean }>();
const state = ref<PurchaseState | null>(null);
const existing = ref<ExistingInvoice | null>(null);
const busy = ref(false);
const error = ref('');
const endpoints = { send: `${props.url}/send`, inspect: `${props.url}/inspect`, catalogue: `${props.url}/catalogue`, tracking: `${props.url}/tracking` };
const fail = (caught: unknown): void => { error.value = caught instanceof HttpError ? Object.values(caught.data.errors ?? {}).flat().join(' ') || caught.message : caught instanceof Error ? caught.message : 'The supplier invoice request failed.'; };
const load = async (prepare = false): Promise<void> => {
    busy.value = true; error.value = '';
    try { state.value = await http<PurchaseState>(props.url, prepare ? { method: 'POST' } : undefined); }
    catch (caught) { fail(caught); } finally { busy.value = false; }
};
const verify = async (): Promise<void> => {
    busy.value = true; error.value = ''; existing.value = null;
    try { existing.value = await http<ExistingInvoice>(`${props.url}/verify-existing`, { method: 'POST' }); }
    catch (caught) { fail(caught); } finally { busy.value = false; }
};
const panel = ref<HTMLElement | null>(null);
onMounted(() => {
    if (props.review) panel.value?.scrollIntoView();
    void load();
});
</script>
<template>
    <section ref="panel" class="rounded-lg border border-slate-200 bg-white p-5">
        <h2 class="font-bold text-slate-950">Supplier invoice · Xero</h2>
        <p v-if="busy" role="status" class="mt-2 text-sm text-slate-500">Processing supplier invoice...</p>
        <p v-if="error" role="alert" class="mt-2 text-sm text-red-700">{{ error }}</p>
        <template v-if="state?.document">
            <div class="my-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>{{ state.document.label }} · {{ state.document.currency }} {{ state.document.gross_total }}</span>
                <a v-if="state.document_url" :href="state.document_url" class="text-h2o-800 underline">Open purchase bill</a>
            </div>
            <XeroSyncPanel :key="state.document.id" type="document" :entity-id="state.document.id" :initial="state.sync" :status="state.document.status || 'not_sent'" :lines="state.document.lines" :endpoints="endpoints" :hide-management-links="!allowManagement" :load-catalogue="review" />
        </template>
        <template v-else-if="state?.legacy_xero_id">
            <p class="mt-2 break-all text-sm">Existing Xero supplier invoice: {{ state.legacy_xero_id }}</p>
            <p class="mt-1 text-sm text-slate-500">Check the invoice already linked to this vehicle before attempting another export.</p>
            <button type="button" class="h2o-button-secondary mt-3" :disabled="busy" @click="verify">Check existing supplier invoice</button>
            <div v-if="existing" role="status" class="mt-3 rounded bg-emerald-50 p-3 text-sm text-emerald-900">
                <p>{{ existing.message }}</p>
                <p class="mt-1">{{ existing.remote_number }} · {{ existing.status }} · {{ existing.currency }} {{ existing.total }}</p>
                <p v-if="existing.amount_due != null">Outstanding: {{ existing.currency }} {{ existing.amount_due }}</p>
            </div>
        </template>
        <template v-else-if="state">
            <p class="mt-2 text-sm text-slate-500">Prepare the supplier invoice using this vehicle’s purchase details, then review its account, VAT and tracking before sending to Xero.</p>
            <button type="button" class="h2o-button-primary mt-3" :disabled="busy" @click="load(true)">Prepare supplier invoice</button>
        </template>
        <button v-else-if="!busy" type="button" class="h2o-button-secondary mt-3" @click="load()">Reload supplier invoice</button>
    </section>
</template>
