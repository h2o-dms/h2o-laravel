<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

type Severity = '' | 'green' | 'amber' | 'red';
interface Item {
    itemId: number; title: string; section: string; severity: Severity; note: string;
    media: { filename: string; url: string }[];
}
interface Check { id: number; name: string; completed_at: string | null; revision: string; items: Item[] }
const props = defineProps<{
    number: number; registration: string; back_url: string; action: string; check: Check | null;
    options: { id: number; name: string }[]; pdf_url: string | null; settings_url: string | null;
    can_edit: boolean; can_remove: boolean; quote_url: string | null; quote_created: boolean;
}>();
const assign = useForm({ health_check_id: null as number | null });
const form = useForm({ id: 0, revision: '', complete: false, items: [] as Pick<Item, 'itemId' | 'severity' | 'note'>[] });
const upload = useForm({ id: 0, file: null as File | null });
const editing = computed(() => props.can_edit && !props.check?.completed_at);
const totals = computed(() => ({
    green: form.items.filter(item => item.severity === 'green').length,
    amber: form.items.filter(item => item.severity === 'amber').length,
    red: form.items.filter(item => item.severity === 'red').length,
    unchecked: form.items.filter(item => !item.severity).length,
}));

watch(() => props.check, (check) => {
    form.defaults({
        id: check?.id ?? 0, revision: check?.revision ?? '', complete: false,
        items: check?.items.map(({ itemId, severity, note }) => ({ itemId, severity, note })) ?? [],
    }).reset();
}, { immediate: true });

function save(complete: boolean) {
    if (complete && !window.confirm('Complete and lock this health check?')) return;
    form.complete = complete;
    form.put(props.action, { preserveScroll: true });
}

function attach(event: Event, itemId: number) {
    const input = event.target as HTMLInputElement;
    if (!props.check || !input.files?.length) return;
    upload.id = props.check.id;
    upload.file = input.files[0];
    upload.post(props.action + '/items/' + itemId, { preserveScroll: true, onFinish: () => { input.value = ''; } });
}

function removeAttachment(url: string) {
    if (props.check && window.confirm('Remove this attachment?')) {
        router.delete(url, { data: { id: props.check.id }, preserveScroll: true });
    }
}

function remove() {
    if (props.check && window.confirm('Remove this draft health check?')) {
        router.delete(props.action, { data: { id: props.check.id }, preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Vehicle health check" />
    <DealerLayout>
        <Link :href="back_url" class="text-sm font-semibold text-h2o-800">Back to job #{{ number }}</Link>
        <header class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ check?.name || 'Vehicle health check' }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ registration }} · {{ check?.completed_at ? 'Completed' : 'Draft' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a v-if="pdf_url" :href="pdf_url" class="h2o-button-secondary" target="_blank" rel="noopener">View PDF</a>
                <Link v-if="quote_url" :href="quote_url" class="h2o-button-secondary">{{ quote_created ? 'Open linked quote' : 'Quote advisory and urgent items' }}</Link>
                <Link v-if="settings_url" :href="settings_url" class="h2o-button-secondary">Manage checklists</Link>
            </div>
        </header>

        <form v-if="!check && can_edit" class="mt-5 max-w-lg space-y-3 rounded-lg border bg-white p-5" @submit.prevent="assign.post(action)">
            <label class="block text-sm">Checklist
                <select v-model="assign.health_check_id" class="h2o-field mt-1 w-full" required>
                    <option :value="null">Choose a checklist</option>
                    <option v-for="option in options" :key="option.id" :value="option.id">{{ option.name }}</option>
                </select>
            </label>
            <p v-if="!options.length" class="text-sm text-slate-500">Create a checklist in Manage checklists first.</p>
            <p v-if="assign.errors.health_check_id" class="h2o-error" role="alert">{{ assign.errors.health_check_id }}</p>
            <button type="submit" class="h2o-button-primary" :disabled="!assign.health_check_id || assign.processing">Add health check</button>
        </form>

        <p v-else-if="!check" class="mt-5 text-sm text-slate-500">No checklist has been assigned.</p>

        <form v-else class="mt-5 space-y-4 rounded-lg border bg-white p-5" @submit.prevent="save(false)">
            <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <span class="text-emerald-700">{{ totals.green }} good</span>
                <span class="text-amber-800">{{ totals.amber }} advisory</span>
                <span class="text-red-700">{{ totals.red }} urgent</span>
                <span class="text-slate-500">{{ totals.unchecked }} unchecked</span>
            </p>
            <p v-for="error in form.errors" :key="error" class="h2o-error" role="alert">{{ error }}</p>
            <p v-if="upload.errors.file" class="h2o-error" role="alert">{{ upload.errors.file }}</p>
            <div v-for="(item, index) in check.items" :key="item.itemId" class="border-t border-slate-200 pt-4">
                <div class="grid gap-3 sm:grid-cols-[minmax(10rem,1fr)_10rem_minmax(12rem,2fr)]">
                    <div><p class="text-xs text-slate-500">{{ item.section || 'General' }}</p><p class="font-semibold">{{ item.title }}</p></div>
                    <label v-if="form.items[index]" class="block text-sm">Condition
                        <select v-model="form.items[index].severity" class="h2o-field mt-1 w-full" :disabled="!editing">
                            <option value="">Unchecked</option>
                            <option value="green">Good</option>
                            <option value="amber">Advisory</option>
                            <option value="red">Urgent</option>
                        </select>
                    </label>
                    <label v-if="form.items[index]" class="block text-sm">Notes<textarea v-model="form.items[index].note" :readonly="!editing" rows="2" maxlength="2000" class="h2o-field mt-1 w-full"></textarea></label>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-3 text-sm">
                    <div v-for="(media, fileIndex) in item.media" :key="media.filename" class="inline-flex items-center gap-2">
                        <a :href="media.url" class="font-semibold text-h2o-800 underline">Attachment {{ fileIndex + 1 }}</a>
                        <button v-if="editing" type="button" :disabled="form.isDirty || form.processing || upload.processing" class="text-xs text-red-700 disabled:opacity-50" @click="removeAttachment(media.url)">Remove</button>
                    </div>
                    <label v-if="editing" class="flex flex-wrap items-center gap-2 text-xs">
                        Attach image or video
                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" :disabled="form.isDirty || form.processing || upload.processing" @change="attach($event, item.itemId)">
                    </label>
                </div>
            </div>
            <p v-if="editing && form.isDirty" class="text-xs text-slate-500">Save your changes before adding attachments.</p>
            <div v-if="editing" class="flex flex-wrap gap-2 border-t pt-4">
                <button class="h2o-button-primary" :disabled="form.processing || upload.processing">Save progress</button>
                <button type="button" class="h2o-button-secondary" :disabled="form.processing || upload.processing" @click="save(true)">Complete check</button>
                <button v-if="can_remove" type="button" class="h2o-button-secondary text-red-700" :disabled="form.processing || upload.processing" @click="remove">Remove draft</button>
            </div>
        </form>
    </DealerLayout>
</template>
