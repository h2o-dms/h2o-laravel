<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { http } from '../http';

const url = '/app/notifications/browser-push';
const supported = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const publicKey = ref<string | null>(null);
const topics = ref<string[]>([]);
const enabled = ref(false);
const busy = ref(false);
const error = ref('');

const endpointHash = async (endpoint: string): Promise<string> => {
    const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint));
    return Array.from(new Uint8Array(bytes), (byte) => byte.toString(16).padStart(2, '0')).join('');
};

onMounted(async () => {
    if (!supported) return;
    try {
        const worker = await navigator.serviceWorker.getRegistration('/');
        const subscription = await worker?.pushManager.getSubscription();
        const query = subscription ? '?endpoint_hash=' + await endpointHash(subscription.endpoint) : '';
        const settings = await http<{ public_key: string | null; topics: string[] }>(url + query);
        publicKey.value = settings.public_key;
        enabled.value = settings.topics.length > 0;
        topics.value = enabled.value ? settings.topics : ['leads', 'chat', 'reminders'];
    } catch {
        error.value = 'Could not load browser notification settings.';
    }
});

const save = async (disable = false): Promise<void> => {
    busy.value = true;
    error.value = '';
    try {
        if (disable) {
            const worker = await navigator.serviceWorker.getRegistration('/');
            const subscription = await worker?.pushManager.getSubscription();
            if (subscription) {
                await http(url, { method: 'DELETE', body: JSON.stringify({ endpoint_hash: await endpointHash(subscription.endpoint) }) });
                await subscription.unsubscribe();
            }
            enabled.value = false;
            return;
        }

        if (!publicKey.value || await Notification.requestPermission() !== 'granted') {
            error.value = 'Allow notifications in your browser to enable them.';
            return;
        }

        await navigator.serviceWorker.register('/push-sw.js');
        const worker = await navigator.serviceWorker.ready;
        const key = Uint8Array.from(atob(publicKey.value.replace(/-/g, '+').replace(/_/g, '/')), (char) => char.charCodeAt(0));
        const existing = await worker.pushManager.getSubscription();
        if (existing && existing.options.applicationServerKey
            && new Uint8Array(existing.options.applicationServerKey).toString() !== key.toString()) {
            await existing.unsubscribe();
        }
        const subscription = await worker.pushManager.getSubscription()
            ?? await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });

        await http(url, { method: 'POST', body: JSON.stringify({ ...subscription.toJSON(), topics: topics.value }) });
        enabled.value = true;
    } catch {
        error.value = 'Could not update browser notifications. Check your browser settings and retry.';
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <form v-if="publicKey || enabled || error" class="border-b border-slate-200 px-4 py-3" @submit.prevent="save()">
        <fieldset :disabled="busy" class="flex flex-wrap items-center gap-3 text-xs text-slate-700">
            <legend class="mb-2 font-semibold">Browser notifications</legend>
            <template v-if="publicKey">
                <label class="flex items-center gap-1"><input v-model="topics" type="checkbox" value="leads"> Leads</label>
                <label class="flex items-center gap-1"><input v-model="topics" type="checkbox" value="chat"> Chat</label>
                <label class="flex items-center gap-1"><input v-model="topics" type="checkbox" value="reminders"> Reminders</label>
                <button class="font-semibold text-h2o-800 disabled:opacity-50" :disabled="!topics.length">{{ enabled ? 'Save' : 'Enable' }}</button>
            </template>
            <button v-if="enabled" type="button" class="font-semibold text-slate-600" @click="save(true)">Turn off</button>
        </fieldset>
        <p v-if="error" role="alert" class="mt-2 text-xs text-red-700">{{ error }}</p>
    </form>
</template>
