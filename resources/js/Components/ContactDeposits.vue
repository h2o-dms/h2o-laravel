<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import type { AppPageProps } from '../types/page';
import XeroSyncPanel, { type XeroRecord } from './XeroSyncPanel.vue';

interface Deposit { id: number; amount: string; note: string | null; cost_code: string; bank_code: string | null; bank_name: string | null; user_name: string | null; created: string | null; sent: string | null; xero_status: string; xero_reference: string | null; xero_sync: XeroRecord | null }
const props = defineProps<{ deposits: { data: Deposit[]; prev_page_url: string | null; next_page_url: string | null; total: number }; total: string; action: string | null; defaultCode: string; requestUuid: string; forSale?: boolean }>();
const page = usePage<AppPageProps>();
const form = useForm({ amount: '', note: '', cost_code: props.defaultCode, bank_code: '', bank_name: '', received_at: '', send_to_xero: false, request_uuid: props.requestUuid });
const money = (value: string): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(Number(value));
const date = (value: string | null): string => value ? new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short', timeZone: page.props.locale.timezone }).format(new Date(value)) : '—';
const submit = (event: SubmitEvent): void => {
    if (!props.action) return;
    form.send_to_xero = (event.submitter as HTMLButtonElement | null)?.value === 'xero';
    form.post(props.action, { preserveScroll: true, onSuccess: () => { form.reset('amount', 'note'); form.request_uuid = props.requestUuid; } });
};
</script>

<template>
    <section class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="font-bold text-slate-900">Deposit receipts</h2><span class="text-sm font-semibold">{{ deposits.total }} receipts · {{ money(total) }}</span></div>
        <p class="mt-1 text-sm text-slate-500">{{ forSale ? 'Deposits received for this booking or sale.' : 'Deposits recorded for this contact.' }} <template v-if="page.props.xero_connected"> Each receipt can be sent to Xero separately.</template> Receipts do not change the issued invoice totals.</p>
        <form v-if="action" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
            <div><label for="deposit-received-at" class="h2o-label">Date received (blank = now)</label><input id="deposit-received-at" v-model="form.received_at" type="datetime-local" class="h2o-field mt-1 w-full"></div>
            <div><label for="deposit-amount" class="h2o-label">Amount received</label><input id="deposit-amount" v-model="form.amount" type="number" min="0.01" max="99999999.99" step="0.01" required class="h2o-field mt-1 w-full"></div>
            <div><label for="deposit-note" class="h2o-label">Note</label><input id="deposit-note" v-model="form.note" maxlength="50" class="h2o-field mt-1 w-full"></div>
            <div><label for="deposit-code" class="h2o-label">Accounts receivable code</label><input id="deposit-code" v-model="form.cost_code" maxlength="50" required class="h2o-field mt-1 w-full"></div>
            <div><label for="deposit-bank-code" class="h2o-label">Bank account code</label><input id="deposit-bank-code" v-model="form.bank_code" maxlength="50" class="h2o-field mt-1 w-full"></div>
            <div><label for="deposit-bank-name" class="h2o-label">Bank account name</label><input id="deposit-bank-name" v-model="form.bank_name" maxlength="255" class="h2o-field mt-1 w-full"></div>
            <div class="flex flex-wrap items-end gap-2"><button type="submit" class="h2o-button-primary" :disabled="form.processing">{{ form.processing ? 'Recording...' : 'Record deposit received' }}</button><button v-if="page.props.xero_connected && page.props.auth.can.manage_integrations" type="submit" class="h2o-button-secondary" :disabled="form.processing" value="xero">Record and send to Xero</button></div>
            <p v-for="(error, key) in form.errors" :key="key" class="h2o-error sm:col-span-2 lg:col-span-3" role="alert">{{ error }}</p>
        </form>
        <div class="mt-5 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase text-slate-500"><tr><th class="p-2">Date / recorded by</th><th class="p-2">Amount</th><th class="p-2">Note / account</th><th class="p-2">Bank</th><th class="p-2">Xero</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="deposit in deposits.data" :key="deposit.id"><td class="p-2">{{ date(deposit.created) }}<div class="text-xs text-slate-500">{{ deposit.user_name }}</div></td><td class="p-2 font-semibold">{{ money(deposit.amount) }}</td><td class="p-2">{{ deposit.note || '—' }}<div class="text-xs text-slate-500">{{ deposit.cost_code }}</div></td><td class="p-2">{{ deposit.bank_name || '—' }}<div class="text-xs text-slate-500">{{ deposit.bank_code }}</div></td><td class="p-2">{{ deposit.xero_status === 'sent' ? 'Sent' : deposit.xero_status === 'not_sent' ? 'Not sent' : deposit.xero_status }}<div class="text-xs text-slate-500">{{ deposit.xero_reference }}<template v-if="deposit.sent"> · {{ date(deposit.sent) }}</template></div></td></tr><tr v-if="!deposits.data.length"><td colspan="5" class="p-4 text-center text-slate-500">No deposits recorded.</td></tr></tbody></table></div>
        <div v-if="deposits.prev_page_url || deposits.next_page_url" class="mt-3 flex justify-between"><Link v-if="deposits.prev_page_url" :href="deposits.prev_page_url" preserve-scroll class="h2o-button-secondary">Previous</Link><Link v-if="deposits.next_page_url" :href="deposits.next_page_url" preserve-scroll class="h2o-button-secondary">Next</Link></div>
        <div v-if="page.props.xero_connected && page.props.auth.can.manage_integrations" class="mt-4 space-y-2"><details v-for="deposit in deposits.data" :key="deposit.id"><summary class="cursor-pointer text-sm font-semibold text-h2o-800">Xero for receipt #{{ deposit.id }} · {{ money(deposit.amount) }}</summary><XeroSyncPanel class="mt-2" type="deposit" :entity-id="deposit.id" :status="deposit.xero_status" :initial="deposit.xero_sync" reload /></details></div>
    </section>
</template>
