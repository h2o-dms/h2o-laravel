<script setup lang="ts">
import Quill from 'quill';
import 'quill/dist/quill.snow.css';
import { Paperclip, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const message = defineModel<string>({ required: true });
const attachments = defineModel<File[]>('attachments', { default: () => [] });
const props = withDefaults(defineProps<{ disabled?: boolean; errors?: Record<string, string | undefined>; field?: string; allowAttachments?: boolean }>(), { disabled: false, field: 'message', allowAttachments: true });
const id = useId();
const container = ref<HTMLElement | null>(null);
const fileError = ref('');
const errors = computed(() => Object.entries(props.errors ?? {}).filter(([key]) => key === props.field || key.startsWith('attachments')).map(([, error]) => error));
const accept = '.pdf,.jpg,.jpeg,.png,.gif,.webp,.txt,.csv,.xls,.xlsx,.doc,.docx,.zip';
let editor: Quill | undefined;
let lastValue = '';

function setContent(value: string): void {
    if (!editor || value === lastValue) return;
    lastValue = value;
    if (value.includes('<')) editor.setContents(editor.clipboard.convert({ html: value }), 'silent');
    else editor.setText(value, 'silent');
}

function updateMessage(): void {
    if (!editor) return;
    lastValue = editor.getText().trim() ? editor.getSemanticHTML() : '';
    message.value = lastValue;
}

onMounted(() => {
    if (!container.value) return;
    editor = new Quill(container.value, {
        theme: 'snow', readOnly: props.disabled, placeholder: 'Write your message...', bounds: container.value.parentElement,
        formats: ['header', 'bold', 'italic', 'underline', 'strike', 'list', 'link', 'blockquote'],
        modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }], ['link', 'blockquote'], ['clean']] },
    });
    editor.root.setAttribute('role', 'textbox');
    editor.root.setAttribute('aria-multiline', 'true');
    editor.root.setAttribute('aria-labelledby', `${id}-label`);
    container.value.parentElement?.querySelectorAll<HTMLButtonElement>('.ql-toolbar button').forEach(button => {
        const name = button.className.replace('ql-', '');
        const label = name === 'list' ? `${button.value} list` : name === 'clean' ? 'Clear formatting' : name;
        button.setAttribute('aria-label', label); button.title = label;
    });
    setContent(message.value);
    editor.on('text-change', updateMessage);
});
watch(message, value => setContent(value));
watch(() => props.disabled, value => editor?.enable(!value));
onBeforeUnmount(() => { editor?.off('text-change', updateMessage); editor = undefined; });

function addFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = [...attachments.value, ...Array.from(input.files ?? [])];
    input.value = '';
    fileError.value = '';
    if (files.length > 10) { fileError.value = 'Choose up to 10 attachments.'; return; }
    if (files.reduce((total, file) => total + file.size, 0) > 10 * 1024 * 1024) { fileError.value = 'Attachments must not exceed 10 MB in total.'; return; }
    if (files.some(file => !accept.split(',').some(extension => file.name.toLowerCase().endsWith(extension)))) { fileError.value = 'Choose a PDF, image, document, spreadsheet, text file or ZIP archive.'; return; }
    attachments.value = files;
}
</script>

<template>
    <div class="email-message-editor min-w-0">
        <div :id="`${id}-label`" class="h2o-label mb-1">Message</div>
        <div class="overflow-hidden rounded-md border border-slate-300 bg-white" :class="{ 'opacity-70': disabled }"><div ref="container" /></div>
        <div v-if="allowAttachments" class="mt-3 flex flex-wrap items-center gap-3">
            <label class="h2o-button-secondary cursor-pointer focus-within:outline-2 focus-within:outline-h2o-700" :class="{ 'pointer-events-none opacity-60': disabled }"><Paperclip :size="16" /> Add attachments<input type="file" multiple :accept="accept" :disabled="disabled" class="sr-only" @change="addFiles"></label>
            <span class="text-xs text-slate-500">Up to 10 files, 10 MB total. PDF, images, Word, Excel, CSV, text and ZIP.</span>
        </div>
        <ul v-if="allowAttachments && attachments.length" class="mt-3 space-y-2" aria-label="Selected attachments">
            <li v-for="(file, index) in attachments" :key="index" class="flex items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm"><Paperclip :size="15" class="shrink-0 text-slate-500" /><span class="min-w-0 flex-1 break-all">{{ file.name }} <small class="text-slate-500">({{ Math.max(1, Math.ceil(file.size / 1024)) }} KB)</small></span><button type="button" :disabled="disabled" :aria-label="`Remove ${file.name}`" class="grid size-8 shrink-0 place-items-center rounded hover:bg-slate-200" @click="attachments = attachments.filter((_, position) => position !== index); fileError = ''"><X :size="16" /></button></li>
        </ul>
        <p v-if="fileError" role="alert" class="h2o-error mt-2">{{ fileError }}</p>
        <p v-for="error in errors" :key="error" role="alert" class="h2o-error mt-2">{{ error }}</p>
    </div>
</template>

<style scoped>
.email-message-editor :deep(.ql-toolbar.ql-snow), .email-message-editor :deep(.ql-container.ql-snow) { border: 0; font-family: inherit; }
.email-message-editor :deep(.ql-toolbar.ql-snow) { border-bottom: 1px solid #cbd5e1; background: #f8fafc; }
.email-message-editor :deep(.ql-editor) { min-height: 180px; max-height: 400px; font-size: 14px; line-height: 1.6; }
.email-message-editor :deep(.ql-editor:focus) { outline: 2px solid #0e7490; outline-offset: -2px; }
</style>
