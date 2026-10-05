<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { QuoteWorkflow } from '../types/quotes';

const props = defineProps<{ workflow: QuoteWorkflow; hasTradeIn: boolean }>();
const form = useForm({ type: 'sale', vehicle_id: props.workflow.vehicles[0]?.id || null as number | null,
    vat_type_id: null as number | null, salesperson_id: props.workflow.salesperson_id,
    trade_in_vehicle_type_id: props.workflow.trade_in_vehicle_types[0]?.id || null as number | null,
    trade_in_vat_type_id: props.workflow.trade_in_vat_types[0]?.id || null as number | null,
    registration: '',
});
const link = useForm({ contact_id: null as number | null });
const contacts = ref<{ id: number; name: string }[]>([]);
const search = ref('');
const searchError = ref('');
const findContacts = async (): Promise<void> => {
    contacts.value = []; searchError.value = '';
    if (search.value.trim().length < 2) return;
    try {
        const response = await fetch(`${props.workflow.contact_matches_url}?search=${encodeURIComponent(search.value.trim())}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Unable to search contacts.');
        contacts.value = (await response.json()).contacts;
    } catch (error) { searchError.value = error instanceof Error ? error.message : 'Unable to search contacts.'; }
};
const convert = (type: string): void => {
    if (!props.workflow.convert_url) return;
    form.type = type; form.post(props.workflow.convert_url);
};
const linkContact = (id: number | null): void => {
    if (!props.workflow.contact_url) return;
    link.contact_id = id; link.patch(props.workflow.contact_url, { preserveScroll: true });
};
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-bold text-slate-900">Quote conversion</h2>
        <template v-if="workflow.conversion">
            <p class="mt-3 text-sm text-slate-600">Converted to {{ { sale: 'vehicle sale', job: 'job card', parts: 'parts invoice' }[workflow.conversion.type] || workflow.conversion.type }} #{{ workflow.conversion.id }}.</p>
            <Link v-if="workflow.conversion.url" :href="workflow.conversion.url" class="h2o-button-secondary mt-3">View converted document</Link>
        </template>
        <template v-else>
            <p v-if="workflow.contact" class="mt-3 text-sm text-slate-600">Customer: <strong>{{ workflow.contact.name }}</strong></p>
            <div v-else-if="workflow.contact_url" class="mt-3 space-y-3">
                <p class="text-sm text-slate-600">Link a customer contact before converting the quote.</p>
                <label for="quote-contact-search" class="h2o-label">Find existing contact</label>
                <div class="flex gap-2"><input id="quote-contact-search" v-model="search" class="h2o-field min-w-0 flex-1" placeholder="Name or email" @keydown.enter.prevent="findContacts"><button type="button" class="h2o-button-secondary" @click="findContacts">Search</button></div>
                <button v-for="contact in contacts" :key="contact.id" type="button" class="block w-full rounded-md border border-slate-200 p-2 text-left text-sm hover:bg-h2o-50" :disabled="link.processing" @click="linkContact(contact.id)">{{ contact.name }}</button>
                <p v-if="searchError" role="alert" class="h2o-error">{{ searchError }}</p>
                <button type="button" class="h2o-button-secondary w-full" :disabled="link.processing" @click="linkContact(null)">Convert lead to contact</button>
            </div>
            <div v-if="workflow.can_sale && workflow.contact" class="mt-4 space-y-3">
                <div><label for="convert-vehicle" class="h2o-label">Quoted vehicle</label><select id="convert-vehicle" v-model="form.vehicle_id" class="h2o-field mt-1 w-full"><option v-for="vehicle in workflow.vehicles" :key="vehicle.id" :value="vehicle.id">{{ vehicle.name }}</option></select></div>
                <div><label for="convert-salesperson" class="h2o-label">Salesperson</label><select id="convert-salesperson" v-model="form.salesperson_id" class="h2o-field mt-1 w-full"><option :value="null">Select salesperson</option><option v-for="person in workflow.salespeople" :key="person.id" :value="person.id">{{ person.name }}</option></select></div>
                <div><label for="convert-vat" class="h2o-label">Sales VAT</label><select id="convert-vat" v-model="form.vat_type_id" class="h2o-field mt-1 w-full"><option :value="null">Select vehicle VAT</option><option v-for="vat in workflow.vat_types" :key="vat.id" :value="vat.id">{{ vat.name }} ({{ vat.scheme }})</option></select></div>
                <template v-if="hasTradeIn">
                    <div><label for="convert-trade-type" class="h2o-label">Trade-in vehicle type</label><select id="convert-trade-type" v-model="form.trade_in_vehicle_type_id" class="h2o-field mt-1 w-full"><option v-for="type in workflow.trade_in_vehicle_types" :key="type.id" :value="type.id">{{ type.name }}</option></select></div>
                    <div><label for="convert-trade-vat" class="h2o-label">Trade-in purchase VAT</label><select id="convert-trade-vat" v-model="form.trade_in_vat_type_id" class="h2o-field mt-1 w-full"><option v-for="vat in workflow.trade_in_vat_types" :key="vat.id" :value="vat.id">{{ vat.name }}</option></select></div>
                </template>
                <button type="button" class="h2o-button-primary w-full" :disabled="form.processing || !form.vehicle_id || !form.vat_type_id || !form.salesperson_id" @click="convert('sale')">Convert to vehicle sale</button>
            </div>
            <div v-if="workflow.can_job && workflow.contact" class="mt-4 space-y-3">
                <label for="convert-registration" class="h2o-label">Vehicle registration for job card</label><input id="convert-registration" v-model="form.registration" class="h2o-field w-full">
                <button type="button" class="h2o-button-primary w-full" :disabled="form.processing || !form.registration.trim()" @click="convert('job')">Convert to job card</button>
                <p class="text-xs text-slate-500">Cost and part lines are transferred. Free-type lines remain on this quote.</p>
            </div>
            <div v-if="workflow.can_parts && workflow.contact" class="mt-3"><button type="button" class="h2o-button-primary w-full" :disabled="form.processing" @click="convert('parts')">Convert to parts invoice</button><p class="mt-2 text-xs text-slate-500">Invoices part lines and deducts their quantities from stock.</p></div>
            <p v-if="!workflow.can_sale && !workflow.can_job && !workflow.can_parts" class="mt-3 text-sm text-slate-500">Your role can view this quote. Conversion requires permission to create the destination document.</p>
        </template>
        <p v-for="(error, key) in { ...form.errors, ...link.errors }" :key="key" role="alert" class="h2o-error mt-2">{{ error }}</p>
    </section>
</template>
