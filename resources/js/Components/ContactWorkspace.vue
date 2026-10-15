<script setup lang="ts">
import { Link, useForm, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
interface Pager<T> { data: T[]; links: { url: string | null; label: string; active: boolean }[] }
export interface ContactWorkspaceData {
    notes: Pager<{ id: number; content: string; author: string; date: string | null }>;
    links: Pager<{ id: number; registration: string; make: string | null; model: string | null; trim: string | null; vin: string | null; status: string; previous_registration: string | null; url: string | null }>;
    vehicles: { id: number; registration: string; description: string; date: string | null; warranty: string | null; warranty_costs: { description: string | null; amount: string; date: string | null }[]; url: string }[];
    history: { id: string; label: string; url: string; status: string; registration: string | null }[];
    can_edit: boolean; can_merge: boolean; merged_into: { id: number; url: string } | null;
}
const props = defineProps<{ contactId: number; contactName: string; xeroId: string | null; workspace: ContactWorkspaceData }>();
const note = useForm({ content: '' });
const link = useForm({ registration: '', make: '', model: '', trim: '', vin: '', previous_registration: '', reassign: false });
const merge = useForm({ target_id: '' });
const search = ref(''); const matches = ref<{ id: number; label: string; xero_id: string | null }[]>([]); const confirmMerge = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let searchController: AbortController | undefined;
const searchError = ref('');
const findMatches = async (): Promise<void> => {
    clearTimeout(searchTimer); searchController?.abort();
    if (!search.value.trim()) { matches.value = []; return; }
    const controller = new AbortController(); searchController = controller; searchError.value = '';
    try {
        const response = await fetch(`/app/contacts/matches?search=${encodeURIComponent(search.value.trim())}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (!controller.signal.aborted) matches.value = data.filter((c: { id: number }) => c.id !== props.contactId);
    } catch { if (!controller.signal.aborted) searchError.value = 'Contacts could not be loaded. Try again.'; }
};
watch(search, () => { clearTimeout(searchTimer); searchController?.abort(); matches.value = []; merge.target_id = ''; searchTimer = setTimeout(() => void findMatches(), 250); });
onBeforeUnmount(() => { clearTimeout(searchTimer); searchController?.abort(); });

const mergeLabel = () => matches.value.find(c => String(c.id) === String(merge.target_id))?.label ?? merge.target_id;
const selectedContact = computed(() => matches.value.find(c => String(c.id) === String(merge.target_id)));
const retainedXeroId = computed(() => selectedContact.value?.xero_id || props.xeroId);
const xeroMergeLabel = computed(() => selectedContact.value?.xero_id
    ? "Keep the selected contact's Xero ID:"
    : retainedXeroId.value ? "Inherit this contact's Xero ID:" : 'Neither contact has a Xero ID.');
watch(() => merge.target_id, () => merge.clearErrors());
const reviewMerge = () => {
    merge.clearErrors();
    confirmMerge.value = true;
};
const submitMerge = () => {
    if (!merge.target_id || merge.processing) return;
    merge.post(`/app/contacts/${props.contactId}/merge`, {
        preserveScroll: true,
        onSuccess: () => { confirmMerge.value = false; },
    });
};
</script>
<template>
    <div class="mt-6 space-y-6">
        <p v-if="workspace.merged_into" class="rounded-lg bg-amber-50 p-4 text-sm">This contact was merged into <Link :href="workspace.merged_into.url" class="font-semibold underline">contact #{{ workspace.merged_into.id }}</Link>.</p>
        <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Notes</h2>
            <form v-if="workspace.can_edit" class="mt-4 space-y-2" @submit.prevent="note.post(`/app/contacts/${contactId}/notes`, { preserveScroll: true, onSuccess: () => note.reset() })">
                <label class="block text-sm font-semibold" for="contact-note">Add a note</label><textarea id="contact-note" v-model="note.content" class="h2o-field w-full" maxlength="10000" required rows="3" />
                <p v-if="note.errors.content" class="text-sm text-red-700">{{ note.errors.content }}</p><button class="h2o-button-primary" :disabled="note.processing">Add note</button>
            </form>
            <article v-for="entry in workspace.notes.data" :key="entry.id" class="mt-4 border-t py-3"><div class="flex justify-between text-xs text-slate-500"><span>{{ entry.author }} · {{ entry.date ? new Date(entry.date).toLocaleString('en-IE') : '' }}</span><button v-if="workspace.can_edit" class="text-red-700" @click="router.delete(`/app/contacts/${contactId}/notes/${entry.id}`, { preserveScroll: true })">Remove</button></div><p class="mt-2 whitespace-pre-wrap text-sm">{{ entry.content }}</p></article>
            <nav class="mt-3 flex gap-2" aria-label="Notes pages"><template v-for="(page, index) in workspace.notes.links" :key="index"><Link v-if="page.url" :href="page.url" preserve-scroll class="rounded border px-2 py-1 text-sm" :class="page.active ? 'bg-h2o-100' : ''"><span v-html="page.label" /></Link></template></nav>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Vehicle associations</h2>
            <form v-if="workspace.can_edit" class="mt-4 space-y-3" @submit.prevent="link.post(`/app/contacts/${contactId}/links`, { preserveScroll: true, onSuccess: () => link.reset() })">
                <div class="grid gap-3 md:grid-cols-3"><label v-for="field in (['registration', 'make', 'model', 'trim', 'vin', 'previous_registration'] as const)" :key="field" class="text-sm capitalize">{{ field.replaceAll('_', ' ') }}<input v-model="link[field]" class="h2o-field mt-1 w-full" :required="field === 'registration'" :maxlength="field.includes('registration') ? 50 : 100" /></label></div>
                <label class="flex items-center gap-2 text-sm"><input v-model="link.reassign" type="checkbox" /> Reassign this registration if linked to another contact (the previous association remains in history).</label>
                <p v-for="error in link.errors" :key="error" class="text-sm text-red-700">{{ error }}</p><button class="h2o-button-primary" :disabled="link.processing">Link vehicle</button>
            </form>
            <div v-for="entry in workspace.links.data" :key="entry.id" class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-sm"><div><Link v-if="entry.url" :href="entry.url" class="font-semibold text-h2o-800 underline">{{ entry.registration }}</Link><strong v-else>{{ entry.registration }}</strong> · {{ [entry.make, entry.model, entry.trim].filter(Boolean).join(' ') }}<p class="text-xs text-slate-500">{{ entry.vin }} · {{ entry.status }}</p></div><button v-if="workspace.can_edit && entry.status === 'active'" class="text-h2o-800 underline" @click="Object.assign(link, { registration: entry.registration, make: entry.make || '', model: entry.model || '', trim: entry.trim || '', vin: entry.vin || '', previous_registration: entry.previous_registration || '', reassign: false })">Edit association</button><button v-if="workspace.can_edit && entry.status === 'active'" class="text-red-700" @click="router.delete(`/app/contacts/${contactId}/links/${entry.id}`, { preserveScroll: true })">Archive association</button></div>
            <nav class="mt-3 flex gap-2" aria-label="Association pages"><template v-for="(page, index) in workspace.links.links" :key="index"><Link v-if="page.url" :href="page.url" preserve-scroll class="rounded border px-2 py-1 text-sm"><span v-html="page.label" /></Link></template></nav>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-bold">Vehicle sales & warranties</h2><p v-if="!workspace.vehicles.length" class="mt-3 text-sm text-slate-500">No vehicle sales recorded.</p><Link v-for="vehicle in workspace.vehicles" :key="vehicle.id" :href="vehicle.url" class="mt-3 block rounded border p-3 text-sm hover:bg-slate-50"><strong>{{ vehicle.registration }}</strong> · {{ vehicle.description }}<p>{{ vehicle.date }}<span v-if="vehicle.warranty"> · Warranty: {{ vehicle.warranty }}</span></p><p v-for="(cost, index) in vehicle.warranty_costs" :key="index" class="mt-1 text-xs text-slate-500">Warranty: {{ cost.description }} · {{ cost.amount }} · {{ cost.date }}</p></Link></section>
        <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-bold">Sales, purchases & job cards</h2><p v-if="!workspace.history.length" class="mt-3 text-sm text-slate-500">No records available.</p><div class="mt-3 grid gap-2 md:grid-cols-3"><Link v-for="record in workspace.history" :key="record.id" :href="record.url" class="rounded border p-3 text-sm hover:bg-slate-50"><strong>{{ record.label }}</strong><p>{{ record.registration }} · {{ record.status }}</p></Link></div><p class="mt-3 text-xs text-slate-500">Most recent 100 records in each category.</p></section>
        <section v-if="workspace.can_merge" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-bold">Merge duplicate contact</h2>
            <p class="mt-2 text-sm text-slate-600">Choose the contact to keep. This contact will be archived and its records moved to the selected contact. Issued invoice details and consent preferences are retained.</p>
            <p class="mt-2 text-sm text-slate-600">The selected contact keeps its Xero ID. If it has no Xero ID, it inherits this contact's Xero ID.</p>
            <form class="mt-4 flex flex-wrap gap-3" @submit.prevent="findMatches">
                <input v-model="search" class="h2o-field" placeholder="Name or email" aria-label="Find destination contact" maxlength="100" />
                <button class="h2o-button-secondary">Search contacts</button>
            </form>
            <p v-if="searchError" role="alert" class="mt-2 text-sm text-red-700">{{ searchError }}</p>
            <label class="mt-3 block text-sm">Contact to keep
                <select v-model="merge.target_id" class="h2o-field mt-1 w-full" :disabled="merge.processing">
                    <option value="">Select contact</option>
                    <option v-for="entry in matches" :key="entry.id" :value="entry.id">{{ entry.label }} (#{{ entry.id }})</option>
                </select>
            </label>
            <p v-if="merge.errors.target_id" role="alert" class="mt-2 text-sm text-red-700">{{ merge.errors.target_id }}</p>
            <button :disabled="!selectedContact || merge.processing" class="h2o-button-secondary mt-3" @click="reviewMerge">Review merge</button>
        </section>
    </div>
    <ConfirmDialog
        :open="confirmMerge"
        title="Merge these contacts?"
        :description="`Keep ${mergeLabel()} (#${merge.target_id}) and archive ${contactName} (#${contactId}). After merging, you will be taken to the selected contact. The relationship transfer cannot be automatically undone.`"
        confirm-label="Merge contacts"
        :processing="merge.processing"
        danger
        @close="!merge.processing && (confirmMerge = false)"
        @confirm="submitMerge"
    >
        <p class="text-sm text-slate-600">{{ xeroMergeLabel }}</p>
        <p v-if="retainedXeroId" class="mt-1 break-all text-sm font-semibold">{{ retainedXeroId }}</p>
        <p v-for="error in merge.errors" :key="error" role="alert" class="mt-3 rounded bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
    </ConfirmDialog>
</template>
