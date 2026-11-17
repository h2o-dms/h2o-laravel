<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { http } from '../../../http';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Credential { lovable_token_suffix: string | null; enabled: boolean; allowed_ips: string[]; scopes: string[]; token_suffix: string | null }
const props = defineProps<{ credential: Credential | null; scopes: string[]; endpoint: string; legacy_endpoint: string; client_ip: string; logs: { id: number; ip: string; resource: string; status: number; created_at: string }[] }>();
const form = useForm({ enabled: props.credential?.enabled ?? false, allowed_ips: props.credential?.allowed_ips ?? [props.client_ip], scopes: props.credential?.scopes ?? ['vehicles', 'models', 'vat', 'stocklists'] });
const ips = computed({ get: () => form.allowed_ips.join('\n'), set: (value: string) => { form.allowed_ips = value.split(/\r?\n/).map(v => v.trim()).filter(Boolean); } });
const lovableToken = ref('');
const lovableSuffix = ref(props.credential?.lovable_token_suffix ?? '');
async function lovable(action: 'generate' | 'revoke'): Promise<void> {
    rotating.value = true; error.value = ''; lovableToken.value = '';
    try {
        const result = await http<{ token: string | null }>('/app/manage/integrations/api/lovable', { method: 'POST', body: JSON.stringify({ action }) });
        lovableToken.value = result.token ?? ''; lovableSuffix.value = result.token?.slice(-8) ?? '';
    } catch { error.value = 'Unable to update the API secret. Try again.'; }
    finally { rotating.value = false; }
}
const token = ref('');
const error = ref('');
const rotating = ref(false);
async function rotate(): Promise<void> {
    rotating.value = true; error.value = ''; token.value = '';
    try { token.value = (await http<{ token: string }>('/app/manage/integrations/api/key', { method: 'POST' })).token; }
    catch { error.value = 'Unable to generate a key. Save the settings first and try again.'; }
    finally { rotating.value = false; }
}
</script>
<template>
    <Head title="Dealer API" />
    <DealerLayout>
        <Link href="/app/manage/integrations" class="text-sm font-semibold text-h2o-800">Back to integrations</Link>
        <h1 class="mt-3 text-2xl font-bold">Dealer API</h1>
        <p class="mt-2 text-sm text-slate-600">Read advertised vehicles and selected dealer resources. Use HTTPS when connecting outside this computer.</p>
        <form class="mt-6 max-w-3xl rounded-lg border bg-white p-5" @submit.prevent="form.put('/app/manage/integrations/api', { preserveScroll: true })">
            <label class="flex items-center gap-2 font-semibold"><input v-model="form.enabled" type="checkbox"> Enable main API key (fixed IP clients)</label>
            <label for="api-ips" class="h2o-label mt-5 block">Allowed client IPs (one per line)</label><textarea id="api-ips" v-model="ips" rows="4" class="h2o-field mt-1 w-full" />
            <fieldset class="mt-5"><legend class="font-semibold">Allowed resources</legend><div class="mt-3 grid gap-3 sm:grid-cols-3"><label v-for="scope in scopes" :key="scope" class="flex items-center gap-2"><input v-model="form.scopes" :value="scope" type="checkbox"> {{ scope }}</label></div></fieldset>
            <p class="mt-3 text-sm text-slate-500">Contacts, customers and suppliers include personal information. Enable them only for a client that needs this data.</p>
            <p v-for="(message, key) in form.errors" :key="key" class="h2o-error mt-2">{{ message }}</p>
            <button type="submit" class="h2o-button-primary mt-5" :disabled="form.processing">Save API settings</button>
        </form>
        <section class="mt-6 max-w-3xl rounded-lg border bg-white p-5"><h2 class="font-bold">API secret</h2><p class="mt-2 text-sm">A separate read-only key for clients without a fixed IP. Uses the allowed resources selected above. Generate or revoke it independently of the main API key.</p><p class="mt-2 text-sm">{{ lovableSuffix ? `Current secret ends in ${lovableSuffix}.` : 'No API secret generated.' }}</p><div class="mt-4 flex flex-wrap gap-3"><button type="button" class="h2o-button-secondary" :disabled="rotating" @click="lovable('generate')">{{ lovableSuffix ? 'Replace secret' : 'Generate secret' }}</button><button v-if="lovableSuffix" type="button" class="h2o-button-secondary" :disabled="rotating" @click="lovable('revoke')">Revoke secret</button></div><label v-if="lovableToken" class="mt-4 block text-sm font-semibold">Copy this secret now. It is shown once.<input :value="lovableToken" readonly class="h2o-field mt-2 w-full font-mono" @focus="($event.target as HTMLInputElement).select()"></label></section>
        <section class="mt-6 max-w-3xl rounded-lg border bg-white p-5">
            <h2 class="font-bold">API key</h2><p class="mt-2 text-sm">{{ credential?.token_suffix ? `Current key ends in ${credential.token_suffix}.` : 'No key generated.' }} Generating a new key immediately revokes the previous key and its photo URLs.</p>
            <button type="button" class="h2o-button-secondary mt-4" :disabled="rotating || !credential" @click="rotate">{{ rotating ? 'Generating...' : credential?.token_suffix ? 'Rotate API key' : 'Generate API key' }}</button>
            <p v-if="error" class="h2o-error mt-3" role="alert">{{ error }}</p>
            <div v-if="token" class="mt-4 rounded-md bg-amber-50 p-4"><label for="api-key" class="font-semibold">Copy this key now. It is shown once.</label><input id="api-key" :value="token" readonly class="h2o-field mt-2 w-full font-mono" @focus="($event.target as HTMLInputElement).select()"></div>
        </section>
        <section class="mt-6 max-w-3xl rounded-lg border bg-white p-5"><h2 class="font-bold">Connecting your client</h2><p class="mt-3 text-sm">GET <code>{{ endpoint }}/vehicles</code> with header <code>Authorization: Bearer YOUR_KEY</code>. Optional filters: id, stock_number, make, model, registration, chassis, status, from_date, to_date, page and limit (up to 300). Vehicle photo URLs expire after 30 minutes.</p><p class="mt-3 text-sm">Legacy clients can POST JSON to <code>{{ legacy_endpoint }}</code>:</p><pre class="mt-3 overflow-x-auto rounded bg-slate-50 p-3 text-sm">{ "credentials": { "secret": "YOUR_KEY" }, "get": { "vehicles": { "filter": { "status": "stock" } } } }</pre><p class="mt-2 text-sm text-slate-500">Writes are not supported. Credentials are never accepted in query strings.</p></section>
        <section class="mt-6 rounded-lg border bg-white p-5"><h2 class="font-bold">Recent API reads</h2><div class="mt-4 overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-2">Date</th><th class="p-2">IP</th><th class="p-2">Resource</th><th class="p-2">Status</th></tr></thead><tbody><tr v-for="log in logs" :key="log.id" class="border-t"><td class="p-2">{{ log.created_at }}</td><td class="p-2">{{ log.ip }}</td><td class="p-2">{{ log.resource }}</td><td class="p-2">{{ log.status }}</td></tr><tr v-if="!logs.length"><td colspan="4" class="p-4 text-slate-500">No API reads yet.</td></tr></tbody></table></div></section>
    </DealerLayout>
</template>
