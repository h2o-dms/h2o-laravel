<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, CalendarClock, Check, Link2, Mail, Pencil, Plus, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';
import type { AppPageProps } from '../../../types/page';

interface UserOption { id: number; name: string }
interface Reminder {
    id: number; title: string; notes: string | null; status: 'active' | 'completed' | 'archived';
    due_at: string | null; due_at_local: string | null; email_notifications: boolean;
    linked_object_type: string | null; linked_object_id: number | null; linked_object_label: string | null;
    creator: UserOption; assigned_users: UserOption[]; can_edit: boolean; can_complete: boolean; can_archive: boolean;
}
interface LinkedMatch { id: number; label: string }

const props = defineProps<{ reminders: Reminder[]; users: UserOption[] }>();
const page = usePage<AppPageProps>();
const tab = ref<'assigned' | 'created' | 'completed'>('assigned');
const dialogOpen = ref(false);
const editingId = ref<number | null>(null);
const currentUserId = computed(() => page.props.auth.user?.id ?? 0);
const linkedSearch = ref('');
const linkedMatches = ref<LinkedMatch[]>([]);
const loadingMatches = ref(false);

const form = useForm({
    title: '', notes: '', user_ids: [] as number[], linked_object_type: '', linked_object_id: null as number | null,
    linked_object_label: '', due_at: '', email_notifications: false,
});

const visibleReminders = computed(() => props.reminders.filter((reminder) => {
    if (tab.value === 'completed') return reminder.status !== 'active';
    if (reminder.status !== 'active') return false;
    if (tab.value === 'created') return reminder.can_edit;
    return reminder.assigned_users.some((user) => user.id === currentUserId.value);
}));

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    linkedSearch.value = '';
    linkedMatches.value = [];
};
const openCreate = (): void => { resetForm(); dialogOpen.value = true; };
const openEdit = (reminder: Reminder): void => {
    editingId.value = reminder.id;
    Object.assign(form, {
        title: reminder.title, notes: reminder.notes ?? '', user_ids: reminder.assigned_users.map((user) => user.id),
        linked_object_type: reminder.linked_object_type ?? '', linked_object_id: reminder.linked_object_id,
        linked_object_label: reminder.linked_object_label ?? '', due_at: reminder.due_at_local ?? '',
        email_notifications: reminder.email_notifications,
    });
    linkedSearch.value = reminder.linked_object_label ?? '';
    dialogOpen.value = true;
};
const submit = (): void => {
    const options = { preserveScroll: true, onSuccess: () => { dialogOpen.value = false; resetForm(); } };
    if (editingId.value) form.put(`/app/reminders/${editingId.value}`, options);
    else form.post('/app/reminders', options);
};
const complete = (reminder: Reminder): void => router.patch(`/app/reminders/${reminder.id}/complete`, {}, { preserveScroll: true });
const archive = (reminder: Reminder): void => router.patch(`/app/reminders/${reminder.id}/archive`, {}, { preserveScroll: true });
const formatDate = (value: string | null): string => value ? new Date(value).toLocaleString('en-IE', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Dublin' }) : 'No due date';
const isOverdue = (reminder: Reminder): boolean => reminder.status === 'active' && !!reminder.due_at && new Date(reminder.due_at) < new Date();

let matchTimer: number | undefined;
watch([() => form.linked_object_type, linkedSearch], () => {
    window.clearTimeout(matchTimer);
    form.linked_object_id = null;
    form.linked_object_label = '';
    linkedMatches.value = [];
    if (!form.linked_object_type) return;
    matchTimer = window.setTimeout(async () => {
        loadingMatches.value = true;
        const result = await http<{ data: LinkedMatch[] }>(`/app/reminders/linked-matches?type=${encodeURIComponent(form.linked_object_type)}&search=${encodeURIComponent(linkedSearch.value)}`);
        linkedMatches.value = result.data;
        loadingMatches.value = false;
    }, 250);
});
const selectLinked = (match: LinkedMatch): void => {
    form.linked_object_id = match.id;
    form.linked_object_label = match.label;
    linkedSearch.value = match.label;
    linkedMatches.value = [];
};
</script>

<template>
    <Head title="Reminders" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Workspace</div><h1 class="text-2xl font-bold text-slate-950">Reminders</h1><p class="mt-1 text-sm text-slate-500">Personal and team follow-ups linked to operational records.</p></div>
            <button type="button" class="h2o-button-primary" @click="openCreate"><Plus :size="18" /> New reminder</button>
        </div>

        <div class="mt-6 flex flex-wrap gap-2 border-b border-slate-200">
            <button v-for="option in [{ id: 'assigned', label: 'Assigned to me' }, { id: 'created', label: 'Created by me' }, { id: 'completed', label: 'Completed & archived' }]" :key="option.id" type="button" class="border-b-2 px-4 py-3 text-sm font-bold" :class="tab === option.id ? 'border-h2o-800 text-h2o-900' : 'border-transparent text-slate-500'" @click="tab = option.id as typeof tab">{{ option.label }}</button>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div v-if="!visibleReminders.length" class="px-5 py-16 text-center"><CalendarClock class="mx-auto text-slate-300" :size="38" /><div class="mt-3 font-bold text-slate-700">No reminders in this view</div></div>
            <div v-else class="divide-y divide-slate-100">
                <article v-for="reminder in visibleReminders" :key="reminder.id" class="flex flex-wrap items-start gap-4 px-4 py-4 sm:px-5">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md" :class="isOverdue(reminder) ? 'bg-red-50 text-red-700' : 'bg-h2o-50 text-h2o-900'"><CalendarClock :size="20" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><h2 class="font-bold text-slate-900">{{ reminder.title }}</h2><span v-if="isOverdue(reminder)" class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-bold text-red-700">Overdue</span><span v-else-if="reminder.status !== 'active'" class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-600">{{ reminder.status }}</span></div>
                        <p v-if="reminder.notes" class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ reminder.notes }}</p>
                        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500"><span>{{ formatDate(reminder.due_at) }}</span><span>By {{ reminder.creator.name }}</span><span>For {{ reminder.assigned_users.map((user) => user.name).join(', ') }}</span><span v-if="reminder.linked_object_label" class="flex items-center gap-1"><Link2 :size="13" /> {{ reminder.linked_object_label }}</span><span v-if="reminder.email_notifications" class="flex items-center gap-1"><Mail :size="13" /> Email enabled</span></div>
                    </div>
                    <div class="flex gap-2"><button v-if="reminder.can_complete" type="button" class="h2o-button-secondary px-3" title="Complete" @click="complete(reminder)"><Check :size="17" /></button><button v-if="reminder.can_edit" type="button" class="h2o-button-secondary px-3" title="Edit" @click="openEdit(reminder)"><Pencil :size="17" /></button><button v-if="reminder.can_archive" type="button" class="h2o-button-secondary px-3" title="Archive" @click="archive(reminder)"><Archive :size="17" /></button></div>
                </article>
            </div>
        </section>

        <div v-if="dialogOpen" class="fixed inset-0 z-[70] grid place-items-center overflow-y-auto bg-slate-950/50 p-4" @click.self="dialogOpen = false">
            <form class="my-6 w-full max-w-2xl rounded-lg bg-white shadow-2xl" @submit.prevent="submit">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div class="text-lg font-bold text-slate-950">{{ editingId ? 'Edit reminder' : 'New reminder' }}</div><button type="button" class="grid size-9 place-items-center rounded-md text-slate-500 hover:bg-slate-100" @click="dialogOpen = false"><X :size="20" /></button></div>
                <div class="grid gap-4 p-5 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span class="h2o-label">Title</span><input v-model="form.title" class="h2o-field mt-1 w-full" maxlength="100" required><span v-if="form.errors.title" class="mt-1 block text-xs text-red-600">{{ form.errors.title }}</span></label>
                    <label class="sm:col-span-2"><span class="h2o-label">Notes</span><textarea v-model="form.notes" class="h2o-field mt-1 min-h-24 w-full" /></label>
                    <label><span class="h2o-label">Due date and time</span><input v-model="form.due_at" type="datetime-local" class="h2o-field mt-1 w-full"></label>
                    <label><span class="h2o-label">Assigned users</span><select v-model="form.user_ids" multiple class="h2o-field mt-1 min-h-28 w-full" required><option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option></select><span v-if="form.errors.user_ids" class="mt-1 block text-xs text-red-600">{{ form.errors.user_ids }}</span></label>
                    <label><span class="h2o-label">Linked record type</span><select v-model="form.linked_object_type" class="h2o-field mt-1 w-full"><option value="">None</option><option value="vehicle">Vehicle</option><option value="sale">Sale</option><option value="jobcard">Job card</option><option value="contact">Contact</option><option value="lead">Lead</option></select></label>
                    <div class="relative"><label><span class="h2o-label">Find linked record</span><div class="relative mt-1"><Search class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17" /><input v-model="linkedSearch" :disabled="!form.linked_object_type" class="h2o-field w-full pl-9" placeholder="Search"></div></label><div v-if="linkedMatches.length" class="absolute z-10 mt-1 max-h-48 w-full overflow-y-auto rounded-md border border-slate-200 bg-white shadow-lg"><button v-for="match in linkedMatches" :key="match.id" type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-h2o-50" @click="selectLinked(match)">{{ match.label }}</button></div><div v-else-if="loadingMatches" class="mt-1 text-xs text-slate-500">Searching...</div></div>
                    <label class="flex items-center gap-3 sm:col-span-2"><input v-model="form.email_notifications" type="checkbox" class="size-4 rounded border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-700">Email assignees when this reminder is created or becomes due</span></label>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4"><button type="button" class="h2o-button-secondary" @click="dialogOpen = false">Cancel</button><button type="submit" class="h2o-button-primary" :disabled="form.processing">{{ editingId ? 'Save changes' : 'Create reminder' }}</button></div>
            </form>
        </div>
    </DealerLayout>
</template>
