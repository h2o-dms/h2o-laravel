<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { LockKeyhole, Mail, Save } from '@lucide/vue';
import EmailMessageEditor from '../../../Components/EmailMessageEditor.vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
interface MailSettings { enabled: boolean; mailer: string; host: string | null; port: number; scheme: string | null; username: string | null; has_password: boolean; from_name: string; from_address: string; updated_at: string | null }
const props = defineProps<{
    mail_settings: MailSettings;
    action: string;
    dealer_welcome_template: { subject: string; body: string };
    dealer_welcome_action: string;
    dealer_welcome_preview: string;
}>();
const form = useForm({ enabled: props.mail_settings.enabled, mailer: props.mail_settings.mailer, host: props.mail_settings.host ?? '', port: props.mail_settings.port, scheme: props.mail_settings.scheme ?? 'smtp', username: props.mail_settings.username ?? '', password: '', from_name: props.mail_settings.from_name, from_address: props.mail_settings.from_address });
const submit = (): void => form.put(props.action, { preserveScroll: true, onSuccess: () => form.reset('password') });
const welcome = useForm({ ...props.dealer_welcome_template });
const saveWelcome = (): void => welcome.put(props.dealer_welcome_action, {
    preserveScroll: true,
    onSuccess: () => {
        welcome.subject = props.dealer_welcome_template.subject;
        welcome.body = props.dealer_welcome_template.body;
        welcome.defaults();
    },
});
</script>
<template>
    <Head title="Central Email" /><BackofficeLayout>
        <div><p class="text-xs font-bold uppercase text-h2o-700">Backoffice</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Central Email</h1><p class="mt-2 max-w-3xl text-sm text-slate-600">All dealers send through this account. Dealer-specific names and reply addresses are configured on each dealer.</p></div>
        <form class="mt-6 max-w-4xl space-y-5" @submit.prevent="submit"><section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><Mail :size="19" class="text-h2o-800" /><h2 class="font-bold text-slate-900">Sender</h2></div><div class="grid gap-5 p-5 sm:grid-cols-2"><label class="flex items-center gap-3 sm:col-span-2"><input v-model="form.enabled" type="checkbox" class="rounded border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-800">Use central database email configuration</span></label><div><label class="h2o-label">From name *</label><input v-model="form.from_name" class="h2o-field mt-1 w-full"><span v-if="form.errors.from_name" class="h2o-error">{{ form.errors.from_name }}</span></div><div><label class="h2o-label">From address *</label><input v-model="form.from_address" type="email" class="h2o-field mt-1 w-full"><span v-if="form.errors.from_address" class="h2o-error">{{ form.errors.from_address }}</span></div></div></section>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><LockKeyhole :size="19" class="text-h2o-800" /><div><h2 class="font-bold text-slate-900">SMTP transport</h2><p class="mt-0.5 text-xs text-slate-500">The password is encrypted using the application key.</p></div></div><div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4"><div class="sm:col-span-2"><label class="h2o-label">Host *</label><input v-model="form.host" class="h2o-field mt-1 w-full" :disabled="!form.enabled"><span v-if="form.errors.host" class="h2o-error">{{ form.errors.host }}</span></div><div><label class="h2o-label">Port *</label><input v-model.number="form.port" type="number" class="h2o-field mt-1 w-full" :disabled="!form.enabled"></div><div><label class="h2o-label">Scheme</label><select v-model="form.scheme" class="h2o-field mt-1 w-full" :disabled="!form.enabled"><option value="smtp">SMTP</option><option value="smtps">SMTPS</option></select></div><div class="sm:col-span-2"><label class="h2o-label">Username</label><input v-model="form.username" class="h2o-field mt-1 w-full" :disabled="!form.enabled"></div><div class="sm:col-span-2"><label class="h2o-label">Password</label><input v-model="form.password" type="password" class="h2o-field mt-1 w-full" :placeholder="mail_settings.has_password ? 'Leave blank to keep existing password' : 'SMTP password'" :disabled="!form.enabled"></div></div></section>
            <div class="flex items-center justify-between gap-3"><div class="text-xs text-slate-500">{{ mail_settings.updated_at ? `Last updated ${new Date(mail_settings.updated_at).toLocaleString('en-IE')}` : 'Not configured yet' }}</div><button class="h2o-button-primary" :disabled="form.processing"><Save :size="17" /> {{ form.processing ? 'Saving...' : 'Save email settings' }}</button></div>
        </form>

        <section id="dealer-welcome-email" class="mt-8 max-w-4xl scroll-mt-6 rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold text-slate-900">Dealer welcome email</h2>
                <a :href="dealer_welcome_preview" target="_blank" rel="noopener noreferrer" class="h2o-button-secondary">Preview saved email</a>
            </div>
            <form class="space-y-4 p-5" @submit.prevent="saveWelcome">
                <p class="text-sm text-slate-600">
                    Sent to the first administrator when a dealer is created. H2O adds the login email, temporary password and sign-in link automatically.
                </p>
                <div>
                    <label for="welcome-subject" class="h2o-label">Subject</label>
                    <input id="welcome-subject" v-model="welcome.subject" required maxlength="255" class="h2o-field mt-1 w-full">
                    <p v-if="welcome.errors.subject" class="h2o-error" role="alert">{{ welcome.errors.subject }}</p>
                </div>
                <p class="text-sm text-slate-600">Use <code>[ADMIN NAME]</code> and <code>[DEALER]</code> in the subject or message.</p>
                <EmailMessageEditor v-model="welcome.body" field="body" :allow-attachments="false" :disabled="welcome.processing" :errors="welcome.errors" />
                <button class="h2o-button-primary" :disabled="welcome.processing">
                    <Save :size="17" /> {{ welcome.processing ? 'Saving...' : 'Save welcome email' }}
                </button>
            </form>
        </section>
    </BackofficeLayout>
</template>
