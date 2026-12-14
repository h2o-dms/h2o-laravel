<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import EmailMessageEditor from '../../../Components/EmailMessageEditor.vue';
interface Template { id: number; name: string; subject: string; content: string; reply_to: string | null }
const props = defineProps<{ title: string; action: string; can_send: boolean; contact_review_required: boolean; sender: { name: string; address: string }; attachment_url: string | null; defaults: { to: string; reply_to: string; cc: string; subject: string; content: string; request_uuid: string }; templates: Template[]; history: { data: { id: number; to: string; cc: string; subject: string; content: string; status: string; date: string | null; channel: 'email' | 'sms'; sender: string | null; attachment: string | null; attachments: string[] }[]; prev_page_url: string | null; next_page_url: string | null } }>();
const form = useForm({ ...props.defaults, attachments: [] as File[] }); const selected = ref(''); const confirm = ref(false);
const otherErrors = computed(() => Object.entries(form.errors).filter(([key]) => key !== 'content' && !key.startsWith('attachments')).map(([, error]) => error));
const applyTemplate = () => { const template = props.templates.find(t => String(t.id) === selected.value); if (template) { form.subject = template.subject; form.content = template.content; if (template.reply_to) form.reply_to = template.reply_to; } };
const send = () => form.post(props.action, { preserveScroll: true, onSuccess: () => { confirm.value = false; form.reset('content', 'subject', 'attachments'); form.request_uuid = props.defaults.request_uuid; }, onError: () => confirm.value = false });
</script>
<template><Head :title="`Email · ${title}`" /><DealerLayout>
    <h1 class="text-2xl font-bold">Email · {{ title }}</h1><p class="mt-2 text-sm text-slate-500">Compose correspondence and review delivery history.</p>
    <p v-if="contact_review_required" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <strong>Contact review required.</strong> No activity has been recorded in the past three months. Review the customer's details and permissions before contacting them.
    </p>
    <form v-if="can_send" class="mt-6 rounded-lg border bg-white p-5 space-y-4" @submit.prevent="confirm = true">
        <p class="break-words rounded-md bg-slate-50 p-3 text-sm text-slate-700"><strong>From:</strong> {{ sender.name }} &lt;{{ sender.address }}&gt;</p>
        <div class="flex flex-wrap items-end gap-3"><label class="flex-1 text-sm font-semibold">Template<select v-model="selected" class="h2o-field mt-1 w-full"><option value="">Choose a template</option><option v-for="template in templates" :key="template.id" :value="String(template.id)">{{ template.name }}</option></select></label><button type="button" class="h2o-button-secondary" :disabled="!selected" @click="applyTemplate">Apply template</button></div>
        <div class="grid gap-4 md:grid-cols-3"><label class="text-sm font-semibold">Recipient<input v-model="form.to" type="email" required maxlength="255" class="h2o-field mt-1 w-full" /></label><label class="text-sm font-semibold">CC (comma separated)<input v-model="form.cc" class="h2o-field mt-1 w-full" maxlength="2550" /></label><label class="text-sm font-semibold">Reply to<input v-model="form.reply_to" type="email" required maxlength="255" class="h2o-field mt-1 w-full" /></label></div>
        <label class="block text-sm font-semibold">Subject<input v-model="form.subject" required maxlength="255" class="h2o-field mt-1 w-full" /></label>
        <EmailMessageEditor v-model="form.content" v-model:attachments="form.attachments" field="content" :disabled="form.processing" :errors="form.errors" />
        <a v-if="attachment_url" :href="attachment_url" target="_blank" rel="noopener" class="text-sm font-semibold text-h2o-800 underline">Preview attached invoice.pdf</a>
        <p v-for="error in otherErrors" :key="error" class="text-sm text-red-700" role="alert">{{ error }}</p><div><button class="h2o-button-primary" :disabled="form.processing">Review email</button></div>
    </form>
    <section class="mt-6 rounded-lg border bg-white p-5"><h2 class="text-lg font-bold">Correspondence history</h2><p v-if="!history.data.length" class="mt-4 text-sm text-slate-500">No messages recorded.</p><details v-for="entry in history.data" :key="entry.id" class="mt-4 border-t pt-3"><summary class="cursor-pointer text-sm"><strong>{{ entry.channel === 'sms' ? (entry.subject || 'Text message') : entry.subject }}</strong><span v-if="entry.channel === 'sms'"> · SMS<span v-if="entry.sender"> ({{ entry.sender }})</span></span> · {{ entry.to }} · {{ entry.status }} · {{ entry.date ? new Date(entry.date).toLocaleString('en-IE') : '' }}</summary><p v-if="entry.cc" class="mt-2 text-xs">CC: {{ entry.cc }}</p><div class="email-history-content mt-3 break-words text-sm" v-html="entry.content"></div><p v-if="entry.attachment" class="mt-2 text-xs text-slate-500">Attachment: {{ entry.attachment }}</p><ul v-if="entry.attachments.length" class="mt-2 text-xs text-slate-500"><li v-for="(filename, index) in entry.attachments" :key="index">Attachment: {{ filename }}</li></ul></details><nav class="mt-4 flex gap-3"><Link v-if="history.prev_page_url" :href="history.prev_page_url" class="h2o-button-secondary">Previous</Link><Link v-if="history.next_page_url" :href="history.next_page_url" class="h2o-button-secondary">Next</Link></nav></section>
    <ConfirmDialog :open="confirm" title="Send this email?" :description="`Send to ${form.to}${form.cc ? `, CC ${form.cc}` : ''}${attachment_url ? ' with invoice.pdf attached' : ''}${form.attachments.length ? ` and ${form.attachments.length} additional attachment(s)` : ''}.`" confirm-label="Send email" :processing="form.processing" @close="confirm = false" @confirm="send" />
</DealerLayout></template>

<style scoped>
.email-history-content :deep(p) { margin: .5em 0; }
.email-history-content :deep(ul) { list-style: disc; padding-left: 1.5em; }
.email-history-content :deep(ol) { list-style: decimal; padding-left: 1.5em; }
.email-history-content :deep(a) { color: #0e7490; text-decoration: underline; }
.email-history-content :deep(h1), .email-history-content :deep(h2), .email-history-content :deep(h3) { font-size: 1.2em; font-weight: bold; margin: .75em 0; }
.email-history-content :deep(blockquote) { border-left: 3px solid #cbd5e1; padding-left: 1em; }
</style>
