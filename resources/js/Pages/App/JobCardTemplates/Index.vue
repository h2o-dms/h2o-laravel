<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import JobCardTemplateItemPicker from '../../../Components/JobCardTemplateItemPicker.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Line { key?: number; item_code?: string; item_type: 'part' | 'cost'; item_id: number | null; description: string; additional_description: string; quantity: string; unit_price_net: string; discount_rate: string; vat_type_id: number | null; vat_rate: string }
interface Item { id: number; code: string; description: string; unit_price_net: string; vat_type_id: number | null; vat_rate: string }
interface Template { id: number; title: string; status: 'active' | 'inactive'; lines: Line[]; faults: string[]; missing_items: number; health_check_id: number | null }
const props = defineProps<{ templates: Template[]; item_matches_url: string; health_checks_url: string | null; health_checks: { id: number; name: string }[] }>();
const editing = ref<number | null>(null);
const faults = ref('');
let nextKey = 0;
const form = useForm({ title: '', status: 'active' as 'active' | 'inactive', health_check_id: null as number | null, lines: [] as Line[], faults: [] as string[] });
const edit = (template?: Template) => {
    editing.value = template?.id ?? null; form.title = template?.title ?? ''; form.status = template?.status ?? 'active';
    form.health_check_id = template?.health_check_id ?? null;
    form.lines = template?.lines.map(line => ({ ...line, key: ++nextKey })) ?? [];
    faults.value = template?.faults.join('\n') ?? ''; form.clearErrors();
};
const addLine = () => form.lines.push({ key: ++nextKey, item_type: 'cost', item_id: null, description: '', additional_description: '', quantity: '1', unit_price_net: '0', discount_rate: '0', vat_type_id: null, vat_rate: '23' });
const resetItem = (line: Line) => { line.item_id = null; line.item_code = ''; line.description = ''; };
const chooseItem = (line: Line, item: Item) => { line.item_id = item.id; line.item_code = item.code; line.description = item.description; line.unit_price_net = String(item.unit_price_net); line.vat_type_id = item.vat_type_id; line.vat_rate = String(item.vat_rate); };
const itemLabel = (line: Line) => line.item_code && line.item_code !== line.description ? `${line.item_code} · ${line.description}` : line.description;
const submit = () => {
    form.transform(data => {
        if (props.health_checks_url) return data;
        const { health_check_id, ...rest } = data;
        return rest;
    });
    form.faults = faults.value.split('\n').map(f => f.trim()).filter(Boolean);
    if (editing.value) form.put(`/app/manage/job-card-templates/${editing.value}`);
    else form.post('/app/manage/job-card-templates');
};
</script>
<template>
    <Head title="Job card templates" />
    <DealerLayout>
        <Link href="/app/service/job-cards" class="text-sm font-semibold text-h2o-800">Back to job cards</Link>
        <h1 class="mt-4 text-2xl font-bold">Job card templates</h1>
        <Link v-if="health_checks_url" :href="health_checks_url" class="mt-2 inline-block text-sm font-semibold text-h2o-800 underline">Manage health checks</Link>
        <p class="mt-2 text-sm text-slate-500">Reusable faults and line items. Applying a template does not reserve or consume stock.</p>
        <div class="mt-6 grid gap-5 lg:grid-cols-[22rem_1fr]">
            <section class="rounded-lg border bg-white p-5">
                <button class="h2o-button-primary" @click="edit()">New template</button>
                <button v-for="template in templates" :key="template.id" class="mt-3 block w-full rounded border p-3 text-left text-sm hover:bg-slate-50" @click="edit(template)">
                    <strong>{{ template.title }}</strong><p>{{ template.status }} · {{ template.lines.length }} lines</p>
                    <p v-if="template.missing_items" class="text-amber-700">{{ template.missing_items }} unavailable items omitted. Review before saving.</p>
                </button>
            </section>
            <form class="space-y-4 rounded-lg border bg-white p-5" @submit.prevent="submit">
                <h2 class="font-bold">{{ editing ? 'Edit template' : 'New template' }}</h2>
                <label class="block text-sm">Title<input v-model="form.title" class="h2o-field mt-1 w-full" required maxlength="255" /></label>
                <label v-if="health_checks.length" class="block text-sm">Health check
                    <select v-model="form.health_check_id" class="h2o-field mt-1 w-full">
                        <option :value="null">None</option>
                        <option v-for="check in health_checks" :key="check.id" :value="check.id">{{ check.name }}</option>
                    </select>
                </label>
                <label class="block text-sm">Status<select v-model="form.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                <label class="block text-sm">Faults (one per line)<textarea v-model="faults" class="h2o-field mt-1 w-full" rows="4" /></label>
                <article v-for="(line, index) in form.lines" :key="line.key" class="space-y-3 rounded border p-4">
                    <label class="block text-sm">Item type<select v-model="line.item_type" class="h2o-field mt-1 w-full" @change="resetItem(line)"><option value="cost">Cost / labour</option><option value="part">Part</option></select></label>
                    <JobCardTemplateItemPicker :url="item_matches_url" :item-type="line.item_type" :item-id="line.item_id" :label="itemLabel(line)" @clear="line.item_id = null" @select="chooseItem(line, $event)" />
                    <label class="block text-sm">Description<input v-model="line.description" required class="h2o-field mt-1 w-full" /></label>
                    <div class="grid gap-3 sm:grid-cols-4">
                        <label class="text-sm">Qty<input v-model="line.quantity" type="number" min="0.01" step="0.01" class="h2o-field w-full" /></label>
                        <label class="text-sm">Unit net<input v-model="line.unit_price_net" type="number" min="0" step="0.01" class="h2o-field w-full" /></label>
                        <label class="text-sm">Discount %<input v-model="line.discount_rate" type="number" min="0" max="100" step="0.01" class="h2o-field w-full" /></label>
                        <label class="text-sm">VAT %<input v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" class="h2o-field w-full" /></label>
                    </div>
                    <button type="button" class="text-sm text-red-700" @click="form.lines.splice(index, 1)">Remove line</button>
                </article>
                <button type="button" class="h2o-button-secondary" @click="addLine">Add line</button>
                <p v-for="error in form.errors" :key="error" class="text-sm text-red-700">{{ error }}</p>
                <div><button class="h2o-button-primary" :disabled="form.processing || form.lines.some(line => !line.item_id)">Save template</button></div>
            </form>
        </div>
    </DealerLayout>
</template>
