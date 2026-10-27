<script setup lang="ts">
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Link2, Mail, MapPin, Save, TriangleAlert, UserRound, UserSearch, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import CustomFieldsEditor from '../../../Components/CustomFieldsEditor.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { customFieldValues, type CustomFieldDefinition } from '../../../types/custom-fields';

interface Option {
    value: string;
    label: string;
}

interface Salesperson {
    id: number;
    name: string;
}

interface Address {
    line_1: string;
    line_2: string;
    town: string;
    county: string;
    postcode: string;
    country: string;
}

interface LeadFormData {
    id: number;
    contact_id: number | null;
    contact_name: string | null;
    first_name: string;
    last_name: string;
    email: string;
    mobile_number: string;
    phone_number: string;
    salesperson_id: number | null;
    source: string | null;
    address: Address;
}

interface ContactMatch extends Address {
    id: number;
    name: string;
    first_name: string;
    last_name: string;
    email: string;
    mobile_number: string;
    phone_number: string;
    address: Address;
    url: string;
}

interface OpenLeadMatch {
    id: number;
    name: string;
    url: string;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    lead: LeadFormData;
    action: string;
    sources: Option[];
    salespeople: Salesperson[];
    contact_matches_url: string;
    custom_fields: CustomFieldDefinition[];
}>();

const form = useForm({
    contact_id: props.lead.contact_id,
    first_name: props.lead.first_name,
    last_name: props.lead.last_name,
    email: props.lead.email,
    mobile_number: props.lead.mobile_number,
    phone_number: props.lead.phone_number,
    salesperson_id: props.lead.salesperson_id,
    source: props.lead.source ?? '',
    address: {
        ...props.lead.address,
        country: props.lead.address.country || 'Ireland',
    },
    custom_fields: customFieldValues(props.custom_fields),
});
const contacts = ref<ContactMatch[]>([]);
const openLeads = ref<OpenLeadMatch[]>([]);
const checkingEmail = ref(false);
const contactName = ref(props.lead.contact_name);
const originallyLinked = props.mode === 'edit' && props.lead.contact_id !== null;
const contactLinked = computed(() => form.contact_id !== null);
const pageTitle = props.mode === 'create' ? 'New lead' : 'Edit lead';
const cancelUrl = props.mode === 'edit' ? `/app/leads/${props.lead.id}` : '/app/leads';

const checkEmail = async (): Promise<void> => {
    contacts.value = [];
    openLeads.value = [];

    if (!form.email || !form.email.includes('@') || contactLinked.value) {
        return;
    }

    checkingEmail.value = true;
    const url = new URL(props.contact_matches_url, window.location.origin);
    url.searchParams.set('email', form.email);
    if (props.lead.id > 0) {
        url.searchParams.set('lead', String(props.lead.id));
    }

    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (response.ok) {
            const matches = await response.json() as { contacts: ContactMatch[]; open_leads: OpenLeadMatch[] };
            contacts.value = matches.contacts;
            openLeads.value = matches.open_leads;
        }
    } finally {
        checkingEmail.value = false;
    }
};

const useContact = (contact: ContactMatch): void => {
    form.contact_id = contact.id;
    contactName.value = contact.name;
    form.first_name = contact.first_name;
    form.last_name = contact.last_name;
    form.email = contact.email;
    form.mobile_number = contact.mobile_number;
    form.phone_number = contact.phone_number;
    form.address = { ...contact.address };
    contacts.value = [];
    openLeads.value = [];
};

const clearContact = (): void => {
    if (originallyLinked) {
        return;
    }

    form.contact_id = null;
    contactName.value = null;
};

const submit = (): void => {
    if (props.mode === 'create') {
        form.post(props.action);
        return;
    }

    form.put(props.action);
};
useUnsavedChanges(form);
</script>

<template>
    <Head :title="pageTitle" />

    <DealerLayout>
        <Link :href="cancelUrl" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            {{ mode === 'edit' ? 'Back to lead' : 'Back to Lead Manager' }}
        </Link>

        <div class="mt-5">
            <div class="text-xs font-bold uppercase text-h2o-700">Sales</div>
            <h1 class="mt-1 text-2xl font-bold text-slate-950">{{ pageTitle }}</h1>
            <p class="mt-1 text-sm text-slate-500">Capture the enquiry and assign the salesperson responsible.</p>
        </div>

        <form class="mt-6 space-y-6" @submit.prevent="submit">
            <section v-if="contactLinked" class="flex items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                <Link2 :size="20" class="mt-0.5 shrink-0" />
                <div class="min-w-0 flex-1">
                    <div class="font-bold">Linked to {{ contactName || `contact #${form.contact_id}` }}</div>
                    <p class="mt-1">Identity and address are read from the contact and will follow future contact updates.</p>
                </div>
                <button v-if="!originallyLinked" type="button" class="grid size-8 place-items-center rounded-md hover:bg-emerald-100" title="Use different details" aria-label="Use different details" @click="clearContact">
                    <X :size="18" />
                </button>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><UserRound :size="19" /></div>
                    <div>
                        <h2 class="font-bold text-slate-900">Lead identity</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Existing records are suggested when the email is checked.</p>
                    </div>
                </div>

                <div class="grid gap-5 p-5 lg:grid-cols-2">
                    <div>
                        <label for="first-name" class="block text-sm font-semibold text-slate-700">First name</label>
                        <input id="first-name" v-model="form.first_name" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked" autocomplete="given-name">
                        <p v-if="form.errors.first_name" class="mt-2 text-sm text-red-700">{{ form.errors.first_name }}</p>
                    </div>
                    <div>
                        <label for="last-name" class="block text-sm font-semibold text-slate-700">Last name</label>
                        <input id="last-name" v-model="form.last_name" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked" autocomplete="family-name">
                        <p v-if="form.errors.last_name" class="mt-2 text-sm text-red-700">{{ form.errors.last_name }}</p>
                    </div>
                    <div>
                        <label for="email" class="block text-sm font-semibold text-slate-700">Email</label>
                        <div class="relative mt-2">
                            <Mail class="pointer-events-none absolute left-3 top-3 text-slate-400" :size="18" />
                            <input id="email" v-model="form.email" type="email" class="h2o-field w-full pl-10" :disabled="contactLinked" autocomplete="email" @blur="checkEmail">
                        </div>
                        <p v-if="checkingEmail" class="mt-2 text-xs text-slate-500">Checking existing records...</p>
                        <p v-if="form.errors.email" class="mt-2 text-sm text-red-700">{{ form.errors.email }}</p>
                    </div>
                    <div>
                        <label for="mobile" class="block text-sm font-semibold text-slate-700">Mobile</label>
                        <input id="mobile" v-model="form.mobile_number" type="tel" class="h2o-field mt-2 w-full" :disabled="contactLinked" autocomplete="tel">
                        <p v-if="form.errors.mobile_number" class="mt-2 text-sm text-red-700">{{ form.errors.mobile_number }}</p>
                    </div>
                    <div>
                        <label for="phone" class="block text-sm font-semibold text-slate-700">Phone</label>
                        <input id="phone" v-model="form.phone_number" type="tel" class="h2o-field mt-2 w-full" :disabled="contactLinked" autocomplete="tel">
                    </div>
                    <div>
                        <label for="source" class="block text-sm font-semibold text-slate-700">Lead source</label>
                        <select id="source" v-model="form.source" class="h2o-field mt-2 w-full">
                            <option value="" disabled>Select source</option>
                            <option v-for="source in sources" :key="source.value" :value="source.value">{{ source.label }}</option>
                        </select>
                        <p v-if="form.errors.source" class="mt-2 text-sm text-red-700">{{ form.errors.source }}</p>
                    </div>
                    <div class="lg:col-span-2">
                        <label for="salesperson" class="block text-sm font-semibold text-slate-700">Salesperson</label>
                        <select id="salesperson" v-model="form.salesperson_id" class="h2o-field mt-2 w-full lg:max-w-md">
                            <option :value="null">Unassigned</option>
                            <option v-for="salesperson in salespeople" :key="salesperson.id" :value="salesperson.id">{{ salesperson.name }}</option>
                        </select>
                    </div>
                </div>

                <div v-if="contacts.length || openLeads.length" class="border-t border-amber-200 bg-amber-50 p-5">
                    <div class="flex items-start gap-3 text-amber-950">
                        <TriangleAlert :size="19" class="mt-0.5 shrink-0" />
                        <div>
                            <div class="font-bold">This email already appears in this dealer.</div>
                            <p class="mt-1 text-sm">Review the matching record before creating another lead.</p>
                        </div>
                    </div>
                    <div class="mt-4 grid gap-3 lg:grid-cols-2">
                        <div v-for="contact in contacts" :key="`contact-${contact.id}`" class="flex items-center justify-between gap-3 rounded-md border border-amber-200 bg-white p-3">
                            <div class="min-w-0">
                                <div class="truncate font-semibold text-slate-900">{{ contact.name }}</div>
                                <Link :href="contact.url" class="text-xs font-semibold text-h2o-800 hover:underline">Open contact #{{ contact.id }}</Link>
                            </div>
                            <button type="button" class="h2o-button-secondary shrink-0" @click="useContact(contact)">Use contact</button>
                        </div>
                        <div v-for="leadMatch in openLeads" :key="`lead-${leadMatch.id}`" class="flex items-center justify-between gap-3 rounded-md border border-amber-200 bg-white p-3">
                            <div class="min-w-0">
                                <div class="truncate font-semibold text-slate-900">Open lead: {{ leadMatch.name }}</div>
                                <div class="text-xs text-slate-500">This person may already have an active enquiry.</div>
                            </div>
                            <Link :href="leadMatch.url" class="h2o-button-secondary shrink-0">Open lead</Link>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><MapPin :size="19" /></div>
                    <h2 class="font-bold text-slate-900">Address</h2>
                </div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="line-1" class="block text-sm font-semibold text-slate-700">Address line 1</label>
                        <input id="line-1" v-model="form.address.line_1" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                    <div>
                        <label for="line-2" class="block text-sm font-semibold text-slate-700">Address line 2</label>
                        <input id="line-2" v-model="form.address.line_2" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                    <div>
                        <label for="town" class="block text-sm font-semibold text-slate-700">Town</label>
                        <input id="town" v-model="form.address.town" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                    <div>
                        <label for="county" class="block text-sm font-semibold text-slate-700">County</label>
                        <input id="county" v-model="form.address.county" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                    <div>
                        <label for="postcode" class="block text-sm font-semibold text-slate-700">Postcode</label>
                        <input id="postcode" v-model="form.address.postcode" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                    <div>
                        <label for="country" class="block text-sm font-semibold text-slate-700">Country</label>
                        <input id="country" v-model="form.address.country" type="text" class="h2o-field mt-2 w-full" :disabled="contactLinked">
                    </div>
                </div>
            </section>

            <CustomFieldsEditor v-model="form.custom_fields" :fields="custom_fields" :errors="form.errors" />

            <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-[#f4f7f8]/95 py-4 backdrop-blur">
                <Link :href="cancelUrl" class="h2o-button-secondary">Cancel</Link>
                <button type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : 'Save lead' }}
                </button>
            </div>
        </form>
    </DealerLayout>
</template>
