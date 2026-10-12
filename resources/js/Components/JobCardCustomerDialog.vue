<script setup lang="ts">
import { onMounted, onUnmounted, reactive, ref } from 'vue';
import { X } from '@lucide/vue';
import CustomFieldsEditor from './CustomFieldsEditor.vue';
import { http, HttpError } from '../http';
import { customFieldValues, type CustomFieldDefinition } from '../types/custom-fields';

const props = defineProps<{ action: string; fields: CustomFieldDefinition[] }>();
interface Customer { id: number; name: string; email: string | null; alt_email: string | null; phone: string | null }
const emit = defineEmits<{
    close: [];
    created: [contact: Customer, warning: string | null];
}>();
const busy = ref(false);
const dialog = ref<HTMLElement | null>(null);
let previousFocus: HTMLElement | null = null;
onMounted(() => {
    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    dialog.value?.querySelector<HTMLElement>('select, input')?.focus();
});
onUnmounted(() => previousFocus?.focus());
const trapFocus = (event: KeyboardEvent): void => {
    const fields = dialog.value?.querySelectorAll<HTMLElement>('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled)');
    if (!fields?.length) return;
    const first = fields[0]; const last = fields[fields.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
};
const errors = ref<Record<string, string>>({});
const message = ref('');
const form = reactive({
    kind: 'person', type: 'customer', first_name: '', last_name: '', company_name: '',
    email: '', alt_email: '', phone_number: '', mobile: '',
    address: { line_1: '', line_2: '', town: '', county: '', postcode: '', country: 'Ireland' },
    gdpr: { post: false, sms: false, email: false, phone: false },
    custom_fields: customFieldValues(props.fields),
});
const identityFields = ['first_name', 'last_name', 'email', 'alt_email', 'phone_number', 'mobile'] as const;
const addressFields = ['line_1', 'line_2', 'town', 'county', 'postcode', 'country'] as const;
const channels = ['post', 'sms', 'email', 'phone'] as const;
const labels: Record<string, string> = { first_name: 'First name', last_name: 'Last name', email: 'Email', alt_email: 'Alternative email', phone_number: 'Phone', mobile: 'Mobile', line_1: 'Address line 1', line_2: 'Address line 2', town: 'Town', county: 'County', postcode: 'Postcode', country: 'Country' };
const save = async (): Promise<void> => {
    if (busy.value) return;
    busy.value = true; errors.value = {}; message.value = '';
    try {
        const result = await http<{ contact: Customer; warning: string | null }>(props.action, { method: 'POST', body: JSON.stringify(form) });
        emit('created', result.contact, result.warning);
    } catch (caught) {
        if (caught instanceof HttpError && caught.status === 422 && caught.data.errors) {
            errors.value = Object.fromEntries(Object.entries(caught.data.errors as Record<string, string[]>).map(([field, messages]) => [field, messages[0]]));
        } else { message.value = caught instanceof Error ? caught.message : 'Unable to create customer. Please try again.'; }
    } finally { busy.value = false; }
};
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4" @click.self="!busy && emit('close')" @keydown.esc="!busy && emit('close')">
            <section ref="dialog" role="dialog" aria-modal="true" aria-labelledby="job-customer-title" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-lg bg-white shadow-xl" @keydown.tab="trapFocus">
                <form @submit.prevent="save">
                    <div class="flex items-start justify-between border-b p-5">
                        <div><h2 id="job-customer-title" class="font-bold text-slate-950">Create customer</h2><p class="mt-1 text-sm text-slate-500">The customer will be selected in this job card. Your job card details are kept.</p></div>
                        <button type="button" aria-label="Close" class="h2o-button-secondary" :disabled="busy" @click="emit('close')"><X :size="18" /></button>
                    </div>
                    <div class="space-y-5 p-5">
                        <label class="h2o-label block">Customer kind<select v-model="form.kind" class="h2o-field mt-1 w-full"><option value="person">Person</option><option value="company">Company</option></select></label>
                        <label v-if="form.kind === 'company'" class="h2o-label block">Company name *<input v-model="form.company_name" required maxlength="100" class="h2o-field mt-1 w-full"><span v-if="errors.company_name" class="h2o-error">{{ errors.company_name }}</span></label>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label v-for="field in identityFields" :key="field" class="h2o-label block">{{ labels[field] }}{{ field === 'first_name' && form.kind === 'person' ? ' *' : '' }}<input v-model="form[field]" :type="field.includes('email') ? 'email' : 'text'" :required="field === 'first_name' && form.kind === 'person'" :maxlength="field === 'mobile' ? 100 : 255" class="h2o-field mt-1 w-full"><span v-if="errors[field]" class="h2o-error">{{ errors[field] }}</span></label>
                        </div>
                        <fieldset><legend class="font-bold text-slate-900">Address</legend><div class="mt-3 grid gap-4 sm:grid-cols-2"><label v-for="field in addressFields" :key="field" class="h2o-label block">{{ labels[field] }}<input v-model="form.address[field]" :maxlength="field === 'postcode' ? 50 : field === 'country' ? 100 : 255" class="h2o-field mt-1 w-full"><span v-if="errors[`address.${field}`]" class="h2o-error">{{ errors[`address.${field}`] }}</span></label></div></fieldset>
                        <fieldset><legend class="font-bold text-slate-900">Contact consent</legend><div class="mt-3 flex flex-wrap gap-5"><label v-for="channel in channels" :key="channel" class="flex items-center gap-2 text-sm capitalize"><input v-model="form.gdpr[channel]" type="checkbox">{{ channel }}</label></div></fieldset>
                        <CustomFieldsEditor v-model="form.custom_fields" :fields="fields" :errors="errors" />
                        <div v-if="message || Object.keys(errors).length" role="alert" class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ message || 'Please review the highlighted fields.' }}<p v-for="(error, field) in errors" :key="field">{{ error }}</p></div>
                    </div>
                    <div class="flex justify-end gap-2 border-t bg-slate-50 p-5"><button type="button" class="h2o-button-secondary" :disabled="busy" @click="emit('close')">Cancel</button><button type="submit" class="h2o-button-primary" :disabled="busy">{{ busy ? 'Creating...' : 'Create and select customer' }}</button></div>
                </form>
            </section>
        </div>
    </Teleport>
</template>
