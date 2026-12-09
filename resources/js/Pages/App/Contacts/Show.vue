<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, ArrowLeft, BriefcaseBusiness, CalendarDays, Check, Mail, MapPin, Pencil, Phone, Plus, TriangleAlert, UserRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import CustomFieldsDisplay from '../../../Components/CustomFieldsDisplay.vue';
import ContactDeposits from '../../../Components/ContactDeposits.vue';
import ContactWorkspace, { type ContactWorkspaceData } from '../../../Components/ContactWorkspace.vue';
import XeroSyncPanel, { type XeroRecord } from '../../../Components/XeroSyncPanel.vue';
import XeroContactLink from '../../../Components/XeroContactLink.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface ContactDetails {
    id: number;
    display_name: string;
    kind: string;
    type: string;
    status: string;
    email: string;
    alt_email: string | null;
    phone: string | null;
    first_name: string;
    last_name: string;
    company_name: string | null;
    phone_number: string;
    mobile: string | null;
    created_at: string | null;
    xero_id: string | null;
    address: Record<'line_1' | 'line_2' | 'town' | 'county' | 'postcode' | 'country', string>;
    gdpr: Record<string, string>;
    comms: Record<string, string>;
    counts: Record<'leads' | 'sales' | 'job_cards' | 'part_purchases' | 'part_sales', number>;
    custom_fields: Record<string, unknown>;
}

interface ContactActions {
    deposit_url: string | null;
    edit_url: string | null;
    archive_url: string | null;
    restore_url: string | null;
}

const props = defineProps<{
    contact: ContactDetails;
    contact_review_required: boolean;
    last_mailshot_on: string | null;
    mailshot_url: string | null;
    workspace: ContactWorkspaceData;
    contact_xero_sync: XeroRecord | null;
    actions: ContactActions;
    deposits: InstanceType<typeof ContactDeposits>['$props']['deposits'];
    deposit_total: string;
    deposit_defaults: { cost_code: string; request_uuid: string };
}>();
const page = usePage<AppPageProps>();
const statusForm = useForm({});
const mailshot = useForm({ sent_on: '' });
const statusAction = ref<'archive' | 'restore' | null>(null);

const statusError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.email ?? errors?.alt_email ?? null;
});

const dialogTitle = computed(() => statusAction.value === 'archive'
    ? 'Archive this contact?'
    : 'Restore this contact?');

const dialogDescription = computed(() => statusAction.value === 'archive'
    ? 'The contact will become read-only and remain available in historical records.'
    : 'The contact will become active again. Its email addresses must not belong to another active contact in this dealer.');

const confirmStatusAction = (): void => {
    const url = statusAction.value === 'archive'
        ? props.actions.archive_url
        : props.actions.restore_url;

    if (!url) {
        return;
    }

    statusForm.patch(url, {
        preserveScroll: true,
        onSuccess: () => {
            statusAction.value = null;
        },
    });
};

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const address = computed(() => Object.values(props.contact.address).filter(Boolean).join(', '));
const initials = computed(() => props.contact.display_name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || 'C');

const roleLabel = computed(() => ({
    customer: 'Customer',
    supplier: 'Supplier',
    both: 'Customer & supplier',
} as Record<string, string>)[props.contact.type] ?? props.contact.type);

const activityLabels: Record<keyof ContactDetails['counts'], string> = {
    leads: 'Leads',
    sales: 'Sales',
    job_cards: 'Job cards',
    part_purchases: 'Part purchases',
    part_sales: 'Part sales',
};

const communicationChannels = ['post', 'sms', 'email', 'phone'];
const consentGranted = (channel: string): boolean => ['yes', '1', 'true', 'on'].includes(
    String(props.contact.gdpr[channel] ?? '').toLowerCase(),
);
</script>

<template>
    <Head :title="contact.display_name" />

    <DealerLayout>
        <Link href="/app/contacts" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to contacts
        </Link>

        <div class="mt-5 flex flex-wrap items-start justify-between gap-5 border-b border-slate-200 pb-6">
            <div class="flex min-w-0 items-center gap-4">
                <div class="grid size-14 shrink-0 place-items-center rounded-lg bg-h2o-100 text-lg font-bold text-h2o-900">
                    {{ initials }}
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-2xl font-bold text-slate-950">{{ contact.display_name }}</h1>
                        <span class="rounded-full border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-semibold text-h2o-800">
                            {{ roleLabel }}
                        </span>
                        <span v-if="contact.status === 'archived'" class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            Archived
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">Contact #{{ contact.id }} &middot; Created {{ formatDate(contact.created_at) }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    v-if="contact.status === 'active' && page.props.auth.can.create_leads"
                    :href="`/app/leads/create?contact=${contact.id}`"
                    class="h2o-button-secondary"
                >
                    <Plus :size="17" />
                    New lead
                </Link>
                <Link v-if="page.props.auth.can.create_quotes && ['customer', 'both'].includes(contact.type) && ['active', 'contact'].includes(contact.status)" :href="`/app/quotes/create?contact_id=${contact.id}`" class="h2o-button-secondary">Build quote</Link>
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-secondary">
                    <Pencil :size="17" />
                    Edit
                </Link>
                <Link :href="`/app/correspondence/contact/${contact.id}`" class="h2o-button-secondary">Email / history</Link>
                <button
                    v-if="actions.archive_url"
                    type="button"
                    class="inline-flex h-10 items-center justify-center gap-2 rounded-md border border-red-200 bg-white px-4 text-sm font-semibold text-red-700 shadow-sm hover:bg-red-50"
                    @click="statusAction = 'archive'"
                >
                    <Archive :size="17" />
                    Archive
                </button>
                <button v-if="actions.restore_url" type="button" class="h2o-button-primary" @click="statusAction = 'restore'">
                    <ArchiveRestore :size="17" />
                    Restore
                </button>
            </div>
        </div>

        <div v-if="contact_review_required" class="mt-5 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <TriangleAlert :size="19" class="mt-0.5 shrink-0" />
            <div>
                <div class="font-bold">Contact review required</div>
                <p class="mt-1">No activity has been recorded in the past three months. Review this customer's details and permissions before contacting them.</p>
            </div>
        </div>

        <div v-if="statusError" class="mt-5 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <TriangleAlert :size="19" class="mt-0.5 shrink-0" />
            <div>
                <div class="font-bold">This contact could not be restored.</div>
                <div class="mt-1">{{ statusError }}</div>
            </div>
        </div>

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-6">
                <details v-if="mailshot_url" class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                    <summary class="cursor-pointer font-semibold text-slate-900">Record a mailshot already sent</summary>
                    <p v-if="last_mailshot_on" class="mt-2 text-sm text-slate-600">Last recorded mailshot {{ last_mailshot_on }}</p>
                    <form class="mt-3 flex flex-wrap items-end gap-3" @submit.prevent="mailshot.post(mailshot_url, { preserveScroll: true, onSuccess: () => mailshot.reset() })">
                        <label class="text-sm font-semibold">
                            Date sent
                            <input v-model="mailshot.sent_on" type="date" required class="h2o-field mt-1 block">
                        </label>
                        <button class="h2o-button-secondary" :disabled="mailshot.processing">Record mailshot</button>
                        <p v-if="mailshot.errors.sent_on" role="alert" class="h2o-error w-full">{{ mailshot.errors.sent_on }}</p>
                    </form>
                </details>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                            <UserRound :size="19" />
                        </div>
                        <h2 class="font-bold text-slate-900">Contact details</h2>
                    </div>

                    <dl class="grid gap-x-8 gap-y-5 p-5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">First name</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ contact.first_name || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Last name</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ contact.last_name || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Company</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <BriefcaseBusiness :size="16" class="text-slate-400" />
                                {{ contact.company_name || '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Email</dt>
                            <dd class="mt-1.5 flex min-w-0 items-center gap-2 font-semibold text-slate-900">
                                <Mail :size="16" class="shrink-0 text-slate-400" />
                                <span class="truncate">{{ contact.email || '-' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Alternate email</dt>
                            <dd class="mt-1.5 flex min-w-0 items-center gap-2 font-semibold text-slate-900">
                                <Mail :size="16" class="shrink-0 text-slate-400" />
                                <span class="truncate">{{ contact.alt_email || '-' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Mobile</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <Phone :size="16" class="text-slate-400" />
                                {{ contact.mobile || '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Phone</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <Phone :size="16" class="text-slate-400" />
                                {{ contact.phone_number || '-' }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Address</dt>
                            <dd class="mt-1.5 flex items-start gap-2 font-semibold text-slate-900">
                                <MapPin :size="16" class="mt-0.5 shrink-0 text-slate-400" />
                                {{ address || '-' }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Communication consent</h2>
                        <p class="mt-1 text-sm text-slate-500">Recorded GDPR communication preferences.</p>
                    </div>
                    <div class="grid divide-y divide-slate-100 sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
                        <div v-for="channel in communicationChannels" :key="channel" class="flex items-center justify-between gap-3 px-5 py-4 sm:block">
                            <div class="text-xs font-semibold uppercase text-slate-500">{{ channel }}</div>
                            <div
                                class="mt-0 flex items-center gap-2 text-sm font-semibold sm:mt-3"
                                :class="consentGranted(channel) ? 'text-emerald-700' : 'text-slate-500'"
                            >
                                <span
                                    class="grid size-6 place-items-center rounded-full"
                                    :class="consentGranted(channel) ? 'bg-emerald-50' : 'bg-slate-100'"
                                >
                                    <Check v-if="consentGranted(channel)" :size="14" />
                                    <X v-else :size="14" />
                                </span>
                                {{ consentGranted(channel) ? 'Allowed' : 'Not allowed' }}
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                            <CalendarDays :size="19" />
                        </div>
                        <h2 class="font-bold text-slate-900">Activity</h2>
                    </div>
                    <dl class="divide-y divide-slate-100 px-5 text-sm">
                        <div v-for="(value, key) in contact.counts" :key="key" class="flex items-center justify-between py-3.5">
                            <dt class="text-slate-600">
                                <Link
                                    v-if="key === 'leads' && page.props.auth.can.view_leads"
                                    :href="`/app/leads?status=all&contact_id=${contact.id}`"
                                    class="font-semibold text-h2o-800 hover:underline"
                                >
                                    {{ activityLabels[key] }}
                                </Link>
                                <template v-else>{{ activityLabels[key] }}</template>
                            </dt>
                            <dd class="grid min-w-8 place-items-center rounded-md bg-slate-100 px-2 py-1 text-xs font-bold text-slate-800">
                                {{ value }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section v-if="contact.xero_id" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase text-slate-500">Xero contact ID</div>
                    <p class="mt-2 break-all text-sm font-semibold text-slate-800">{{ contact.xero_id }}</p>
                </section>
            </aside>
        </div>

        <CustomFieldsDisplay :values="contact.custom_fields" />
        <ContactWorkspace :key="contact.id" :contact-id="contact.id" :contact-name="contact.display_name" :xero-id="contact.xero_id" :workspace="workspace" />
        <XeroSyncPanel v-if="page.props.xero_connected && page.props.auth.can.manage_integrations && contact.status === 'active'" :key="`xero-contact-${contact.id}`" type="contact" :entity-id="contact.id" :initial="contact_xero_sync" :status="contact_xero_sync?.status ?? 'not_synced'" reload />
        <XeroContactLink v-if="page.props.xero_connected && page.props.auth.can.manage_integrations" :contact-id="contact.id" :current-id="contact.xero_id" />
        <ContactDeposits :deposits="deposits" :total="deposit_total" :action="actions.deposit_url" :default-code="deposit_defaults.cost_code" :request-uuid="deposit_defaults.request_uuid" />

        <ConfirmDialog
            :open="statusAction !== null"
            :title="dialogTitle"
            :description="dialogDescription"
            :confirm-label="statusAction === 'archive' ? 'Archive contact' : 'Restore contact'"
            :processing="statusForm.processing"
            :danger="statusAction === 'archive'"
            @close="statusAction = null"
            @confirm="confirmStatusAction"
        />
    </DealerLayout>
</template>
