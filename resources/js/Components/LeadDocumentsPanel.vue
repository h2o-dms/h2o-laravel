<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, FileText, Trash2, Upload } from '@lucide/vue';
import { ref } from 'vue';

export interface LeadDocumentItem {
    id: number;
    name: string;
    mime: string | null;
    size: number | null;
    created_at: string | null;
    created_by: string | null;
    download_url: string;
    delete_url: string | null;
}

const props = defineProps<{
    documents: LeadDocumentItem[];
    uploadUrl: string | null;
    timezone: string;
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const form = useForm<{ documents: File[] }>({ documents: [] });

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: props.timezone,
    }).format(new Date(value))
    : '-';

const formatSize = (value: number | null): string => {
    if (!value) {
        return '';
    }

    if (value < 1024 * 1024) {
        return `${Math.max(1, Math.round(value / 1024))} KB`;
    }

    return `${(value / 1024 / 1024).toFixed(1)} MB`;
};

const selectFiles = (event: Event): void => {
    form.documents = Array.from((event.target as HTMLInputElement).files ?? []);
};

const upload = (): void => {
    if (!props.uploadUrl || !form.documents.length) {
        return;
    }

    form.post(props.uploadUrl, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
};

const remove = (document: LeadDocumentItem): void => {
    if (!document.delete_url || !window.confirm(`Remove ${document.name}?`)) {
        return;
    }

    router.delete(document.delete_url, { preserveScroll: true });
};
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><FileText :size="19" /></div>
                <div>
                    <h2 class="font-bold text-slate-900">Documents</h2>
                    <p class="mt-0.5 text-sm text-slate-500">Files attached to this lead.</p>
                </div>
            </div>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">{{ documents.length }}</span>
        </div>

        <form v-if="uploadUrl" class="border-b border-slate-200 p-5" @submit.prevent="upload">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <input ref="fileInput" type="file" multiple class="h2o-field min-w-0 flex-1 py-2" @change="selectFiles">
                <button type="submit" class="h2o-button-primary shrink-0" :disabled="form.processing || !form.documents.length">
                    <Upload :size="17" /> Upload
                </button>
            </div>
            <p v-if="form.errors.documents" class="mt-2 text-sm text-red-700">{{ form.errors.documents }}</p>
            <p v-else-if="form.documents.length" class="mt-2 text-xs text-slate-500">
                {{ form.documents.length }} file{{ form.documents.length === 1 ? '' : 's' }} selected
            </p>
        </form>

        <div v-if="documents.length" class="divide-y divide-slate-100">
            <article v-for="document in documents" :key="document.id" class="flex items-center gap-3 px-5 py-4">
                <FileText :size="20" class="shrink-0 text-slate-400" />
                <div class="min-w-0 flex-1">
                    <a :href="document.download_url" class="block truncate text-sm font-bold text-h2o-800 hover:underline">{{ document.name }}</a>
                    <div class="mt-1 flex flex-wrap gap-x-2 text-xs text-slate-500">
                        <span>{{ formatDate(document.created_at) }}</span>
                        <span v-if="document.created_by">by {{ document.created_by }}</span>
                        <span v-if="document.size">{{ formatSize(document.size) }}</span>
                    </div>
                </div>
                <a :href="document.download_url" class="grid size-9 place-items-center rounded-md text-slate-500 hover:bg-h2o-50 hover:text-h2o-800" title="Download document" aria-label="Download document">
                    <Download :size="18" />
                </a>
                <button v-if="document.delete_url" type="button" class="grid size-9 place-items-center rounded-md text-slate-400 hover:bg-red-50 hover:text-red-700" title="Remove document" aria-label="Remove document" @click="remove(document)">
                    <Trash2 :size="18" />
                </button>
            </article>
        </div>
        <div v-else class="px-5 py-10 text-center text-sm text-slate-500">No documents attached yet.</div>
    </section>
</template>
