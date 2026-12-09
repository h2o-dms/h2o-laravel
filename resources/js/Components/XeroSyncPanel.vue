<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { http, HttpError } from '../http';
export interface XeroRecord { id: number; pdf_url?: string | null; source_url: string | null; status: string; stale?: boolean; remote_id: string | null; remote_number: string | null; error: string | null; retry_allowed: boolean; remote_state: { Status?: string; CurrencyCode?: string; AmountPaid?: number; AmountDue?: number; AmountCredited?: number; Payments?: Array<{ PaymentID: string; Date?: string; Amount: number; Reference?: string }> } | null; checked_at: string | null; attempts: Array<{ user_id: number; status: string; message: string | null; created: string }> }
interface Line { id: number; description: string; vat_rate: string; xero_code: string | null }
const props = defineProps<{ type: 'document' | 'deposit' | 'contact'; entityId: number; initial?: XeroRecord | null; status: string; lines?: Line[]; reload?: boolean; endpoints?: { send: string; inspect: string; catalogue: string; tracking: string }; hideManagementLinks?: boolean; loadCatalogue?: boolean }>();
const state = ref<XeroRecord | null>(props.initial ?? null);
const busy = ref(false);
const error = ref('');
const remoteId = ref('');
const accounts = ref<Array<{ code: string; name: string }>>([]);
const catalogueLoaded = ref(false);
const mappings = ref<Record<number, { account: string; allowed: string[]; tax_type: string; purchase_tax: boolean }>>({});
const accountsFor = (id: number) => {
    const allowed = mappings.value[id]?.allowed;
    return allowed?.length ? accounts.value.filter((account) => allowed.includes(account.code)) : accounts.value;
};
const tracking = ref<Array<{ id: string; name: string; options: Array<{ id: string; name: string }> }>>([]);
const taxes = ref<Array<{ code: string; name: string; rate: string; purchase?: boolean }>>([]);
const selections = ref<Record<number, { account: string; tax_type: string; tracking: Record<string, string> }>>(Object.fromEntries((props.lines ?? []).map((line) => [line.id, { account: '', tax_type: '', tracking: {} }])));
const synced = computed(() => state.value ? state.value.status === 'synced' && !state.value.stale : ['synced', 'sent'].includes(props.status));
const canEditLines = computed(() => !synced.value && (!state.value || state.value.status === 'failed') && Boolean(props.lines?.length));
const requiresLineReview = computed(() => props.type === 'document' && state.value?.status === 'failed' && !props.lines?.length);
const matchingTaxes = computed(() => Object.fromEntries((props.lines ?? []).map((line) => [
    line.id,
    taxes.value.filter((rate) => Math.abs(Number(rate.rate) - Number(line.vat_rate)) < 0.001
        && (!mappings.value[line.id]?.purchase_tax || rate.purchase)),
])));
const missingTaxRate = computed(() => catalogueLoaded.value && canEditLines.value
    && Object.values(matchingTaxes.value).some((rates) => rates.length === 0));
const paymentDate = (value?: string): string => {
    const timestamp = value?.match(/\/Date\((\d+)/)?.[1];
    return timestamp ? new Date(Number(timestamp)).toISOString().slice(0, 10) : value?.slice(0, 10) ?? '';
};
const failed = (caught: unknown): void => {
    const details = caught instanceof HttpError ? caught.data.errors as Record<string, string[]> | undefined : undefined;
    error.value = details ? Object.values(details).flat().join(' ') : caught instanceof Error ? caught.message : 'The Xero request failed.';
};
const catalogue = async (): Promise<void> => {
    busy.value = true; error.value = '';
    try {
        const url = props.endpoints?.catalogue ?? ('/app/manage/xero/catalogue' + (props.type === 'document' ? '?document=' + props.entityId : ''));
        const result = await http<{ accounts: typeof accounts.value; rates: typeof taxes.value; mappings: typeof mappings.value }>(url);
        accounts.value = result.accounts;
        taxes.value = result.rates;
        mappings.value = result.mappings;
        for (const [id, selection] of Object.entries(selections.value)) {
            const mapping = result.mappings[Number(id)];
            if (!mapping) continue;
            selection.account ||= mapping.account;
            selection.tax_type ||= mapping.tax_type;
        }
        catalogueLoaded.value = true;
        const categories = await http<{ categories: typeof tracking.value }>(props.endpoints?.tracking ?? '/app/manage/xero/tracking');
        tracking.value = categories.categories;
    } catch (caught) { failed(caught); } finally { busy.value = false; }
};
onMounted(() => {
    if (props.loadCatalogue && canEditLines.value) void catalogue();
});
const send = async (): Promise<void> => {
    busy.value = true; error.value = '';
    try {
        state.value = await http<XeroRecord>(props.endpoints?.send ?? (props.type === 'contact' ? `/app/manage/xero/contacts/${props.entityId}/sync` : `/app/manage/xero/${props.type}/${props.entityId}/send`), { method: 'POST', body: JSON.stringify({ lines: selections.value }) });
        if (state.value.status === 'synced' && props.reload) router.reload();
    } catch (caught) { failed(caught); } finally { busy.value = false; }
};
const inspect = async (): Promise<void> => {
    if (!state.value || props.type === 'contact') return;
    busy.value = true; error.value = '';
    try {
        state.value = await http<XeroRecord>(props.endpoints?.inspect ?? `/app/manage/xero/syncs/${state.value.id}/inspect`, { method: 'POST', body: JSON.stringify({ remote_id: remoteId.value || null }) });
        if (props.reload) router.reload();
    } catch (caught) { failed(caught); } finally { busy.value = false; }
};
</script>
<template>
    <section class="rounded border border-slate-200 bg-white p-4 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-bold">Xero · {{ state?.status || status.replaceAll('_', ' ') }}</h3><a v-if="!hideManagementLinks" href="/app/manage/xero" class="text-h2o-800 underline">Export history</a></div>
        <p v-if="error || state?.error" role="alert" class="mt-2 text-red-700">{{ error || state?.error }}</p>
        <p v-if="state?.stale" class="mt-2 text-amber-800">The saved request was confirmed. Send the latest contact details to update changes made after that request.</p>
        <p v-if="state?.remote_id" class="mt-2 break-all font-mono text-xs">{{ state.remote_number }} · {{ state.remote_id }}</p>
        <div v-if="canEditLines" class="mt-3">
            <button type="button" :disabled="busy" class="h2o-button-secondary" @click="catalogue">Load Xero accounts and VAT rates</button>
            <div v-for="line in lines" :key="line.id" class="mt-3 grid gap-2 sm:grid-cols-3">
                <div>{{ line.description }} · VAT {{ line.vat_rate }}%</div>
                <label>
                    Account code
                    <select v-if="catalogueLoaded" v-model="selections[line.id]!.account" class="h2o-field w-full">
                        <option value="">Select an active account</option>
                        <option v-if="selections[line.id]!.account && !accountsFor(line.id).some((account) => account.code === selections[line.id]!.account)" :value="selections[line.id]!.account" disabled>
                            {{ selections[line.id]!.account }} (unavailable)
                        </option>
                        <option v-for="account in accountsFor(line.id)" :key="account.code" :value="account.code">{{ account.code }} · {{ account.name }}</option>
                    </select>
                    <input v-else v-model="selections[line.id]!.account" :placeholder="line.xero_code ?? ''" class="h2o-field w-full" maxlength="50">
                </label>
                <label>
                    Xero tax code
                    <select v-model="selections[line.id]!.tax_type" class="h2o-field w-full" :disabled="!matchingTaxes[line.id]?.length">
                        <option value="">{{ catalogueLoaded && !matchingTaxes[line.id]?.length ? 'No matching VAT rate' : 'Use matching Xero default' }}</option>
                        <option v-for="rate in matchingTaxes[line.id]" :key="rate.code" :value="rate.code">{{ rate.name }} · {{ rate.rate }}%</option>
                    </select>
                    <span v-if="catalogueLoaded && !matchingTaxes[line.id]?.length" class="h2o-error">
                        Xero has no active VAT rate of {{ line.vat_rate }}% in the connected organisation.
                        Check the organisation or its tax rates, then reload the list.
                    </span>
                </label>
                <label v-for="category in tracking" :key="category.id">{{ category.name }}<select v-model="selections[line.id]!.tracking[category.id]" class="h2o-field w-full"><option value="">No tracking</option><option v-for="option in category.options" :key="option.id" :value="option.id">{{ option.name }}</option></select></label>
            </div>
        </div>
        <div v-if="!synced" class="mt-3"><p v-if="state?.status === 'unknown'" class="mb-2 text-amber-800">The result is uncertain. Retry uses the saved request. After five minutes, verify the record ID in Xero before continuing.</p><p v-if="requiresLineReview" class="mb-2 text-amber-800">Open the source document to review accounts and tax rates before retrying.</p><button v-if="(!state || state.retry_allowed) && !requiresLineReview" type="button" class="h2o-button-primary" :disabled="busy || missingTaxRate" @click="send">{{ busy ? 'Processing...' : state?.stale ? 'Send updated contact' : state ? 'Retry export' : 'Send to Xero' }}</button></div>
        <form v-if="state && !synced && type !== 'contact'" class="mt-3 flex flex-wrap gap-2" @submit.prevent="inspect"><label>Xero record ID<input v-model="remoteId" required class="h2o-field ml-2" placeholder="Record UUID"></label><button class="h2o-button-secondary" :disabled="busy">Verify and link</button></form>
        <button v-if="state?.status === 'synced' && type !== 'contact'" type="button" class="h2o-button-secondary mt-3" :disabled="busy" @click="inspect">Refresh Xero status and payments</button>
        <a v-if="!hideManagementLinks && state?.pdf_url" :href="state.pdf_url" class="h2o-button-secondary mt-3">Download original Xero PDF</a>
        <a v-if="!hideManagementLinks && type === 'document' && synced && !state?.pdf_url" :href="`/app/manage/xero/documents/${entityId}/pdf`" class="h2o-button-secondary mt-3">Download original Xero PDF</a>
        <p v-if="type === 'contact' && state?.status === 'unknown' && !state.retry_allowed" class="mt-2 text-amber-800">Open the contact and find its existing Xero contact to verify and link it before sending again.</p>
        <div v-if="state?.remote_state" class="mt-3"><span>{{ state.remote_state.Status }} {{ state.remote_state.CurrencyCode || '' }}</span><span v-if="state.remote_state.AmountPaid != null"> · Paid: {{ state.remote_state.AmountPaid }}</span><span v-if="state.remote_state.AmountDue != null"> · Outstanding: {{ state.remote_state.AmountDue }}</span><span v-if="state.remote_state.AmountCredited != null"> · Credited: {{ state.remote_state.AmountCredited }}</span><ul v-if="state.remote_state.Payments?.length" class="mt-2 space-y-1"><li v-for="payment in state.remote_state.Payments" :key="payment.PaymentID">{{ paymentDate(payment.Date) }} · Payment {{ payment.Amount }} · {{ payment.Reference || payment.PaymentID }}</li></ul><p class="mt-1 text-xs text-slate-500">These are Xero values from the last refresh.</p></div>
        <a v-if="state?.source_url" :href="state.source_url" class="mt-2 block text-h2o-800 underline">Open source record to review accounts and tax settings</a>
        <details v-if="state?.attempts.length" class="mt-3"><summary>Attempt history ({{ state.attempts.length }})</summary><ul class="mt-2 space-y-1"><li v-for="(attempt, index) in state.attempts" :key="index">{{ attempt.created }} · User #{{ attempt.user_id }} · {{ attempt.status }} {{ attempt.message }}</li></ul></details>
    </section>
</template>
