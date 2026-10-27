<script setup lang="ts">
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Building2, Mail, MapPin, Save, ShieldCheck, TriangleAlert, UserRound } from '@lucide/vue';
import CustomFieldsEditor from '../../../Components/CustomFieldsEditor.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { customFieldValues, type CustomFieldDefinition } from '../../../types/custom-fields';

interface ContactFormData {
    id: number;
    kind: 'person' | 'company';
    type: 'customer' | 'supplier' | 'both';
    first_name: string;
    last_name: string;
    company_name: string;
    email: string;
    alt_email: string | null;
    phone_number: string;
    mobile: string | null;
    address: {
        line_1: string;
        line_2: string;
        town: string;
        county: string;
        postcode: string;
        country: string;
    };
    gdpr: {
        post: boolean;
        sms: boolean;
        email: boolean;
        phone: boolean;
    };
}

const props = defineProps<{
    mode: 'create' | 'edit';
    contact: ContactFormData | null;
    action: string;
    custom_fields: CustomFieldDefinition[];
}>();

const emptyContact: Omit<ContactFormData, 'id'> = {
    kind: 'person',
    type: 'customer',
    first_name: '',
    last_name: '',
    company_name: '',
    email: '',
    alt_email: null,
    phone_number: '',
    mobile: null,
    address: {
        line_1: '',
        line_2: '',
        town: '',
        county: '',
        postcode: '',
        country: 'Ireland',
    },
    gdpr: {
        post: false,
        sms: false,
        email: false,
        phone: false,
    },
};

const initialContact = props.contact ?? emptyContact;
const form = useForm({
    kind: initialContact.kind,
    type: initialContact.type,
    first_name: initialContact.first_name,
    last_name: initialContact.last_name,
    company_name: initialContact.company_name,
    email: initialContact.email,
    alt_email: initialContact.alt_email ?? '',
    phone_number: initialContact.phone_number,
    mobile: initialContact.mobile ?? '',
    address: { ...initialContact.address },
    gdpr: { ...initialContact.gdpr },
    custom_fields: customFieldValues(props.custom_fields),
});

const submit = (): void => {
    if (props.mode === 'create') {
        form.post(props.action);
        return;
    }

    form.put(props.action);
};

const cancelUrl = props.contact ? `/app/contacts/${props.contact.id}` : '/app/contacts';
const pageTitle = props.mode === 'create' ? 'New contact' : 'Edit contact';
useUnsavedChanges(form);
</script>

<template>
    <Head :title="pageTitle" />

    <DealerLayout>
        <Link :href="cancelUrl" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            {{ contact ? 'Back to contact' : 'Back to contacts' }}
        </Link>

        <div class="mt-5">
            <div class="text-xs font-bold uppercase text-h2o-700">Manage</div>
            <h1 class="mt-1 text-2xl font-bold text-slate-950">{{ pageTitle }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ mode === 'create' ? 'Add a person or company to this dealer.' : 'Update the active contact record.' }}
            </p>
        </div>

        <form class="mt-6 space-y-6" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <UserRound :size="19" />
                    </div>
                    <div>
                        <h2 class="font-bold text-slate-900">Contact identity</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Choose how this record is represented and used.</p>
                    </div>
                </div>

                <div class="grid gap-6 p-5 lg:grid-cols-2">
                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-700">Contact kind</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-md border p-3 transition"
                                :class="form.kind === 'person' ? 'border-h2o-500 bg-h2o-50' : 'border-slate-300 hover:bg-slate-50'"
                            >
                                <input v-model="form.kind" type="radio" value="person" class="size-4 accent-h2o-800">
                                <UserRound :size="18" class="text-h2o-800" />
                                <span class="text-sm font-semibold text-slate-800">Person</span>
                            </label>
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-md border p-3 transition"
                                :class="form.kind === 'company' ? 'border-h2o-500 bg-h2o-50' : 'border-slate-300 hover:bg-slate-50'"
                            >
                                <input v-model="form.kind" type="radio" value="company" class="size-4 accent-h2o-800">
                                <Building2 :size="18" class="text-h2o-800" />
                                <span class="text-sm font-semibold text-slate-800">Company</span>
                            </label>
                        </div>
                        <p v-if="form.errors.kind" class="mt-2 text-sm text-red-700">{{ form.errors.kind }}</p>
                    </fieldset>

                    <div>
                        <label for="contact-role" class="block text-sm font-semibold text-slate-700">Contact role</label>
                        <select id="contact-role" v-model="form.type" class="h2o-field mt-2 w-full">
                            <option value="customer">Customer</option>
                            <option value="supplier">Supplier</option>
                            <option value="both">Customer & supplier</option>
                        </select>
                        <p v-if="form.errors.type" class="mt-2 text-sm text-red-700">{{ form.errors.type }}</p>
                    </div>

                    <div v-if="form.kind === 'company'" class="lg:col-span-2">
                        <label for="company-name" class="block text-sm font-semibold text-slate-700">Company name</label>
                        <input id="company-name" v-model="form.company_name" type="text" class="h2o-field mt-2 w-full" autocomplete="organization">
                        <p v-if="form.errors.company_name" class="mt-2 text-sm text-red-700">{{ form.errors.company_name }}</p>
                    </div>

                    <div>
                        <label for="first-name" class="block text-sm font-semibold text-slate-700">
                            {{ form.kind === 'company' ? 'Contact first name' : 'First name' }}
                        </label>
                        <input id="first-name" v-model="form.first_name" type="text" class="h2o-field mt-2 w-full" autocomplete="given-name">
                        <p v-if="form.errors.first_name" class="mt-2 text-sm text-red-700">{{ form.errors.first_name }}</p>
                    </div>

                    <div>
                        <label for="last-name" class="block text-sm font-semibold text-slate-700">
                            {{ form.kind === 'company' ? 'Contact last name' : 'Last name' }}
                        </label>
                        <input id="last-name" v-model="form.last_name" type="text" class="h2o-field mt-2 w-full" autocomplete="family-name">
                        <p v-if="form.errors.last_name" class="mt-2 text-sm text-red-700">{{ form.errors.last_name }}</p>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <Mail :size="19" />
                    </div>
                    <div>
                        <h2 class="font-bold text-slate-900">Contact information</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Email uniqueness is checked among active contacts in this dealer.</p>
                    </div>
                </div>

                <div class="grid gap-5 p-5 lg:grid-cols-2">
                    <div>
                        <label for="email" class="block text-sm font-semibold text-slate-700">Primary email</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            class="h2o-field mt-2 w-full"
                            autocomplete="email"
                            @input="form.clearErrors('email')"
                        >
                        <div v-if="form.errors.email" class="mt-2 flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <TriangleAlert :size="17" class="mt-0.5 shrink-0" />
                            {{ form.errors.email }}
                        </div>
                    </div>
                    <div>
                        <label for="alt-email" class="block text-sm font-semibold text-slate-700">Alternate email</label>
                        <input
                            id="alt-email"
                            v-model="form.alt_email"
                            type="email"
                            class="h2o-field mt-2 w-full"
                            autocomplete="email"
                            @input="form.clearErrors('alt_email')"
                        >
                        <div v-if="form.errors.alt_email" class="mt-2 flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <TriangleAlert :size="17" class="mt-0.5 shrink-0" />
                            {{ form.errors.alt_email }}
                        </div>
                    </div>
                    <div>
                        <label for="mobile" class="block text-sm font-semibold text-slate-700">Mobile</label>
                        <input id="mobile" v-model="form.mobile" type="tel" class="h2o-field mt-2 w-full" autocomplete="mobile tel">
                        <p v-if="form.errors.mobile" class="mt-2 text-sm text-red-700">{{ form.errors.mobile }}</p>
                    </div>
                    <div>
                        <label for="phone" class="block text-sm font-semibold text-slate-700">Phone</label>
                        <input id="phone" v-model="form.phone_number" type="tel" class="h2o-field mt-2 w-full" autocomplete="tel">
                        <p v-if="form.errors.phone_number" class="mt-2 text-sm text-red-700">{{ form.errors.phone_number }}</p>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <MapPin :size="19" />
                    </div>
                    <h2 class="font-bold text-slate-900">Address</h2>
                </div>

                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="address-line-1" class="block text-sm font-semibold text-slate-700">Address line 1</label>
                        <input id="address-line-1" v-model="form.address.line_1" type="text" class="h2o-field mt-2 w-full" autocomplete="address-line1">
                    </div>
                    <div class="sm:col-span-2 lg:col-span-1">
                        <label for="address-line-2" class="block text-sm font-semibold text-slate-700">Address line 2</label>
                        <input id="address-line-2" v-model="form.address.line_2" type="text" class="h2o-field mt-2 w-full" autocomplete="address-line2">
                    </div>
                    <div>
                        <label for="town" class="block text-sm font-semibold text-slate-700">Town</label>
                        <input id="town" v-model="form.address.town" type="text" class="h2o-field mt-2 w-full" autocomplete="address-level2">
                    </div>
                    <div>
                        <label for="county" class="block text-sm font-semibold text-slate-700">County</label>
                        <input id="county" v-model="form.address.county" type="text" class="h2o-field mt-2 w-full" autocomplete="address-level1">
                    </div>
                    <div>
                        <label for="postcode" class="block text-sm font-semibold text-slate-700">Postcode</label>
                        <input id="postcode" v-model="form.address.postcode" type="text" class="h2o-field mt-2 w-full" autocomplete="postal-code">
                    </div>
                    <div class="sm:col-span-2 lg:col-span-1">
                        <label for="country" class="block text-sm font-semibold text-slate-700">Country</label>
                        <input id="country" v-model="form.address.country" type="text" class="h2o-field mt-2 w-full" autocomplete="country-name">
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <ShieldCheck :size="19" />
                    </div>
                    <div>
                        <h2 class="font-bold text-slate-900">Communication consent</h2>
                        <p class="mt-0.5 text-sm text-slate-500">Select each channel the contact has approved.</p>
                    </div>
                </div>

                <div class="grid divide-y divide-slate-100 sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
                    <label v-for="channel in ['post', 'sms', 'email', 'phone']" :key="channel" class="flex cursor-pointer items-center justify-between gap-3 px-5 py-4">
                        <span class="text-sm font-semibold capitalize text-slate-700">{{ channel }}</span>
                        <input v-model="form.gdpr[channel as keyof typeof form.gdpr]" type="checkbox" class="size-5 accent-h2o-800">
                    </label>
                </div>
            </section>

            <CustomFieldsEditor v-model="form.custom_fields" :fields="custom_fields" :errors="form.errors" />

            <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-[#f4f7f8]/95 py-4 backdrop-blur">
                <Link :href="cancelUrl" class="h2o-button-secondary">Cancel</Link>
                <button type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : 'Save contact' }}
                </button>
            </div>
        </form>
    </DealerLayout>
</template>
