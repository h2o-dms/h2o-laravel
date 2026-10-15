<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { Download, FileText, Paperclip, Trash2, Upload } from '@lucide/vue';

export interface JobCardDocument {
    id: number;
    name: string;
    mime: string | null;
    size: number | null;
    created_at: string | null;
    created_by: string | null;
    download_url: string;
    delete_url: string;
}

const props = defineProps<{
    documents: JobCardDocument[];
    uploadUrl: string | null;
}>();
const upload = useForm<{ name: string; file: File | null }>({ name: '', file: null });
const selectFile = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    upload.file = input.files?.[0] || null;
    upload.clearErrors('file');
    if (upload.file && upload.file.size > 40 * 1024 * 1024) {
        upload.setError('file', 'The document is too large. Choose a file up to 40 MB.');
        upload.file = null;
        input.value = '';
        return;
    }
    if (!upload.name && upload.file) upload.name = upload.file.name;
};
const submit = (): void => {
    if (!props.uploadUrl || !upload.file) return;
    upload.post(props.uploadUrl, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => upload.reset(),
    });
};
const fileSize = (bytes: number | null): string => {
    if (!bytes) return '';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
};
const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : '';
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center gap-2 border-b border-slate-200 px-5 py-4">
            <Paperclip :size="18" class="text-h2o-800" />
            <div>
                <h2 class="font-bold">Documents</h2>
                <p class="text-xs text-slate-500">Workshop files and supporting documents, up to 40 MB each.</p>
            </div>
        </div>
        <div v-if="documents.length" class="divide-y divide-slate-100">
            <div v-for="document in documents" :key="document.id" class="flex items-center gap-3 px-5 py-3">
                <FileText :size="18" class="shrink-0 text-slate-400" />
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-semibold text-slate-800">{{ document.name }}</div>
                    <div class="text-xs text-slate-500">
                        {{ [fileSize(document.size), document.created_by, formatDate(document.created_at)].filter(Boolean).join(' · ') }}
                    </div>
                </div>
                <a :href="document.download_url" class="grid size-9 place-items-center rounded-md text-h2o-800 hover:bg-h2o-50" title="Download document">
                    <Download :size="17" />
                </a>
                <Link v-if="uploadUrl" :href="document.delete_url" method="delete" as="button" preserve-scroll class="grid size-9 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Remove document">
                    <Trash2 :size="17" />
                </Link>
            </div>
        </div>
        <div v-else class="px-5 py-7 text-center text-sm text-slate-500">No documents attached.</div>
        <form v-if="uploadUrl" class="grid gap-3 border-t border-slate-200 bg-slate-50 p-4 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="submit">
            <div>
                <input v-model="upload.name" required maxlength="255" placeholder="Document name" class="h2o-field w-full">
                <div v-if="upload.errors.name" class="h2o-error mt-1">{{ upload.errors.name }}</div>
            </div>
            <div>
                <input required type="file" class="h2o-field w-full bg-white text-sm" @change="selectFile">
                <div v-if="upload.errors.file" class="h2o-error mt-1">{{ upload.errors.file }}</div>
            </div>
            <button type="submit" class="h2o-button-secondary self-start" :disabled="upload.processing">
                <Upload :size="17" /> {{ upload.processing ? 'Uploading...' : 'Upload' }}
            </button>
        </form>
    </section>
</template>
