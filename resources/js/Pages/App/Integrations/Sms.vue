<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';

const props = defineProps<{ has_key: boolean; senders: { label: string; value: string }[] }>();
const form = useForm({ api_key: '', senders: props.senders.map(row => ({ ...row })) });
const balance = ref<number | null>(null);
const error = ref('');
const busy = ref(false);

async function checkBalance() {
    busy.value = true;
    balance.value = null;
    error.value = '';
    try {
        balance.value = (await http<{ balance: number }>('/app/manage/integrations/sms/balance')).balance;
    } catch (caught) {
        error.value = caught instanceof Error ? caught.message : 'Unable to load the balance.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head title="Sendmode SMS" />
    <DealerLayout>
        <Link href="/app/manage/integrations" class="text-sm font-semibold text-h2o-800">Back to integrations</Link>
        <h1 class="mt-3 text-2xl font-bold">Sendmode SMS</h1>
        <form class="mt-5 max-w-3xl space-y-4 rounded-lg border bg-white p-5" @submit.prevent="form.put('/app/manage/integrations/sms', { onSuccess: () => form.reset('api_key') })">
            <label class="block text-sm font-semibold">API key
                <input v-model="form.api_key" type="password" autocomplete="new-password" maxlength="500" class="h2o-field mt-1 w-full" :placeholder="has_key ? 'Saved · enter a replacement to change it' : 'Enter a Sendmode API key'">
            </label>
            <fieldset class="space-y-2">
                <legend class="mb-2 text-sm font-semibold">Sender IDs</legend>
                <div v-for="(row, index) in form.senders" :key="index" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                    <input v-model="row.label" required maxlength="100" aria-label="Sender label" placeholder="Label" class="h2o-field">
                    <input v-model="row.value" required maxlength="15" aria-label="Sender ID" placeholder="Sender ID" class="h2o-field">
                    <button type="button" class="h2o-button-secondary" @click="form.senders.splice(index, 1)">Remove</button>
                </div>
                <button type="button" class="h2o-button-secondary" @click="form.senders.push({ label: '', value: '' })">Add sender</button>
            </fieldset>
            <p v-for="message in form.errors" :key="message" class="h2o-error" role="alert">{{ message }}</p>
            <div class="flex flex-wrap gap-2">
                <button class="h2o-button-primary" :disabled="form.processing">Save settings</button>
                <button type="button" class="h2o-button-secondary" :disabled="busy || !has_key" @click="checkBalance">Check balance</button>
            </div>
            <p v-if="balance !== null" role="status">{{ balance }} credits available</p>
            <p v-if="error" class="h2o-error" role="alert">{{ error }}</p>
        </form>
    </DealerLayout>
</template>
