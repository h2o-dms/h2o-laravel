<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Building2, FileText, Image, Plus, Save, Trash2, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import IconUploadCard from '../../../Components/IconUploadCard.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import WorkshopDetails from './Partials/WorkshopDetails.vue';

interface Address {
    line_1: string;
    line_2: string;
    town: string;
    county: string;
    postcode: string;
    country: string;
}

interface AdditionalAddress extends Address {
    location: string;
    footer: string;
    quote_footer: string;
}

interface DepreciationPeriod {
    days: number | null;
    percentage: number | null;
}

interface AssetInfo {
    name: string;
    url: string;
}

interface DealerInfo {
    icon_url: string | null;
    name: string;
    email: string;
    email_sender_mode: 'dealer' | 'user' | 'user_dealer';
    contact_number: string;
    address: Address;
    multi_address: AdditionalAddress[];
    invoice_footer: string;
    quote_footer: string;
    logo: AssetInfo | null;
    invoice_details: AssetInfo | null;
    price_check: number;
    ready_for_sale: boolean;
    stock_balance: boolean;
    currency: string;
    parts_depreciation: DepreciationPeriod[];
    tan: string | null;
    active_period_start: string | null;
    active_period_end: string | null;
    part_sale_tolerance: number;
    tech_profile_data: boolean;
    subscription: { status: string; plan: string | null; period_end: string | null } | null;
}

interface AssetActions {
    icon_store_url: string;
    icon_delete_url: string;
    logo_store_url: string;
    logo_delete_url: string;
    invoice_details_store_url: string;
    invoice_details_delete_url: string;
}

interface DayHours {
    open: number;
    closed: number;
}

interface LiftChange {
    effective_from: string;
    lift_count: number;
    recorded_by: string | null;
}

type WorkshopDay = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';

interface WorkshopData {
    opening_weeks: Record<string, Record<WorkshopDay, DayHours>>;
    breaks: { id: number; day: number; start_time: string; end_time: string }[];
    lifts: { today: string; initial_count: number; current_count: number; changes: LiftChange[] };
}

const props = defineProps<{
    dealer_info: DealerInfo;
    email_sender: { address: string; user_name: string };
    action: string;
    asset_actions: AssetActions;
    workshop: WorkshopData;
    workshop_actions: { hours_update_url: string; breaks_update_url: string; lifts_update_url: string };
    can_manage_system_fields: boolean;
}>();

const emptyAddress = (): AdditionalAddress => ({
    line_1: '', line_2: '', town: '', county: '', postcode: '', country: 'Ireland',
    location: '', footer: '', quote_footer: '',
});

const form = useForm({
    name: props.dealer_info.name,
    email: props.dealer_info.email,
    email_sender_mode: props.dealer_info.email_sender_mode,
    contact_number: props.dealer_info.contact_number,
    address: { ...props.dealer_info.address },
    multi_address: props.dealer_info.multi_address.map((address) => ({ ...address })),
    invoice_footer: props.dealer_info.invoice_footer,
    quote_footer: props.dealer_info.quote_footer,
    price_check: props.dealer_info.price_check,
    ready_for_sale: props.dealer_info.ready_for_sale,
    stock_balance: props.dealer_info.stock_balance,
    currency: props.dealer_info.currency,
    parts_depreciation: props.dealer_info.parts_depreciation.map((period) => ({ ...period })),
    tan: props.dealer_info.tan,
    active_period_start: props.dealer_info.active_period_start,
    active_period_end: props.dealer_info.active_period_end,
    part_sale_tolerance: props.dealer_info.part_sale_tolerance,
    tech_profile_data: props.dealer_info.tech_profile_data,
});
const editingLifts = ref(false);
const liftForm = useForm({
    effective_from: props.workshop.lifts.today,
    lift_count: props.workshop.lifts.current_count,
    correct: false,
});

const editLifts = (change?: LiftChange): void => {
    liftForm.clearErrors();
    liftForm.effective_from = change?.effective_from ?? props.workshop.lifts.today;
    liftForm.lift_count = change?.lift_count ?? props.workshop.lifts.current_count;
    liftForm.correct = change !== undefined;
    editingLifts.value = true;
};

const saveLifts = (): void => liftForm.put(props.workshop_actions.lifts_update_url, {
    preserveScroll: true,
    onSuccess: () => { editingLifts.value = false; },
});
const logoForm = useForm<{ file: File | null }>({ file: null });
const senderPreview = computed(() => {
    const dealerName = form.name.trim() || 'Dealer name';
    const userName = props.email_sender.user_name.trim();
    if (!userName) return dealerName;
    if (form.email_sender_mode === 'user') return userName;
    if (form.email_sender_mode === 'user_dealer') return `${userName} — ${dealerName}`;
    return dealerName;
});
const invoiceDetailsForm = useForm<{ file: File | null }>({ file: null });
const logoInput = ref<HTMLInputElement | null>(null);
const invoiceDetailsInput = ref<HTMLInputElement | null>(null);
const deleteTarget = ref<'logo' | 'invoice_details' | null>(null);
const deletingAsset = ref(false);

const addAddress = (): void => { form.multi_address.push(emptyAddress()); };
const removeAddress = (index: number): void => { form.multi_address.splice(index, 1); };
const submit = (): void => form.put(props.action, { preserveScroll: true });

const uploadLogo = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    logoForm.file = input.files?.[0] ?? null;
    if (!logoForm.file) return;

    logoForm.post(props.asset_actions.logo_store_url, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => { logoForm.file = null; input.value = ''; },
    });
};

const uploadInvoiceDetails = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    invoiceDetailsForm.file = input.files?.[0] ?? null;
    if (!invoiceDetailsForm.file) return;

    invoiceDetailsForm.post(props.asset_actions.invoice_details_store_url, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => { invoiceDetailsForm.file = null; input.value = ''; },
    });
};

const deleteAsset = (): void => {
    if (!deleteTarget.value) return;

    const url = deleteTarget.value === 'logo'
        ? props.asset_actions.logo_delete_url
        : props.asset_actions.invoice_details_delete_url;

    router.delete(url, {
        preserveScroll: true,
        onStart: () => { deletingAsset.value = true; },
        onFinish: () => { deletingAsset.value = false; deleteTarget.value = null; },
    });
};
</script>

<template>
    <Head title="Dealer Info" />
    <DealerLayout>
        <div>
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
            <h1 class="text-2xl font-bold text-slate-950">Dealer Info</h1>
        </div>

        <IconUploadCard class="mt-6" title="Dealer icon" description="" :icon-url="dealer_info.icon_url" :store-url="asset_actions.icon_store_url" :delete-url="asset_actions.icon_delete_url" :display-size="36" />

        <form class="mt-6 space-y-5" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <Building2 :size="19" class="text-h2o-800" />
                    <h2 class="font-bold text-slate-900">Company details</h2>
                </div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div><label class="h2o-label">Dealer name *</label><input v-model="form.name" class="h2o-field mt-1 w-full"><span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span></div>
                    <div><label class="h2o-label">Email *</label><input v-model="form.email" type="email" class="h2o-field mt-1 w-full"><span v-if="form.errors.email" class="h2o-error">{{ form.errors.email }}</span></div>
                    <div><label class="h2o-label">Contact number *</label><input v-model="form.contact_number" class="h2o-field mt-1 w-full"><span v-if="form.errors.contact_number" class="h2o-error">{{ form.errors.contact_number }}</span></div>
                    <div>
                        <label class="h2o-label">Trader Account Number (TAN)</label>
                        <input v-model="form.tan" maxlength="15" class="h2o-field mt-1 w-full" :readonly="!can_manage_system_fields">
                        <span v-if="!can_manage_system_fields" class="mt-1 block text-xs text-slate-500">Managed by a Super Administrator.</span>
                    </div>
                    <div class="sm:col-span-2"><label class="h2o-label">Address line 1</label><input v-model="form.address.line_1" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Address line 2</label><input v-model="form.address.line_2" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Town</label><input v-model="form.address.town" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">County</label><input v-model="form.address.county" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Postcode</label><input v-model="form.address.postcode" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Country</label><input v-model="form.address.country" class="h2o-field mt-1 w-full"></div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm" aria-labelledby="email-sender-heading">
                <div class="border-b border-slate-200 px-5 py-4"><h2 id="email-sender-heading" class="font-bold text-slate-900">Email sender</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2">
                    <div>
                        <label for="email-sender-mode" class="h2o-label">Name shown to recipients</label>
                        <select id="email-sender-mode" v-model="form.email_sender_mode" class="h2o-field mt-1 w-full" aria-describedby="email-sender-help email-sender-error">
                            <option value="dealer">Dealer name</option>
                            <option value="user">Sending user's name</option>
                            <option value="user_dealer">Sending user's name + dealer name</option>
                        </select>
                        <p id="email-sender-help" class="mt-2 text-sm text-slate-500">Applies to emails sent manually by your team, including invoices, estimates and SIMI forms. Automatic emails use the dealer name.</p>
                        <p v-if="form.errors.email_sender_mode" id="email-sender-error" class="h2o-error mt-2" role="alert">{{ form.errors.email_sender_mode }}</p>
                    </div>
                    <div class="min-w-0 rounded-lg bg-slate-50 p-4">
                        <h3 class="text-sm font-semibold text-slate-800">Preview using your name</h3>
                        <p class="mt-2 break-words text-sm text-slate-700" aria-live="polite">From: {{ senderPreview }} &lt;{{ email_sender.address }}&gt;</p>
                        <p class="mt-2 text-xs text-slate-500">The email address is configured in Back office → Email.</p>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <h2 class="font-bold text-slate-900">Additional locations</h2>
                    <button type="button" class="h2o-button-secondary" @click="addAddress"><Plus :size="17" /> Add location</button>
                </div>
                <div v-if="form.multi_address.length" class="divide-y divide-slate-200">
                    <div v-for="(address, index) in form.multi_address" :key="index" class="p-5">
                        <div class="mb-4 flex items-center justify-between"><h3 class="font-bold text-slate-800">Location {{ index + 1 }}</h3><button type="button" class="grid size-9 place-items-center rounded-md text-red-600 hover:bg-red-50" aria-label="Remove location" @click="removeAddress(index)"><Trash2 :size="17" /></button></div>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div><label class="h2o-label">Company location *</label><input v-model="address.location" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Address line 1</label><input v-model="address.line_1" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Address line 2</label><input v-model="address.line_2" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Town</label><input v-model="address.town" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">County</label><input v-model="address.county" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Postcode</label><input v-model="address.postcode" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Country</label><input v-model="address.country" class="h2o-field mt-1 w-full"></div>
                            <div class="sm:col-span-2"><label class="h2o-label">Invoice footer</label><input v-model="address.footer" class="h2o-field mt-1 w-full"></div>
                            <div class="sm:col-span-2"><label class="h2o-label">Quote footer</label><input v-model="address.quote_footer" class="h2o-field mt-1 w-full"></div>
                        </div>
                    </div>
                </div>
                <div v-else class="px-5 py-8 text-center text-sm text-slate-500">No additional locations.</div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Document settings</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2">
                    <div><label class="h2o-label">Invoice footer text</label><textarea v-model="form.invoice_footer" rows="4" class="h2o-field mt-1 w-full" /></div>
                    <div><label class="h2o-label">Quote footer text</label><textarea v-model="form.quote_footer" rows="4" class="h2o-field mt-1 w-full" /></div>

                    <div class="rounded-lg border border-slate-200 p-4">
                        <div class="flex items-start gap-4">
                            <div class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-500">
                                <img v-if="dealer_info.logo" :src="dealer_info.logo.url" alt="Dealer invoice logo" class="size-full object-contain">
                                <Image v-else :size="22" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900">Dealer logo</div>
                                <div class="mt-1 truncate text-sm text-slate-500">{{ dealer_info.logo?.name || 'No logo uploaded' }}</div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" class="h2o-button-secondary" :disabled="logoForm.processing" @click="logoInput?.click()"><Upload :size="16" /> {{ dealer_info.logo ? 'Replace logo' : 'Upload logo' }}</button>
                                    <button v-if="dealer_info.logo" type="button" class="h2o-button-secondary border-red-200 text-red-700" @click="deleteTarget = 'logo'"><Trash2 :size="16" /> Remove</button>
                                </div>
                                <input ref="logoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="uploadLogo">
                                <span v-if="logoForm.errors.file" class="h2o-error mt-2 block">{{ logoForm.errors.file }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg border border-slate-200 p-4">
                        <div class="flex items-start gap-4">
                            <div class="grid size-12 shrink-0 place-items-center rounded-md bg-slate-100 text-slate-500"><FileText :size="22" /></div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900">Invoice details PDF</div>
                                <a v-if="dealer_info.invoice_details" :href="dealer_info.invoice_details.url" class="mt-1 block truncate text-sm font-semibold text-h2o-800 hover:underline">{{ dealer_info.invoice_details.name }}</a>
                                <div v-else class="mt-1 text-sm text-slate-500">No PDF uploaded</div>
                                <p class="mt-2 text-xs leading-5 text-slate-500">Appended to the end of vehicle invoices, including emailed invoices.</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" class="h2o-button-secondary" :disabled="invoiceDetailsForm.processing" @click="invoiceDetailsInput?.click()"><Upload :size="16" /> {{ dealer_info.invoice_details ? 'Replace PDF' : 'Upload PDF' }}</button>
                                    <button v-if="dealer_info.invoice_details" type="button" class="h2o-button-secondary border-red-200 text-red-700" @click="deleteTarget = 'invoice_details'"><Trash2 :size="16" /> Remove</button>
                                </div>
                                <input ref="invoiceDetailsInput" type="file" accept="application/pdf" class="hidden" @change="uploadInvoiceDetails">
                                <span v-if="invoiceDetailsForm.errors.file" class="h2o-error mt-2 block">{{ invoiceDetailsForm.errors.file }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">System settings</h2></div>
                <div class="p-5">
                    <h3 class="text-sm font-bold uppercase text-slate-500">Operational settings</h3>
                    <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div><label class="h2o-label">Price check interval (days)</label><input v-model.number="form.price_check" type="number" min="0" class="h2o-field mt-1 w-full"></div>
                        <div><label class="h2o-label">Currency</label><select v-model="form.currency" class="h2o-field mt-1 w-full"><option value="EUR">EUR</option><option value="GBP">GBP</option><option value="USD">USD</option></select></div>
                        <label class="flex items-center gap-3 pt-6"><input v-model="form.ready_for_sale" type="checkbox" class="rounded border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-700">Ready for sale checks</span></label>
                        <label class="flex items-center gap-3"><input v-model="form.stock_balance" type="checkbox" class="rounded border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-700">Track stocking balance</span></label>
                    </div>

                    <section class="mt-6 border-t border-slate-200 pt-5" aria-labelledby="workshop-lifts-heading">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h3 id="workshop-lifts-heading" class="font-bold text-slate-900">Workshop lifts</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ workshop.lifts.current_count }} lifts currently available</p>
                            </div>
                            <button type="button" class="h2o-button-secondary" :disabled="liftForm.processing" @click="editLifts()"><Plus :size="16" /> Add lift change</button>
                        </div>
                        <div v-if="editingLifts" class="mt-4 flex flex-wrap items-start gap-4">
                            <div>
                                <label for="lift-effective-from" class="h2o-label">Effective from</label>
                                <input id="lift-effective-from" v-model="liftForm.effective_from" form="workshop-lifts-form" type="date" required :readonly="liftForm.correct" class="h2o-field mt-1 block">
                                <p v-if="liftForm.errors.effective_from" class="h2o-error mt-1" role="alert">{{ liftForm.errors.effective_from }}</p>
                            </div>
                            <div>
                                <label for="lift-count" class="h2o-label">Total lifts available</label>
                                <input id="lift-count" v-model.number="liftForm.lift_count" form="workshop-lifts-form" type="number" min="0" max="1000" required class="h2o-field mt-1 block w-32">
                                <p v-if="liftForm.errors.lift_count" class="h2o-error mt-1" role="alert">{{ liftForm.errors.lift_count }}</p>
                            </div>
                            <div class="flex gap-2 pt-6">
                                <button form="workshop-lifts-form" type="submit" class="h2o-button-primary" :disabled="liftForm.processing">{{ liftForm.processing ? 'Saving...' : 'Save lift change' }}</button>
                                <button type="button" class="h2o-button-secondary" :disabled="liftForm.processing" @click="editingLifts = false">Cancel</button>
                            </div>
                        </div>
                        <div v-if="workshop.lifts.changes.length" class="mt-4 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-slate-200 text-slate-600">
                                    <tr><th scope="col" class="py-2 pr-4">Effective from</th><th scope="col" class="py-2 pr-4">Total lifts</th><th scope="col" class="py-2 pr-4">Recorded by</th><th scope="col" class="py-2"><span class="sr-only">Actions</span></th></tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="change in workshop.lifts.changes" :key="change.effective_from">
                                        <td class="py-2 pr-4">{{ new Date(`${change.effective_from}T00:00:00Z`).toLocaleDateString('en-IE', { timeZone: 'UTC' }) }}</td>
                                        <td class="py-2 pr-4">{{ change.lift_count }}</td>
                                        <td class="py-2 pr-4">{{ change.recorded_by ?? '—' }}</td>
                                        <td class="py-2 text-right"><button type="button" class="h2o-button-secondary" :disabled="liftForm.processing" @click="editLifts(change)">Edit</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-3 text-sm text-slate-600">Initial count before the first dated change: {{ workshop.lifts.initial_count }}</p>
                    </section>

                    <div v-if="can_manage_system_fields" class="mt-6 border-t border-amber-200 pt-5">
                        <h3 class="text-sm font-bold uppercase text-amber-800">Protected system fields</h3>
                        <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            <div><label class="h2o-label">Active period start</label><input v-model="form.active_period_start" type="date" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Active period end</label><input v-model="form.active_period_end" type="date" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">Part sale tolerance</label><input v-model.number="form.part_sale_tolerance" type="number" min="0" class="h2o-field mt-1 w-full"></div>
                            <label class="flex items-center gap-3 pt-6"><input v-model="form.tech_profile_data" type="checkbox" class="rounded border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-700">Technician profile data</span></label>
                        </div>
                    </div>
                </div>
            </section>

            <WorkshopDetails :workshop="workshop" :actions="workshop_actions" />

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Parts depreciation</h2></div>
                <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div v-for="(period, index) in form.parts_depreciation" :key="index">
                        <div class="mb-2 text-sm font-bold text-slate-800">Period {{ index + 1 }}</div>
                        <label class="h2o-label">Days</label><input v-model.number="period.days" type="number" min="0" class="h2o-field mt-1 w-full">
                        <label class="h2o-label mt-3 block">Percentage</label><input v-model.number="period.percentage" type="number" min="0" max="100" step="0.01" class="h2o-field mt-1 w-full" :readonly="index === 0">
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Subscription</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-3">
                    <div><div class="h2o-label">Plan</div><div class="mt-1 font-semibold text-slate-800">{{ dealer_info.subscription?.plan || 'No plan' }}</div></div>
                    <div><div class="h2o-label">Status</div><div class="mt-1 font-semibold capitalize text-slate-800">{{ dealer_info.subscription?.status || 'Not linked' }}</div></div>
                    <div><div class="h2o-label">Period end</div><div class="mt-1 font-semibold text-slate-800">{{ dealer_info.subscription?.period_end ? new Date(dealer_info.subscription.period_end).toLocaleDateString('en-IE') : '-' }}</div></div>
                </div>
            </section>

            <div class="sticky bottom-3 flex justify-end rounded-lg border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
                <button class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : 'Save dealer info' }}</button>
            </div>
        </form>

        <form id="workshop-lifts-form" @submit.prevent="saveLifts"></form>

        <ConfirmDialog
            :open="deleteTarget !== null"
            :title="deleteTarget === 'logo' ? 'Remove dealer logo?' : 'Remove invoice details PDF?'"
            description="The existing file will no longer be used on newly generated invoices."
            confirm-label="Remove file"
            :processing="deletingAsset"
            danger
            @close="deleteTarget = null"
            @confirm="deleteAsset"
        />
    </DealerLayout>
</template>
