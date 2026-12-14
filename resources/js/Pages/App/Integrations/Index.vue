<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CarFront, Check, CircleAlert, CircleOff, ExternalLink, Inbox, Landmark, Save, ShieldCheck } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import XeroContactSettings from '../../../Components/XeroContactSettings.vue';
import DocuSignPanel from '../../../Components/DocuSignPanel.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';

type IntegrationKey = 'xero' | 'motorcheck' | 'imap';
type IntegrationState = 'connected' | 'attention' | 'inactive';

interface MotorcheckIntegration {
    state: IntegrationState;
    enabled: boolean;
    username: string;
    has_password: boolean;
    update_url: string;
}

interface ImapIntegration {
    state: IntegrationState;
    enabled: boolean;
    host: string;
    port: number;
    mailbox: string;
    username: string;
    has_password: boolean;
    update_url: string;
    test_url: string;
}

interface XeroAccountCode {
    key: string;
    label: string;
    value: string;
    optional: boolean;
}

interface XeroIntegration {
    state: IntegrationState;
    enabled: boolean;
    connected: boolean;
    tenant_reference: string | null;
    organisation_name: string | null;
    organisations: { id: string; name: string }[];
    select_organisation_url: string;
    connection_error: string | null;
    account_mappings: number;
    account_codes: XeroAccountCode[];
    oauth_configured: boolean;
    callback_url: string;
    connect_url: string;
    disconnect_url: string;
    update_url: string;
}

const props = defineProps<{
    integrations: {
        motorcheck: MotorcheckIntegration;
        imap: ImapIntegration;
        xero: XeroIntegration;
    };
}>();

interface ProviderDefinition {
    key: IntegrationKey;
    name: string;
    category: string;
    description: string;
    icon: Component;
    state: IntegrationState;
}

const providers = computed<ProviderDefinition[]>(() => [
    {
        key: 'xero',
        name: 'Xero',
        category: 'Accounting',
        description: 'Invoices, contacts, credit notes and financial reconciliation.',
        icon: Landmark,
        state: props.integrations.xero.state,
    },
    {
        key: 'imap',
        name: 'Email Leads',
        category: 'Lead inbox',
        description: 'Import leads sent by DoneDeal, Carzone, HappyDealer and other email sources.',
        icon: Inbox,
        state: props.integrations.imap.state,
    },
    {
        key: 'motorcheck',
        name: 'Motorcheck',
        category: 'Vehicle data',
        description: 'Registration lookups and verified vehicle specifications.',
        icon: CarFront,
        state: props.integrations.motorcheck.state,
    },
]);

const selectedProvider = ref<IntegrationKey>('xero');
const disconnectingXero = ref(false);
const disconnectDialogOpen = ref(false);
const xeroOrganisationForm = useForm({ tenant_id: '' });
const imapTesting = ref(false);
const motorcheckForm = useForm({
    status: props.integrations.motorcheck.enabled ? 'active' : 'inactive',
    username: props.integrations.motorcheck.username,
    password: '',
});
const accountChoices = ref<Record<string, { code: string; name: string }[]> | null>(null);
const loadingAccounts = ref(false);
const accountError = ref('');
const xeroForm = useForm<{ tenant: string; account_codes: Record<string, string> }>({
    tenant: '',
    account_codes: Object.fromEntries(
        props.integrations.xero.account_codes.map((accountCode) => [accountCode.key, accountCode.value]),
    ),
});
const imapForm = useForm({
    status: props.integrations.imap.enabled ? 'active' : 'inactive',
    host: props.integrations.imap.host,
    port: props.integrations.imap.port,
    mailbox: props.integrations.imap.mailbox,
    username: props.integrations.imap.username,
    password: '',
});

const statePresentation: Record<IntegrationState, { label: string; classes: string; icon: Component }> = {
    connected: {
        label: 'Connected',
        classes: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        icon: Check,
    },
    attention: {
        label: 'Needs attention',
        classes: 'bg-amber-50 text-amber-800 ring-amber-200',
        icon: CircleAlert,
    },
    inactive: {
        label: 'Inactive',
        classes: 'bg-slate-100 text-slate-600 ring-slate-200',
        icon: CircleOff,
    },
};

const connectedCount = computed(() => providers.value.filter((provider) => provider.state === 'connected').length);
const attentionCount = computed(() => providers.value.filter((provider) => provider.state !== 'connected').length);
const selectedDefinition = computed(() => providers.value.find((provider) => provider.key === selectedProvider.value) ?? providers.value[0]);

const saveMotorcheck = (): void => {
    motorcheckForm.put(props.integrations.motorcheck.update_url, {
        preserveScroll: true,
        onSuccess: () => motorcheckForm.reset('password'),
    });
};

const loadAccounts = async (): Promise<void> => {
    loadingAccounts.value = true;
    accountError.value = '';
    accountChoices.value = null;
    try {
        const response = await http<{ tenant: string; choices: Record<string, { code: string; name: string }[]> }>('/app/manage/integrations/xero/accounts');
        xeroForm.tenant = response.tenant;
        accountChoices.value = response.choices;
    } catch (error) {
        accountError.value = error instanceof Error ? error.message : 'Could not load Xero accounts.';
    } finally {
        loadingAccounts.value = false;
    }
};

const xeroError = computed(() => (xeroForm.errors as Record<string, string>).xero);

const saveXero = (): void => {
    xeroForm.put(props.integrations.xero.update_url, {
        preserveScroll: true,
    });
};

const saveImap = (): void => {
    imapForm.put(props.integrations.imap.update_url, {
        preserveScroll: true,
        onSuccess: () => imapForm.reset('password'),
    });
};

const testImap = (): void => {
    imapTesting.value = true;
    router.post(props.integrations.imap.test_url, {}, {
        preserveScroll: true,
        onFinish: () => {
            imapTesting.value = false;
        },
    });
};

const xeroCodeError = (key: string): string | undefined => {
    return (xeroForm.errors as Record<string, string>)[`account_codes.${key}`];
};

const disconnectXero = (): void => {
    disconnectingXero.value = true;
    router.delete(props.integrations.xero.disconnect_url, {
        preserveScroll: true,
        onSuccess: () => {
            disconnectDialogOpen.value = false;
        },
        onFinish: () => {
            disconnectingXero.value = false;
        },
    });
};
</script>

<template>
    <Head title="Integrations" />

    <DealerLayout>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Integrations</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">Manage the services connected to this dealer.</p>
            </div>
            <div class="inline-flex items-center gap-2 self-start rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800">
                <ShieldCheck :size="18" />
                Secrets are never shown
            </div>
        </div>

        <section class="mt-6 grid overflow-hidden rounded-lg border border-slate-200 bg-white sm:grid-cols-3">
            <div class="border-b border-slate-200 px-5 py-4 sm:border-b-0 sm:border-r">
                <div class="text-xs font-semibold uppercase text-slate-500">Available services</div>
                <div class="mt-1 text-2xl font-bold text-slate-950">{{ providers.length }}</div>
            </div>
            <div class="border-b border-slate-200 px-5 py-4 sm:border-b-0 sm:border-r">
                <div class="text-xs font-semibold uppercase text-slate-500">Connected</div>
                <div class="mt-1 text-2xl font-bold text-emerald-700">{{ connectedCount }}</div>
            </div>
            <div class="px-5 py-4">
                <div class="text-xs font-semibold uppercase text-slate-500">Needs setup</div>
                <div class="mt-1 text-2xl font-bold" :class="attentionCount ? 'text-amber-700' : 'text-slate-950'">{{ attentionCount }}</div>
            </div>
        </section>

        <section class="mt-6 grid gap-3 md:grid-cols-3" aria-label="Available integrations">
            <button
                v-for="provider in providers"
                :key="provider.key"
                type="button"
                class="rounded-lg border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                :class="selectedProvider === provider.key ? 'border-h2o-500 ring-2 ring-h2o-100' : 'border-slate-200'"
                @click="selectedProvider = provider.key"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="grid size-10 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <component :is="provider.icon" :size="20" />
                    </div>
                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-[11px] font-bold ring-1 ring-inset" :class="statePresentation[provider.state].classes">
                        <component :is="statePresentation[provider.state].icon" :size="12" />
                        {{ statePresentation[provider.state].label }}
                    </span>
                </div>
                <div class="mt-4 text-[11px] font-bold uppercase text-h2o-700">{{ provider.category }}</div>
                <h2 class="mt-1 font-bold text-slate-950">{{ provider.name }}</h2>
                <p class="mt-1 text-sm leading-5 text-slate-500">{{ provider.description }}</p>
            </button>
        </section>

        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <header class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <div class="grid size-10 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <component :is="selectedDefinition.icon" :size="20" />
                    </div>
                    <div>
                        <h2 class="font-bold text-slate-950">{{ selectedDefinition.name }}</h2>
                        <div class="text-xs text-slate-500">{{ selectedDefinition.category }}</div>
                    </div>
                </div>
                <span class="inline-flex self-start items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold ring-1 ring-inset" :class="statePresentation[selectedDefinition.state].classes">
                    <component :is="statePresentation[selectedDefinition.state].icon" :size="13" />
                    {{ statePresentation[selectedDefinition.state].label }}
                </span>
            </header>

            <form v-if="selectedProvider === 'motorcheck'" class="p-5 sm:p-6" @submit.prevent="saveMotorcheck">
                <div class="max-w-3xl">
                    <div>
                        <label class="text-sm font-semibold text-slate-800">Status</label>
                        <div class="mt-2 inline-flex rounded-md border border-slate-300 bg-slate-50 p-1">
                            <button
                                v-for="option in [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]"
                                :key="option.value"
                                type="button"
                                class="rounded px-4 py-2 text-sm font-semibold transition"
                                :class="motorcheckForm.status === option.value ? 'bg-white text-h2o-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                @click="motorcheckForm.status = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            Username
                            <input v-model="motorcheckForm.username" class="h2o-field" type="text" autocomplete="off" :disabled="motorcheckForm.status === 'inactive'">
                            <span v-if="motorcheckForm.errors.username" class="text-xs font-normal text-red-700">{{ motorcheckForm.errors.username }}</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            Password
                            <input
                                v-model="motorcheckForm.password"
                                class="h2o-field"
                                type="password"
                                autocomplete="new-password"
                                :disabled="motorcheckForm.status === 'inactive'"
                                :placeholder="integrations.motorcheck.has_password ? 'Leave blank to keep current password' : 'Enter Motorcheck password'"
                            >
                            <span v-if="motorcheckForm.errors.password" class="text-xs font-normal text-red-700">{{ motorcheckForm.errors.password }}</span>
                        </label>
                    </div>

                    <div class="mt-6 flex items-center gap-3 border-t border-slate-200 pt-5">
                        <button type="submit" class="h2o-button-primary" :disabled="motorcheckForm.processing">
                            <Save :size="17" />
                            {{ motorcheckForm.processing ? 'Saving...' : 'Save Motorcheck' }}
                        </button>
                        <span v-if="integrations.motorcheck.has_password" class="text-xs text-slate-500">A password is stored for this dealer.</span>
                    </div>
                </div>
            </form>

            <form v-else-if="selectedProvider === 'imap'" class="p-5 sm:p-6" @submit.prevent="saveImap">
                <div class="max-w-4xl">
                    <div>
                        <label class="text-sm font-semibold text-slate-800">Status</label>
                        <div class="mt-2 inline-flex rounded-md border border-slate-300 bg-slate-50 p-1">
                            <button
                                v-for="option in [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]"
                                :key="option.value"
                                type="button"
                                class="rounded px-4 py-2 text-sm font-semibold transition"
                                :class="imapForm.status === option.value ? 'bg-white text-h2o-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                @click="imapForm.status = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            IMAP host
                            <input v-model="imapForm.host" class="h2o-field" type="text" placeholder="imap.mailbox.org" :disabled="imapForm.status === 'inactive'">
                            <span v-if="imapForm.errors.host" class="text-xs font-normal text-red-700">{{ imapForm.errors.host }}</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            IMAP port
                            <input v-model="imapForm.port" class="h2o-field" type="number" min="1" max="65535" :disabled="imapForm.status === 'inactive'">
                            <span v-if="imapForm.errors.port" class="text-xs font-normal text-red-700">{{ imapForm.errors.port }}</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            Mailbox
                            <input v-model="imapForm.mailbox" class="h2o-field" type="text" placeholder="INBOX" :disabled="imapForm.status === 'inactive'">
                            <span v-if="imapForm.errors.mailbox" class="text-xs font-normal text-red-700">{{ imapForm.errors.mailbox }}</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            Username / email
                            <input v-model="imapForm.username" class="h2o-field" type="text" autocomplete="off" :disabled="imapForm.status === 'inactive'">
                            <span v-if="imapForm.errors.username" class="text-xs font-normal text-red-700">{{ imapForm.errors.username }}</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-semibold text-slate-800 sm:col-span-2">
                            Password
                            <input
                                v-model="imapForm.password"
                                class="h2o-field"
                                type="password"
                                autocomplete="new-password"
                                :disabled="imapForm.status === 'inactive'"
                                :placeholder="integrations.imap.has_password ? 'Leave blank to keep current password' : 'Enter inbox password'"
                            >
                            <span v-if="imapForm.errors.password" class="text-xs font-normal text-red-700">{{ imapForm.errors.password }}</span>
                        </label>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5">
                        <button type="submit" class="h2o-button-primary" :disabled="imapForm.processing">
                            <Save :size="17" />
                            {{ imapForm.processing ? 'Saving...' : 'Save lead inbox' }}
                        </button>
                        <button
                            type="button"
                            class="h2o-button-secondary"
                            :disabled="imapTesting || !integrations.imap.has_password || !integrations.imap.enabled"
                            @click="testImap"
                        >
                            <Inbox :size="17" />
                            {{ imapTesting ? 'Testing...' : 'Test connection' }}
                        </button>
                        <span class="text-xs text-slate-500">SSL with certificate validation is required.</span>
                    </div>
                </div>
            </form>

            <form
                v-else-if="integrations.xero.organisations.length"
                class="space-y-4 p-5 sm:p-6"
                @submit.prevent="xeroOrganisationForm.post(integrations.xero.select_organisation_url)"
            >
                <label class="grid max-w-md gap-2 font-semibold text-slate-800">
                    Choose the Xero organisation for this dealer
                    <select v-model="xeroOrganisationForm.tenant_id" class="h2o-field" required>
                        <option value="" disabled>Select an organisation</option>
                        <option v-for="organisation in integrations.xero.organisations" :key="organisation.id" :value="organisation.id">
                            {{ organisation.name }}
                        </option>
                    </select>
                </label>
                <p v-if="xeroOrganisationForm.errors.tenant_id" role="alert" class="text-sm text-red-700">{{ xeroOrganisationForm.errors.tenant_id }}</p>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="h2o-button-primary" :disabled="xeroOrganisationForm.processing || !xeroOrganisationForm.tenant_id">
                        Connect organisation
                    </button>
                    <a :href="integrations.xero.connect_url" class="h2o-button-secondary">Restart connection</a>
                </div>
            </form>

            <form v-else class="p-5 sm:p-6" @submit.prevent="saveXero">
                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                        <div class="text-xs font-semibold uppercase text-slate-500">Organisation</div>
                        <div class="mt-1 font-semibold text-slate-900">{{ integrations.xero.organisation_name ?? integrations.xero.tenant_reference ?? 'Not linked' }}</div>
                    </div>
                    <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                        <div class="text-xs font-semibold uppercase text-slate-500">Account mappings</div>
                        <div class="mt-1 font-semibold text-slate-900">{{ integrations.xero.account_mappings }} of {{ integrations.xero.account_codes.length }} configured</div>
                    </div>
                </div>

                <div class="mt-5 flex flex-col gap-3 border-b border-slate-200 pb-6 sm:flex-row sm:items-center">
                    <a :href="integrations.xero.connect_url" class="h2o-button-primary self-start">
                        <ExternalLink :size="17" />
                        {{ integrations.xero.state === 'inactive' ? 'Connect to Xero' : 'Reconnect Xero' }}
                    </a>
                    <button
                        v-if="integrations.xero.enabled || integrations.xero.tenant_reference"
                        type="button"
                        class="h2o-button-secondary self-start border-red-200 text-red-700 hover:bg-red-50"
                        @click="disconnectDialogOpen = true"
                    >
                        Disconnect Xero
                    </button>
                    <span v-if="!integrations.xero.oauth_configured" class="text-sm font-semibold text-amber-700">Xero OAuth credentials need to be configured on the server.</span>
                </div>
                <p v-if="integrations.xero.connection_error || integrations.xero.state === 'attention'" role="alert" class="mt-3 text-sm text-amber-800">
                    {{ integrations.xero.connection_error || 'Reconnect Xero to restore access to this organisation.' }}
                </p>

                <div class="mt-6">
                    <div>
                        <h3 class="font-bold text-slate-950">Account mapping</h3>
                        <p class="mt-1 text-sm text-slate-500">Create any missing accounts in Xero, then refresh the list.</p>
                        <div v-if="integrations.xero.connected" class="mt-3 flex flex-wrap gap-2">
                            <Link href="/app/manage/xero/catalogue/view" class="h2o-button-secondary">Xero Catalogue</Link>
                            <Link href="/app/manage/xero/mappings" class="h2o-button-secondary">Xero Mappings</Link>
                        </div>
                        <button type="button" class="h2o-button-secondary mt-3" :disabled="!integrations.xero.connected || loadingAccounts || xeroForm.processing" @click="loadAccounts">
                            {{ loadingAccounts ? 'Loading accounts…' : 'Refresh accounts' }}
                        </button>
                        <p v-if="accountError || xeroError" role="alert" class="h2o-error">{{ accountError || xeroError }}</p>
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <label v-for="accountCode in integrations.xero.account_codes" :key="accountCode.key" class="grid gap-1.5 text-sm font-semibold text-slate-800">
                            {{ accountCode.label }}
                            <select v-if="accountChoices" v-model="xeroForm.account_codes[accountCode.key]" class="h2o-field" :required="!accountCode.optional">
                                <option value="" :disabled="!accountCode.optional">{{ accountCode.optional ? 'No default account' : 'Select a Xero account' }}</option>
                                <option v-if="xeroForm.account_codes[accountCode.key] && !accountChoices[accountCode.key]?.some((option) => option.code === xeroForm.account_codes[accountCode.key])"
                                    :value="xeroForm.account_codes[accountCode.key]" disabled>{{ xeroForm.account_codes[accountCode.key] }} · unavailable</option>
                                <option v-for="option in accountChoices[accountCode.key]" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                            </select>
                            <span v-else class="font-normal text-slate-600">{{ accountCode.value || 'Unmapped' }}</span>
                            <span v-if="xeroCodeError(accountCode.key)" class="text-xs font-normal text-red-700">{{ xeroCodeError(accountCode.key) }}</span>
                        </label>
                    </div>

                    <div class="mt-6 border-t border-slate-200 pt-5">
                        <button type="submit" class="h2o-button-primary" :disabled="xeroForm.processing || !accountChoices || integrations.xero.account_codes.some(({ key, optional }) => (!optional || xeroForm.account_codes[key]) && !accountChoices?.[key]?.some((option) => option.code === xeroForm.account_codes[key]))">
                            <Save :size="17" />
                            {{ xeroForm.processing ? 'Saving...' : 'Save Xero account codes' }}
                        </button>
                    </div>
                </div>
            </form>
        </section>

        <div class="mt-6"><XeroContactSettings /></div>
        <div class="mt-6 grid gap-5 lg:grid-cols-2">
            <DocuSignPanel />
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-lg font-bold">Sendmode SMS</h2>
                <Link href="/app/manage/integrations/sms" class="mt-2 inline-block font-semibold text-h2o-800">Manage SMS settings</Link>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="text-lg font-bold">Dealer API</h2><p class="my-2 text-sm text-slate-500">Read advertised stock and selected resources using a dealer key and allowed client IPs.</p><Link href="/app/manage/integrations/api" class="font-semibold text-h2o-800">Manage API access</Link></section>
            <section class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="text-lg font-bold">Gowan exports</h2><p class="my-2 text-sm text-slate-500">Generate customer, parts, labour and technician CSV files and deliver them through SFTP.</p><Link href="/app/manage/integrations/gowan" class="font-semibold text-h2o-800">Manage Gowan exports</Link></section>
        </div>
        <ConfirmDialog
            :open="disconnectDialogOpen"
            title="Disconnect Xero"
            description="Disconnect Xero for this dealer? Existing account code mappings will be kept, but the organisation and refresh token will be removed."
            confirm-label="Disconnect"
            :processing="disconnectingXero"
            danger
            @close="disconnectDialogOpen = false"
            @confirm="disconnectXero"
        />
    </DealerLayout>
</template>
