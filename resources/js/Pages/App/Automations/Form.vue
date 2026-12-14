<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Trash2, TriangleAlert, X } from '@lucide/vue';
import { computed } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

type Option = { value: string; label: string };
type RuleDefinition = { title: string; type: 'number' | 'select'; operators: string[]; values: Option[] };
type ActionDefinition = { senders?: { label: string; value: string }[]; title: string; values: Option[]; hasTiming: boolean };
type RuleRow = { title: string; option: string; value: string; condition: 'and' | 'or' };
type ActionRow = { sender?: string; title: string; value: string; timing?: string };
type RunRow = { id: number; trigger: string; subject_type: string; subject_id: number; matched: boolean; status: string; error: string | null; created_at: string };
interface AutomationData { id: number; title: string; section: string; status: string; rules: RuleRow[]; actions: ActionRow[]; unmapped_rules: string[]; unmapped_actions: string[]; delete_url: string }
interface Props extends AppPageProps { mode: 'create' | 'edit'; automation: AutomationData | null; selected_section: string; sections: Option[]; rule_definitions: RuleDefinition[]; action_definitions: ActionDefinition[]; recent_runs: RunRow[]; action: string }
const page = usePage<Props>();
const form = useForm({
    title: page.props.automation?.title || '',
    section: page.props.selected_section,
    status: page.props.automation?.status || 'inactive',
    rules: (page.props.automation?.rules || []).map((rule) => ({ ...rule, value: String(rule.value ?? '') })),
    actions: (page.props.automation?.actions || []).map((action) => ({ ...action, value: String(action.value ?? ''), timing: action.timing || '' })),
});
const ruleDefinition = (title: string): RuleDefinition | undefined => page.props.rule_definitions.find((item) => item.title === title);
const actionDefinition = (title: string): ActionDefinition | undefined => page.props.action_definitions.find((item) => item.title === title);
const hasLegacyItems = computed(() => Boolean(page.props.automation?.unmapped_rules.length || page.props.automation?.unmapped_actions.length));
const addRule = (): void => {
    const definition = page.props.rule_definitions[0];
    if (definition) form.rules.push({ title: definition.title, option: definition.operators[0], value: definition.values[0]?.value || '', condition: 'and' });
};
const addAction = (): void => {
    const definition = page.props.action_definitions[0];
    if (definition) form.actions.push({ title: definition.title, value: definition.values[0]?.value || '', timing: '' });
};
const ruleChanged = (rule: RuleRow): void => {
    const definition = ruleDefinition(rule.title);
    if (!definition) return;
    rule.option = definition.operators[0];
    rule.value = definition.values[0]?.value || '';
};
const actionChanged = (action: ActionRow): void => {
    const definition = actionDefinition(action.title);
    action.value = definition?.values[0]?.value || '';
    action.timing = '';
    action.sender = definition?.senders?.[0]?.value ?? '';
};
const sectionChanged = (): void => {
    if (page.props.mode === 'create') router.get('/app/manage/automations/create', { section: form.section });
};
const submit = (): void => page.props.mode === 'create' ? form.post(page.props.action) : form.put(page.props.action);
const remove = (): void => {
    if (page.props.automation && window.confirm('Delete this automation and stop future runs?')) router.delete(page.props.automation.delete_url);
};
const dateTime = (value: string): string => new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
</script>

<template>
    <Head :title="page.props.mode === 'create' ? 'New Automation' : `Edit ${form.title}`" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Workflow control</p><h1 class="mt-1 text-2xl font-bold text-slate-950">{{ page.props.mode === 'create' ? 'New automation' : 'Edit automation' }}</h1></div><Link href="/app/manage/automations" class="h2o-button-secondary"><X :size="17" /> Cancel</Link></div>
        <form class="mt-5 space-y-5" @submit.prevent="submit">
            <div v-if="hasLegacyItems" class="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"><TriangleAlert :size="19" class="mt-0.5 shrink-0" /><div><p class="font-bold">Imported definition needs review</p><p class="mt-1">Unknown items are preserved unchanged when saving and never execute silently.</p><p v-if="page.props.automation?.unmapped_rules.length" class="mt-1 text-xs">Rules: {{ page.props.automation.unmapped_rules.join(', ') }}</p><p v-if="page.props.automation?.unmapped_actions.length" class="mt-1 text-xs">Actions: {{ page.props.automation.unmapped_actions.join(', ') }}</p></div></div>
            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3"><label class="grid gap-1 text-sm font-semibold text-slate-700 md:col-span-2">Title<input v-model="form.title" class="h2o-field" required /><small class="text-red-600">{{ form.errors.title }}</small></label><label class="grid gap-1 text-sm font-semibold text-slate-700">Status<select v-model="form.status" class="h2o-field"><option value="inactive">Inactive</option><option value="active">Active</option></select></label><label class="grid gap-1 text-sm font-semibold text-slate-700">Section<select v-model="form.section" class="h2o-field" :disabled="page.props.mode === 'edit'" @change="sectionChanged"><option v-for="section in page.props.sections" :key="section.value" :value="section.value">{{ section.label }}</option></select><small class="text-red-600">{{ form.errors.section }}</small></label></section>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-950">Rules</h2><p class="mt-1 text-sm text-slate-500">Rules are evaluated in order. With no rules, every matching event is accepted.</p></div><button type="button" class="h2o-button-secondary" @click="addRule"><Plus :size="17" /> Add rule</button></div><div class="mt-4 space-y-3"><div v-for="(rule, index) in form.rules" :key="index" class="grid gap-2 rounded-md border border-slate-200 bg-slate-50 p-3 md:grid-cols-[6rem_1.4fr_10rem_1.5fr_auto]"><select v-model="rule.condition" class="h2o-field" :disabled="index === 0"><option value="and">AND</option><option value="or">OR</option></select><select v-model="rule.title" class="h2o-field" @change="ruleChanged(rule)"><option v-for="definition in page.props.rule_definitions" :key="definition.title" :value="definition.title">{{ definition.title }}</option></select><select v-model="rule.option" class="h2o-field"><option v-for="operator in ruleDefinition(rule.title)?.operators || []" :key="operator" :value="operator">{{ operator }}</option></select><select v-if="ruleDefinition(rule.title)?.type === 'select'" v-model="rule.value" class="h2o-field"><option v-for="option in ruleDefinition(rule.title)?.values || []" :key="option.value" :value="option.value">{{ option.label }}</option></select><input v-else v-model="rule.value" class="h2o-field" type="number" step="0.01" /><button type="button" class="grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Remove rule" @click="form.rules.splice(index, 1)"><Trash2 :size="17" /></button></div><p v-if="!form.rules.length" class="rounded-md border border-dashed border-slate-300 py-7 text-center text-sm text-slate-500">No rules configured.</p></div><small class="mt-2 block text-red-600">{{ form.errors.rules }}</small></section>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-950">Actions</h2><p class="mt-1 text-sm text-slate-500">Actions run only after all rule logic has been evaluated.</p></div><button type="button" class="h2o-button-secondary" @click="addAction"><Plus :size="17" /> Add action</button></div><div class="mt-4 space-y-3"><div v-for="(actionRow, index) in form.actions" :key="index" class="grid gap-2 rounded-md border border-slate-200 bg-slate-50 p-3 md:grid-cols-[1fr_2fr_1fr_auto]"><select v-model="actionRow.title" class="h2o-field" @change="actionChanged(actionRow)"><option v-for="definition in page.props.action_definitions" :key="definition.title" :value="definition.title">{{ definition.title }}</option></select><select v-model="actionRow.value" class="h2o-field"><option v-for="option in actionDefinition(actionRow.title)?.values || []" :key="option.value" :value="option.value">{{ option.label }}</option></select><select v-if="actionDefinition(actionRow.title)?.hasTiming" v-model="actionRow.timing" class="h2o-field"><option value="immediately">Immediately upon booking</option><option value="">Event time</option><option value="morning of">Morning of event</option><option value="day before">1 day before at 09:00</option><option value="2 days before">2 days before at 09:00</option><option value="1 week before">1 week before at 09:00</option></select><span v-else /><button type="button" class="grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Remove action" @click="form.actions.splice(index, 1)"><Trash2 :size="17" /></button><label v-if="actionDefinition(actionRow.title)?.senders" class="block text-sm">Sender ID<select v-model="actionRow.sender" class="h2o-field mt-1 w-full"><option value="">Select a sender</option><option v-for="sender in actionDefinition(actionRow.title)?.senders" :key="sender.value" :value="sender.value">{{ sender.label }}</option></select></label></div><p v-if="!form.actions.length" class="rounded-md border border-dashed border-slate-300 py-7 text-center text-sm text-slate-500">No actions configured. Active automations require at least one.</p></div><small class="mt-2 block text-red-600">{{ form.errors.actions }}</small></section>

            <div class="flex flex-wrap items-center justify-between gap-3"><button v-if="page.props.automation" type="button" class="h2o-button-secondary border-red-200 text-red-700 hover:bg-red-50" @click="remove"><Trash2 :size="17" /> Delete automation</button><span v-else /><button type="submit" class="h2o-button-primary" :disabled="form.processing">{{ form.processing ? 'Saving...' : 'Save automation' }}</button></div>
        </form>

        <section v-if="page.props.recent_runs.length" class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-950">Recent runs</h2><p class="mt-1 text-sm text-slate-500">The execution log is retained even when a rule does not match.</p></div><div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Time</th><th class="px-4 py-3">Trigger</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Matched</th><th class="px-5 py-3">Result</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="run in page.props.recent_runs" :key="run.id"><td class="px-5 py-3 text-slate-600">{{ dateTime(run.created_at) }}</td><td class="px-4 py-3 text-slate-700">{{ run.trigger }}</td><td class="px-4 py-3 text-slate-600">{{ run.subject_type }} #{{ run.subject_id }}</td><td class="px-4 py-3">{{ run.matched ? 'Yes' : 'No' }}</td><td class="px-5 py-3"><span class="font-semibold capitalize" :class="run.status === 'failed' ? 'text-red-700' : 'text-slate-700'">{{ run.status }}</span><small v-if="run.error" class="block max-w-lg text-red-600">{{ run.error }}</small></td></tr></tbody></table></div></section>
    </DealerLayout>
</template>
