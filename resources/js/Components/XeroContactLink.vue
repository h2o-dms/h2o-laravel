<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { http, HttpError } from '../http';
const props = defineProps<{ contactId: number; currentId: string | null }>();
const query = ref('');
const matches = ref<Array<{ id: string; name: string; email: string }>>([]);
const chosen = ref('');
const busy = ref(false);
const error = ref('');
const failure = (caught: unknown): void => { error.value = caught instanceof HttpError ? String(caught.data.message) : caught instanceof Error ? caught.message : 'Xero request failed.'; };
const search = async (): Promise<void> => { busy.value = true; error.value = ''; chosen.value = ''; try { matches.value = (await http<{ contacts: typeof matches.value }>(`/app/manage/xero/contacts?search=${encodeURIComponent(query.value)}`)).contacts; } catch (caught) { failure(caught); } finally { busy.value = false; } };
const link = async (): Promise<void> => {
    if (props.currentId && props.currentId !== chosen.value && !window.confirm('Replace the Xero link with the selected contact in the current organisation?')) return;
    busy.value = true;
    error.value = '';
    try {
        await http(`/app/contacts/${props.contactId}/xero-link`, { method: 'POST', body: JSON.stringify({ xero_id: chosen.value }) });
        matches.value = [];
        chosen.value = '';
        router.reload();
    } catch (caught) {
        failure(caught);
    } finally {
        busy.value = false;
    }
};
</script>
<template>
    <section class="mt-5 rounded-lg border bg-white p-5"><h2 class="font-bold">Xero contact</h2><p class="mt-1 break-all text-sm text-slate-500">{{ currentId || 'No Xero contact linked.' }}</p><form class="mt-3 flex flex-wrap gap-2" @submit.prevent="search"><label>Search Xero contacts<input v-model="query" required minlength="2" maxlength="100" class="h2o-field ml-2"></label><button :disabled="busy" class="h2o-button-secondary">Search</button></form><form v-if="matches.length" class="mt-3 flex flex-wrap gap-2" @submit.prevent="link"><select v-model="chosen" required class="h2o-field"><option value="">Select matching contact</option><option v-for="contact in matches" :key="contact.id" :value="contact.id">{{ contact.name }} · {{ contact.email }}</option></select><button :disabled="busy" class="h2o-button-primary">Link selected contact</button></form><p v-if="error" role="alert" class="mt-2 text-sm text-red-700">{{ error }}</p></section>
</template>
