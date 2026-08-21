<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Archive, ArrowLeft, BadgePoundSterling, CreditCard, LockKeyhole, RotateCcw, Save, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Address { line_1: string; line_2: string; town: string; county: string; postcode: string; country: string }
interface PaymentPartner {
    id: number;
    name: string;
    email: string | null;
    phone_number: string | null;
    address: Address;
    supports_sales_finance: boolean;
    supports_warranty_claims: boolean;
    xero_contact_id: string | null;
    status: 'active' | 'archived';
    warranty_job_cards: number;
}
interface FormData {
    name: string;
    email: string;
    phone_number: string;
    address: Address;
    supports_sales_finance: boolean;
    supports_warranty_claims: boolean;
    xero_contact_id: string;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    payment_partner: PaymentPartner | null;
    action: string;
    actions: { can_update?: boolean; archive_url?: string | null; restore_url?: string | null };
}>();

const form = useForm<FormData>({
    name: props.payment_partner?.name ?? '',
    email: props.payment_partner?.email ?? '',
    phone_number: props.payment_partner?.phone_number ?? '',
    address: props.payment_partner?.address ?? { line_1: '', line_2: '', town: '', county: '', postcode: '', country: 'Ireland' },
    supports_sales_finance: props.payment_partner?.supports_sales_finance ?? false,
    supports_warranty_claims: props.payment_partner?.supports_warranty_claims ?? false,
    xero_contact_id: props.payment_partner?.xero_contact_id ?? '',
});
const editing = computed(() => props.mode === 'edit');
const canUpdate = computed(() => !editing.value || Boolean(props.actions.can_update));
const title = computed(() => editing.value ? props.payment_partner?.name ?? 'Payment partner' : 'New payment partner');
const fieldError = (path: string): string | undefined => (form.errors as Record<string, string>)[path];

const submit = (): void => {
    if (!canUpdate.value) return;
    if (editing.value) form.put(props.action);
    else form.post(props.action);
};
const archivePartner = (): void => {
    if (props.actions.archive_url && window.confirm('Archive this payment partner? Historical sales and job cards will keep their references.')) {
        router.patch(props.actions.archive_url);
    }
};
const restorePartner = (): void => {
    if (props.actions.restore_url) router.patch(props.actions.restore_url);
};
</script>

<template>
    <Head :title="title" />
    <DealerLayout>
        <Link href="/app/manage/payment-partners" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to payment partners</Link>
        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / Payment Partners</div><h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1><p class="mt-1 text-sm text-slate-500">One partner may be a standard payment method, a finance company, a warranty provider, or both.</p></div>
            <span v-if="payment_partner" class="rounded-full border px-3 py-1.5 text-xs font-bold uppercase" :class="payment_partner.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ payment_partner.status }}</span>
        </div>

        <div v-if="editing" class="mt-5 flex max-w-5xl items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><LockKeyhole :size="19" class="mt-0.5 shrink-0" /><div><strong>Partner details are locked.</strong> To preserve issued documents, only the finance and warranty capabilities and Xero contact can be changed. Archive this record and create a replacement for other corrections.</div></div>

        <form class="mt-6 max-w-5xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><CreditCard :size="19" /></div><div><h2 class="font-bold text-slate-900">Partner details</h2><p class="text-xs text-slate-500">Identity and invoicing contact snapshot.</p></div></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div class="sm:col-span-2"><label for="partner-name" class="h2o-label">Name</label><input id="partner-name" v-model="form.name" type="text" maxlength="255" required :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"><span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span></div>
                    <div><label for="partner-email" class="h2o-label">Email</label><input id="partner-email" v-model="form.email" type="email" maxlength="100" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"><span v-if="form.errors.email" class="h2o-error">{{ form.errors.email }}</span></div>
                    <div><label for="partner-phone" class="h2o-label">Phone number</label><input id="partner-phone" v-model="form.phone_number" type="text" maxlength="100" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"><span v-if="form.errors.phone_number" class="h2o-error">{{ form.errors.phone_number }}</span></div>
                    <div><label for="partner-address-1" class="h2o-label">Address line 1</label><input id="partner-address-1" v-model="form.address.line_1" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"><span v-if="fieldError('address.line_1')" class="h2o-error">{{ fieldError('address.line_1') }}</span></div>
                    <div><label for="partner-address-2" class="h2o-label">Address line 2</label><input id="partner-address-2" v-model="form.address.line_2" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                    <div><label for="partner-town" class="h2o-label">Town</label><input id="partner-town" v-model="form.address.town" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                    <div><label for="partner-county" class="h2o-label">County</label><input id="partner-county" v-model="form.address.county" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                    <div><label for="partner-postcode" class="h2o-label">Postcode</label><input id="partner-postcode" v-model="form.address.postcode" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                    <div><label for="partner-country" class="h2o-label">Country</label><input id="partner-country" v-model="form.address.country" type="text" :disabled="editing" class="h2o-field mt-1 w-full disabled:bg-slate-100"></div>
                </div>
            </section>

            <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6"><h2 class="font-bold text-slate-900">Operational capabilities</h2><p class="mt-1 text-xs text-slate-500">These switches control where the partner becomes selectable.</p></div>
                <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                    <label class="flex items-start gap-3 rounded-md border border-slate-200 p-4" :class="canUpdate ? 'cursor-pointer has-[:checked]:border-h2o-500 has-[:checked]:bg-h2o-50' : 'opacity-60'"><input v-model="form.supports_sales_finance" type="checkbox" :disabled="!canUpdate" class="mt-1 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500"><BadgePoundSterling :size="20" class="mt-0.5 shrink-0 text-h2o-800" /><span><span class="block text-sm font-bold text-slate-900">Sales finance</span><span class="mt-1 block text-xs leading-5 text-slate-500">Selecting this method on a vehicle sale reveals the finance agreement fields and raises the invoice using this partner's details.</span></span></label>
                    <label class="flex items-start gap-3 rounded-md border border-slate-200 p-4" :class="canUpdate ? 'cursor-pointer has-[:checked]:border-h2o-500 has-[:checked]:bg-h2o-50' : 'opacity-60'"><input v-model="form.supports_warranty_claims" type="checkbox" :disabled="!canUpdate" class="mt-1 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500"><ShieldCheck :size="20" class="mt-0.5 shrink-0 text-h2o-800" /><span><span class="block text-sm font-bold text-slate-900">Warranty claims</span><span class="mt-1 block text-xs leading-5 text-slate-500">Makes this partner available as the invoice recipient for warranty work on job cards.</span></span></label>
                    <div class="sm:col-span-2"><label for="partner-xero" class="h2o-label">Xero contact ID</label><input id="partner-xero" v-model="form.xero_contact_id" type="text" maxlength="255" :disabled="!canUpdate" placeholder="00000000-0000-0000-0000-000000000000" class="h2o-field mt-1 w-full font-mono disabled:bg-slate-100"><p class="mt-1 text-xs text-slate-500">The Xero contact used when H2O raises finance or warranty invoices for this partner.</p><span v-if="form.errors.xero_contact_id" class="h2o-error">{{ form.errors.xero_contact_id }}</span></div>
                </div>
            </section>

            <div v-if="canUpdate" class="mt-5 flex flex-wrap gap-3"><button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : editing ? 'Save capabilities' : 'Create payment partner' }}</button><Link href="/app/manage/payment-partners" class="h2o-button-secondary">Cancel</Link></div>
        </form>

        <section v-if="editing && (actions.archive_url || actions.restore_url)" class="mt-8 max-w-5xl border-t border-slate-300 pt-5"><h2 class="text-sm font-bold uppercase text-slate-500">Administrative actions</h2><div class="mt-3 flex flex-wrap gap-2"><button v-if="actions.archive_url" type="button" class="inline-flex items-center gap-2 rounded-md border border-red-200 bg-white px-4 py-2.5 text-sm font-bold text-red-700 hover:bg-red-50" @click="archivePartner"><Archive :size="17" /> Archive payment partner</button><button v-if="actions.restore_url" type="button" class="h2o-button-primary" @click="restorePartner"><RotateCcw :size="17" /> Restore payment partner</button></div></section>
    </DealerLayout>
</template>
