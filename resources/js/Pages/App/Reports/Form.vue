<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, Trash2, TriangleAlert, X } from '@lucide/vue';
import { computed } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

type Option = { value: string; label: string };
type Field = {
    key: string;
    label: string;
    type: string;
    selectable: boolean;
    filterable: boolean;
    rule_input: 'date' | 'number' | 'select' | 'text' | null;
    rule_options: Option[];
    rule_operators: string[];
};
type RuleRow = { field: string; operator: string; value: string | string[]; boolean: 'and' | 'or' };
interface Props extends AppPageProps { mode: 'create' | 'edit'; report: null | { id: number; title: string; description: string | null; section: string; status: string; fields: string[]; rules: RuleRow[]; share: number[]; unmapped_fields: string[]; unmapped_rules: string[] }; selected_section: string; sections: Array<{ value: string; label: string }>; fields: Record<string, Field[]>; users: Array<{ id: number; name: string }>; action: string }
const page = usePage<Props>();
const allFields = computed(() => Object.values(page.props.fields).flat());
const selectableFields = computed(() => allFields.value.filter((field) => field.selectable));
const filterFields = computed(() => allFields.value.filter((field) => field.filterable));
const initialFields = page.props.report?.fields.length ? page.props.report.fields : selectableFields.value.slice(0, 8).map((field) => field.key);
const fieldDefinition = (key: string): Field | undefined => allFields.value.find((field) => field.key === key);
const initialRuleValue = (rule: RuleRow): string | string[] => {
    const definition = fieldDefinition(rule.field);
    if (definition?.rule_input === 'select') {
        return (Array.isArray(rule.value) ? rule.value : [rule.value]).map(String).filter(Boolean);
    }

    return Array.isArray(rule.value) ? rule.value.join(', ') : String(rule.value ?? '');
};
const form = useForm({
    title: page.props.report?.title || '',
    description: page.props.report?.description || '',
    section: page.props.selected_section,
    status: page.props.report?.status || 'active',
    fields: [...initialFields],
    rules: (page.props.report?.rules || []).map((rule): RuleRow => ({
        ...rule,
        value: initialRuleValue(rule),
    })),
    share: [...(page.props.report?.share || [])] as number[],
});
const selectedDefinitions = computed(() => form.fields.map((key) => allFields.value.find((field) => field.key === key)).filter(Boolean) as Field[]);
const addField = (key: string): void => { if (!form.fields.includes(key)) form.fields.push(key); };
const removeField = (index: number): void => { form.fields.splice(index, 1); };
const move = (index: number, offset: number): void => { const target = index + offset; if (target < 0 || target >= form.fields.length) return; [form.fields[index], form.fields[target]] = [form.fields[target], form.fields[index]]; };
const addRule = (): void => {
    const field = filterFields.value[0];
    form.rules.push({
        field: field?.key || '',
        operator: field?.rule_operators[0] || '=',
        value: field?.rule_input === 'select' ? [] : '',
        boolean: 'and',
    });
};
const ruleFieldChanged = (rule: RuleRow): void => {
    const field = fieldDefinition(rule.field);
    rule.operator = field?.rule_operators[0] || '=';
    rule.value = field?.rule_input === 'select' ? [] : '';
};
const sectionChanged = (): void => { if (page.props.mode === 'create') router.get('/app/manage/reports/create', { section: form.section }); };
const submit = (): void => {
    form.transform((data) => ({
        ...data,
        rules: data.rules.map((rule) => ({
            ...rule,
            value: typeof rule.value === 'string' && ['=', '!='].includes(rule.operator) && rule.value.includes(',')
                ? rule.value.split(',').map((value) => value.trim()).filter(Boolean)
                : rule.value,
        })),
    }));
    page.props.mode === 'create' ? form.post(page.props.action) : form.put(page.props.action);
};
const archive = (): void => { if (page.props.report && window.confirm('Delete this report?')) router.delete(`/app/manage/reports/${page.props.report.id}`); };
</script>

<template>
    <Head :title="page.props.mode === 'create' ? 'New Report' : `Edit ${form.title}`" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Report builder</p><h1 class="mt-1 text-2xl font-bold text-slate-950">{{ page.props.mode === 'create' ? 'New report' : 'Edit report' }}</h1></div><Link href="/app/manage/reports" class="h2o-button-secondary"><X :size="17" /> Cancel</Link></div>
        <form class="mt-5 space-y-5" @submit.prevent="submit">
            <div v-if="page.props.report?.unmapped_fields.length || page.props.report?.unmapped_rules.length" class="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                <TriangleAlert :size="19" class="mt-0.5 shrink-0" />
                <div><p class="font-bold">This imported report contains legacy items</p><p class="mt-1">They will be preserved unchanged when you save this form.</p><p v-if="page.props.report.unmapped_fields.length" class="mt-1 text-xs">Columns: {{ page.props.report.unmapped_fields.join(', ') }}</p><p v-if="page.props.report.unmapped_rules.length" class="mt-1 text-xs">Rules: {{ page.props.report.unmapped_rules.join(', ') }}</p></div>
            </div>
            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2"><label class="grid gap-1 text-sm font-semibold text-slate-700">Title<input v-model="form.title" class="h2o-field" required /><small class="text-red-600">{{ form.errors.title }}</small></label><label class="grid gap-1 text-sm font-semibold text-slate-700">Section<select v-model="form.section" class="h2o-field" :disabled="page.props.mode === 'edit'" @change="sectionChanged"><option v-for="section in page.props.sections" :key="section.value" :value="section.value">{{ section.label }}</option></select><small class="text-red-600">{{ form.errors.section }}</small></label><label class="grid gap-1 text-sm font-semibold text-slate-700 md:col-span-2">Description<textarea v-model="form.description" class="min-h-20 rounded-md border border-slate-300 p-3 text-sm" /></label><label class="grid gap-1 text-sm font-semibold text-slate-700">Status<select v-model="form.status" class="h2o-field"><option value="active">Active</option><option value="inactive">Inactive</option></select></label></section>

            <div class="grid gap-5 xl:grid-cols-2">
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-950">Available fields</h2><p class="mt-1 text-sm text-slate-500">Add only the columns needed by this report.</p><div class="mt-4 max-h-[560px] space-y-5 overflow-y-auto pr-2"><div v-for="(fields, group) in page.props.fields" :key="group"><h3 class="mb-2 text-xs font-bold uppercase text-slate-500">{{ group }}</h3><div class="grid gap-2 sm:grid-cols-2"><button v-for="field in fields.filter((item) => item.selectable)" :key="field.key" type="button" class="flex items-center justify-between rounded-md border border-slate-200 px-3 py-2 text-left text-sm hover:border-h2o-300 hover:bg-h2o-50 disabled:opacity-40" :disabled="form.fields.includes(field.key)" @click="addField(field.key)"><span>{{ field.label }}</span><Plus :size="15" /></button></div></div></div></section>
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-950">Selected columns</h2><p class="mt-1 text-sm text-slate-500">The order below is used on screen, CSV and print.</p><div class="mt-4 divide-y divide-slate-100 rounded-md border border-slate-200"><div v-for="(field, index) in selectedDefinitions" :key="field.key" class="flex items-center gap-2 px-3 py-2"><span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ field.label }}</span><button type="button" class="p-1 text-slate-500 hover:text-h2o-800" title="Move up" @click="move(index, -1)"><ArrowUp :size="16" /></button><button type="button" class="p-1 text-slate-500 hover:text-h2o-800" title="Move down" @click="move(index, 1)"><ArrowDown :size="16" /></button><button type="button" class="p-1 text-red-600" title="Remove" @click="removeField(index)"><Trash2 :size="16" /></button></div><p v-if="!selectedDefinitions.length" class="px-4 py-8 text-center text-sm text-slate-500">Select at least one field.</p></div><small class="mt-2 block text-red-600">{{ form.errors.fields }}</small></section>
            </div>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3"><div><h2 class="font-bold text-slate-950">Rules</h2><p class="mt-1 text-sm text-slate-500">Rules are evaluated from top to bottom using AND or OR.</p></div><button type="button" class="h2o-button-secondary" @click="addRule"><Plus :size="17" /> Add rule</button></div>
                <div class="mt-4 space-y-3">
                    <div v-for="(rule, index) in form.rules" :key="index" class="grid gap-2 rounded-md border border-slate-200 bg-slate-50 p-3 md:grid-cols-[6rem_1.5fr_9rem_2fr_auto]">
                        <select v-model="rule.boolean" class="h2o-field" :disabled="index === 0"><option value="and">AND</option><option value="or">OR</option></select>
                        <select v-model="rule.field" class="h2o-field" @change="ruleFieldChanged(rule)"><option v-for="field in filterFields" :key="field.key" :value="field.key">{{ field.label }}</option></select>
                        <select v-model="rule.operator" class="h2o-field"><option v-for="operator in fieldDefinition(rule.field)?.rule_operators || []" :key="operator" :value="operator">{{ operator.replace('_', ' ') }}</option></select>
                        <select v-if="fieldDefinition(rule.field)?.rule_input === 'select'" v-model="rule.value" class="h2o-field min-h-10" multiple :size="Math.min(4, Math.max(2, fieldDefinition(rule.field)?.rule_options.length || 2))">
                            <option v-for="option in fieldDefinition(rule.field)?.rule_options || []" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <input v-else v-model="rule.value" class="h2o-field" :type="fieldDefinition(rule.field)?.rule_input === 'date' ? 'date' : fieldDefinition(rule.field)?.rule_input === 'number' ? 'number' : 'text'" :step="fieldDefinition(rule.field)?.rule_input === 'number' ? '0.01' : undefined" placeholder="Value" />
                        <button type="button" class="grid size-10 place-items-center rounded-md text-red-600 hover:bg-red-50" title="Remove rule" @click="form.rules.splice(index, 1)"><Trash2 :size="17" /></button>
                    </div>
                    <p v-if="!form.rules.length" class="rounded-md border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500">No rules. The report will include every accessible record in this section.</p>
                </div>
                <small class="mt-2 block text-red-600">{{ form.errors.rules }}</small>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-slate-950">Visibility</h2><p class="mt-1 text-sm text-slate-500">With nobody selected, every user who has Reports access can see it. Select people to make it private to them, its owner and administrators.</p><div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><label v-for="user in page.props.users" :key="user.id" class="flex items-center gap-2 rounded-md border border-slate-200 px-3 py-2 text-sm"><input v-model="form.share" type="checkbox" :value="user.id" /><span>{{ user.name }}</span></label></div><small class="mt-2 block text-red-600">{{ form.errors.share }}</small></section>

            <div class="flex flex-wrap items-center justify-between gap-3"><button v-if="page.props.mode === 'edit'" type="button" class="h2o-button-secondary border-red-200 text-red-700 hover:bg-red-50" @click="archive"><Trash2 :size="17" /> Delete report</button><span v-else /><button type="submit" class="h2o-button-primary" :disabled="form.processing || !form.fields.length">{{ form.processing ? 'Saving…' : 'Save report' }}</button></div>
        </form>
    </DealerLayout>
</template>
