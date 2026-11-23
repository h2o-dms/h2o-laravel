<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import type { AppPageProps } from '../types/page';

export interface WebsiteDetails {
    salesperson_id: number | null; salespeople: { id: number; name: string }[] | null;
    price_including_vat: number | null; derivative: string | null; engine_cc: string | null; body_type: string | null; fuel_type: string | null;
    description: string; description_text: string; feature_ids: number[]; highlight_ids: number[];
    features: Array<{ id: number; name: string }>; feature_groups: Array<{ name: string; features: Array<{ id: number; name: string }> }>;
    retail_history: { current_price: number; current_date: string | null; last_price: number | null; last_date: string | null; original_price: number | null; original_date: string | null };
    can_view_margin: boolean; margin: number | null; update_url: string | null; portrait_url: string; landscape_url: string;
}
const props = defineProps<{ website: WebsiteDetails }>();
const page = usePage<AppPageProps>();
const editing = ref(false);
const pricing = ref(false);
const values = () => ({ ...(props.website.salespeople ? { salesperson_id: props.website.salesperson_id } : {}), price_including_vat: props.website.price_including_vat, derivative: props.website.derivative ?? '',
    engine_cc: props.website.engine_cc ?? '', body_type: props.website.body_type ?? '', fuel_type: props.website.fuel_type ?? '',
    description: props.website.description_text, feature_ids: [...props.website.feature_ids], highlight_ids: [...props.website.highlight_ids] });
const form = useForm(values());
const price = useForm({ retail_price: props.website.retail_history.current_price });
const errors = computed(() => Object.values(form.errors));
const highlighted = computed(() => form.feature_ids.map((id) => props.website.features.find((feature) => feature.id === id)
    ?? props.website.feature_groups.flatMap((group) => group.features).find((feature) => feature.id === id)).filter((feature) => !!feature));
watch(() => form.feature_ids, (ids) => { form.highlight_ids = form.highlight_ids.filter((id) => ids.includes(id)); });
const money = (value: number | null): string => value === null ? '—' : new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(value);
const date = (value: string | null): string => {
    if (!value) return '—';
    const parsed = new Date(value.includes('T') ? value : value.replace(' ', 'T') + 'Z');
    return Number.isNaN(parsed.getTime()) ? '—' : new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Dublin' }).format(parsed);
};
const openEdit = (): void => { form.defaults(values()); form.reset(); form.clearErrors(); editing.value = true; pricing.value = false; };
const openPrice = (): void => { price.retail_price = props.website.retail_history.current_price; price.clearErrors(); pricing.value = true; editing.value = false; };
const save = (): void => {
    if (!props.website.update_url) return;
    form.transform((data) => ({ ...data, salesperson_id: data.salesperson_id === props.website.salesperson_id ? undefined : data.salesperson_id, description: data.description === props.website.description_text ? props.website.description : data.description }))
        .patch(props.website.update_url, { preserveScroll: true, onSuccess: () => { editing.value = false; } });
};
const savePrice = (): void => {
    if (props.website.update_url) price.patch(props.website.update_url, { preserveScroll: true, onSuccess: () => { pricing.value = false; } });
};
</script>

<template>
    <section id="website-details" class="scroll-mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <h2 class="font-bold text-slate-900">Website Details</h2>
            <div v-if="website.update_url" class="flex flex-wrap gap-2"><button type="button" class="h2o-button-secondary" @click="openPrice">Update Retail Price</button><button type="button" class="h2o-button-secondary" @click="openEdit">Edit Website Details</button></div>
        </div>
        <form v-if="pricing" class="flex flex-wrap items-end gap-3 border-b bg-slate-50 p-5" @submit.prevent="savePrice">
            <label class="text-sm font-semibold">New retail price<input v-model="price.retail_price" required type="number" min="0" max="99999999.99" step="0.01" class="h2o-field mt-1 block" :disabled="price.processing"></label>
            <button class="h2o-button-primary" :disabled="price.processing">Save price</button><button type="button" class="h2o-button-secondary" :disabled="price.processing" @click="pricing = false">Cancel</button><p v-if="price.errors.retail_price" role="alert" class="w-full text-sm text-red-700">{{ price.errors.retail_price }}</p>
        </form>
        <div class="space-y-5 p-5">
            <div><h3 class="text-xs font-bold uppercase text-slate-500">Price Hanger &amp; Showroom Display</h3><div class="mt-2 flex flex-wrap gap-2"><a :href="website.portrait_url" target="_blank" rel="noopener" class="h2o-button-secondary">Portrait PDF</a><a :href="website.landscape_url" target="_blank" rel="noopener" class="h2o-button-secondary">Landscape PDF</a></div></div>
            <dl class="grid gap-4 sm:grid-cols-2"><div><dt class="text-xs font-bold uppercase text-slate-500">Vehicle Price Including VAT</dt><dd class="mt-1 text-lg font-bold">{{ money(website.price_including_vat) }}</dd></div><div v-if="website.can_view_margin"><dt class="text-xs font-bold uppercase text-slate-500">Margin</dt><dd class="mt-1 text-lg font-bold">{{ money(website.margin) }}</dd></div></dl>
            <div><h3 class="mb-3 font-bold text-slate-900">Retail Price History</h3><dl class="grid gap-4 sm:grid-cols-3"><div v-for="item in [
                { label: 'Current Retail Price', price: website.retail_history.current_price, date: website.retail_history.current_date },
                { label: 'Last Retail Price', price: website.retail_history.last_price, date: website.retail_history.last_date },
                { label: 'Original Retail Price', price: website.retail_history.original_price, date: website.retail_history.original_date },
            ]" :key="item.label"><dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt><dd class="mt-1 font-semibold">{{ money(item.price) }}</dd><dd class="mt-1 text-xs text-slate-500">{{ date(item.date) }}</dd></div></dl></div>
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div v-for="item in [{ label: 'Derivative', value: website.derivative }, { label: 'Engine CC', value: website.engine_cc }, { label: 'Body Type', value: website.body_type }, { label: 'Fuel Type', value: website.fuel_type }]" :key="item.label"><dt class="text-xs font-bold uppercase text-slate-500">{{ item.label }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ item.value || '—' }}</dd></div></dl>
            <div><h3 class="text-xs font-bold uppercase text-slate-500">Vehicle Description</h3><p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ website.description_text || 'No website description.' }}</p></div>
            <div><h3 class="text-xs font-bold uppercase text-slate-500">Vehicle Features</h3><ul v-if="website.features.length" class="mt-2 grid list-inside list-disc gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3"><li v-for="feature in website.features" :key="feature.id">{{ feature.name }}<span v-if="website.highlight_ids.includes(feature.id)" class="ml-1 text-xs font-semibold text-h2o-700">· Price hanger</span></li></ul><p v-else class="mt-2 text-sm text-slate-500">No features selected.</p></div>
        </div>
        <form v-if="editing" class="space-y-5 border-t bg-slate-50 p-5" @submit.prevent="save">
            <h3 class="font-bold">Edit Website Details</h3>
            <div v-if="errors.length" role="alert" class="space-y-1 text-sm text-red-700"><p v-for="error in errors" :key="error">{{ error }}</p></div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><label class="text-sm font-semibold">Derivative<input v-model="form.derivative" maxlength="255" class="h2o-field mt-1 w-full"></label><label class="text-sm font-semibold">Engine CC<input v-model="form.engine_cc" maxlength="255" class="h2o-field mt-1 w-full"></label><label class="text-sm font-semibold">Body Type<input v-model="form.body_type" maxlength="255" class="h2o-field mt-1 w-full"></label><label class="text-sm font-semibold">Fuel Type<input v-model="form.fuel_type" maxlength="255" class="h2o-field mt-1 w-full"></label></div>
            <label v-if="website.salespeople" class="block text-sm font-semibold">Salesperson
                <select v-model="form.salesperson_id" class="h2o-field mt-1 block">
                    <option :value="null">Unassigned</option>
                    <option v-if="form.salesperson_id && !website.salespeople.some((person) => person.id === form.salesperson_id)" :value="form.salesperson_id" disabled>Previous salesperson unavailable</option>
                    <option v-for="person in website.salespeople" :key="person.id" :value="person.id">{{ person.name }}</option>
                </select>
            </label>
            <label class="block text-sm font-semibold">Vehicle price including VAT<input v-model="form.price_including_vat" type="number" min="0" max="99999999.99" step="0.01" class="h2o-field mt-1 block"></label>
            <label class="block text-sm font-semibold">Vehicle description<textarea v-model="form.description" rows="6" maxlength="3000" class="h2o-field mt-1 w-full"></textarea></label>
            <div class="grid gap-5 lg:grid-cols-3"><fieldset v-for="group in website.feature_groups" :key="group.name"><legend class="mb-2 text-sm font-bold">{{ group.name }}</legend><label v-for="feature in group.features" :key="feature.id" class="mb-1 flex items-start gap-2 text-sm"><input v-model="form.feature_ids" type="checkbox" :value="feature.id" class="mt-1">{{ feature.name }}</label></fieldset></div>
            <fieldset><legend class="mb-2 text-sm font-bold">Exciting Features (max 5) · Price hanger</legend><div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><label v-for="feature in highlighted" :key="feature.id" class="flex items-start gap-2 text-sm"><input v-model="form.highlight_ids" type="checkbox" :value="feature.id" :disabled="form.highlight_ids.length >= 5 && !form.highlight_ids.includes(feature.id)" class="mt-1">{{ feature.name }}</label></div></fieldset>
            <div class="flex gap-2"><button class="h2o-button-primary" :disabled="form.processing">{{ form.processing ? 'Saving...' : 'Save Website Details' }}</button><button type="button" class="h2o-button-secondary" :disabled="form.processing" @click="editing = false">Cancel</button></div>
        </form>
    </section>
</template>
