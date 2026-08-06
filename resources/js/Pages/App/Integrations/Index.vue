<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Boxes, CarFront, Check, CircleAlert, CircleOff, Landmark, Mail, PlugZap, Save, ShieldCheck } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

type IntegrationKey = 'xero' | 'motorcheck' | 'email' | 'parts';
type IntegrationState = 'connected' | 'attention' | 'inactive' | 'development' | 'pending';

interface MotorcheckIntegration {
    state: IntegrationState;
    enabled: boolean;
    username: string;
    has_password: boolean;
    update_url: string;
}

interface XeroIntegration {
    state: IntegrationState;
    enabled: boolean;
    connected: boolean;
    tenant_reference: string | null;
    account_mappings: number;
    disconnect_url: string;
}

interface EmailIntegration {
    state: IntegrationState;
    driver: string;
    from_address: string;
}

interface PartsIntegration {
    state: IntegrationState;
    endpoint_host: string | null;
}

const props = defineProps<{
    integrations: {
        motorcheck: MotorcheckIntegration;
        xero: XeroIntegration;
        email: EmailIntegration;
        parts: PartsIntegration;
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
        key: 'motorcheck',
        name: 'Motorcheck',
        category: 'Vehicle data',
        description: 'Registration lookups and verified vehicle specifications.',
        icon: CarFront,
        state: props.integrations.motorcheck.state,
    },
    {
        key: 'email',
        name: 'Email delivery',
        category: 'Communication',
        description: 'Transactional emails, invoices, estimates and reminders.',
        icon: Mail,
        state: props.integrations.email.state,
    },
    {
        key: 'parts',
        name: 'Parts catalogue',
        category: 'Inventory',
        description: 'Remote parts search while the catalogue service is migrated.',
        icon: Boxes,
        state: props.integrations.parts.state,
    },
]);

const selectedProvider = ref<IntegrationKey>('xero');
const disconnectingXero = ref(false);
const disconnectDialogOpen = ref(false);
const motorcheckForm = useForm({
    status: props.integrations.motorcheck.enabled ? 'active' : 'inactive',
    username: props.integrations.motorcheck.username,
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
    development: {
        label: 'Development mode',
        classes: 'bg-sky-50 text-sky-700 ring-sky-200',
        icon: PlugZap,
    },
    pending: {
        label: 'Setup pending',
        classes: 'bg-amber-50 text-amber-800 ring-amber-200',
        icon: CircleAlert,
    },
};

const connectedCount = computed(() => providers.value.filter((provider) => provider.state === 'connected').length);
const attentionCount = computed(() => providers.value.filter((provider) => ['attention', 'pending'].includes(provider.state)).length);
const selectedDefinition = computed(() => providers.value.find((provider) => provider.key === selectedProvider.value) ?? providers.value[0]);

const saveMotorcheck = (): void => {
    motorcheckForm.put(props.integrations.motorcheck.update_url, {
        preserveScroll: true,
        onSuccess: () => motorcheckForm.reset('password'),
    });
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

        <section class="mt-6 grid gap-3 md:grid-cols-2 xl:grid-cols-4" aria-label="Available integrations">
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

            <div v-else-if="selectedProvider === 'xero'" class="p-5 sm:p-6">
                <div class="max-w-3xl">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Organisation</dt>
                            <dd class="mt-1 font-semibold text-slate-900">{{ integrations.xero.tenant_reference ?? 'Not linked' }}</dd>
                        </div>
                        <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Account mappings</dt>
                            <dd class="mt-1 font-semibold text-slate-900">{{ integrations.xero.account_mappings }} configured</dd>
                        </div>
                    </dl>
                    <p class="mt-5 text-sm leading-6 text-slate-600">
                        Existing Xero connection data from the transplanted database is recognised. The new OAuth connection flow will be enabled with the Xero connector implementation.
                    </p>
                    <div class="mt-6 flex items-center gap-3 border-t border-slate-200 pt-5">
                        <button v-if="integrations.xero.enabled" type="button" class="h2o-button-secondary border-red-200 text-red-700 hover:bg-red-50" @click="disconnectDialogOpen = true">
                            Disconnect Xero
                        </button>
                        <button v-else type="button" class="h2o-button-primary" disabled>Connect Xero</button>
                    </div>
                </div>
            </div>

            <div v-else-if="selectedProvider === 'email'" class="p-5 sm:p-6">
                <div class="max-w-3xl">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Delivery driver</dt>
                            <dd class="mt-1 font-semibold capitalize text-slate-900">{{ integrations.email.driver }}</dd>
                        </div>
                        <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                            <dt class="text-xs font-semibold uppercase text-slate-500">From address</dt>
                            <dd class="mt-1 break-all font-semibold text-slate-900">{{ integrations.email.from_address }}</dd>
                        </div>
                    </dl>
                    <p class="mt-5 text-sm leading-6 text-slate-600">Email delivery is managed at platform level so mail server credentials remain outside dealer data.</p>
                </div>
            </div>

            <div v-else class="p-5 sm:p-6">
                <div class="max-w-3xl">
                    <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">
                        <div class="text-xs font-semibold uppercase text-slate-500">Parts server</div>
                        <div class="mt-1 font-semibold text-slate-900">{{ integrations.parts.endpoint_host ?? 'Endpoint not configured' }}</div>
                    </div>
                    <p class="mt-5 text-sm leading-6 text-slate-600">The rebuild will continue using the existing remote catalogue search until the parts service is brought into H2O.</p>
                </div>
            </div>
        </section>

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
