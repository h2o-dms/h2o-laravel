<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';

type Status = 'active' | 'inactive';
interface Item { id: number; title: string; section: string; display_order: number; status: Status; editable: boolean; quote_info: string; cost_id: number | null; cost_quantity: string }
interface Check { id: number; name: string; status: Status; items: number[] }
const props = defineProps<{ items: Item[]; checks: Check[]; global: boolean; service_costs: { id: number; name: string }[]; item_url: string; check_url: string | null }>();
const itemId = ref<number | null>(null);
const checkId = ref<number | null>(null);
const item = useForm({ title: '', section: '', display_order: 0, quote_info: '', cost_id: null as number | null, cost_quantity: '1.00', status: 'active' as Status | 'deleted' });
const check = useForm({ name: '', status: 'active' as Status, items: [] as number[] });
const tab = ref<'checks' | 'items'>(props.global ? 'items' : 'checks');
const activeItems = computed(() => props.items.filter(row => row.status === 'active'));

function editItem(row?: Item) {
    itemId.value = row?.id ?? null;
    item.title = row?.title ?? '';
    item.section = row?.section ?? '';
    item.display_order = row?.display_order ?? 0;
    item.status = row?.status ?? 'active';
    item.quote_info = row?.quote_info ?? '';
    item.cost_id = row?.cost_id ?? null;
    item.cost_quantity = row?.cost_quantity ?? '1.00';
    item.clearErrors();
}

function editCheck(row?: Check) {
    checkId.value = row?.id ?? null;
    check.name = row?.name ?? '';
    check.status = row?.status ?? 'active';
    check.items = row?.items.filter(id => activeItems.value.some(row => row.id === id)) ?? [];
    check.clearErrors();
}

function storeItem() {
    item.post(itemId.value ? props.item_url + '/' + itemId.value : props.item_url, { preserveScroll: true, onSuccess: () => editItem() });
}

function storeCheck() {
    if (!props.check_url) return;
    check.post(checkId.value ? props.check_url + '/' + checkId.value : props.check_url, { preserveScroll: true, onSuccess: () => editCheck() });
}
</script>

<template>
    <Head :title="global ? 'Global health check items' : 'Health checks'" />
    <component :is="global ? BackofficeLayout : DealerLayout">
        <Link :href="global ? '/admin/dealers' : '/app/service/job-cards'" class="text-sm font-semibold text-h2o-800">Back to {{ global ? 'dealers' : 'job cards' }}</Link>
        <h1 class="mt-3 text-2xl font-bold">{{ global ? 'Global health check items' : 'Health checks' }}</h1>

        <div v-if="!global" class="mt-4 flex gap-2">
            <button type="button" class="h2o-button-secondary" :aria-pressed="tab === 'checks'" @click="tab = 'checks'">Checklists ({{ checks.length }})</button>
            <button type="button" class="h2o-button-secondary" :aria-pressed="tab === 'items'" @click="tab = 'items'">Inspection items ({{ items.length }})</button>
        </div>
        <div class="mt-6 max-w-4xl">
            <section v-if="tab === 'checks'" class="rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Checklists</h2>
                <div class="mt-3 divide-y">
                    <div v-for="row in checks" :key="row.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span>{{ row.name }} · {{ row.items.length }} items · {{ row.status }}</span>
                        <button class="h2o-button-secondary" type="button" @click="editCheck(row)">Edit</button>
                    </div>
                </div>
                <form class="mt-5 space-y-3 border-t pt-4" @submit.prevent="storeCheck">
                    <h3 class="font-semibold">{{ checkId ? 'Edit checklist' : 'New checklist' }}</h3>
                    <label class="block text-sm">Name<input v-model="check.name" class="h2o-field mt-1 w-full" required maxlength="255"></label>
                    <label class="block text-sm">Status<select v-model="check.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                    <fieldset class="max-h-72 space-y-1 overflow-y-auto rounded border border-slate-200 p-3">
                        <legend class="px-1 text-sm font-semibold">Inspection items</legend>
                        <p v-if="!activeItems.length" class="text-sm text-slate-500">Add an inspection item to create a checklist.</p>
                        <label v-for="row in activeItems" :key="row.id" class="flex gap-2 text-sm"><input v-model="check.items" :value="row.id" type="checkbox">{{ row.section ? row.section + ' · ' : '' }}{{ row.title }}</label>
                    </fieldset>
                    <p v-for="error in check.errors" :key="error" class="h2o-error" role="alert">{{ error }}</p>
                    <div class="flex gap-2"><button class="h2o-button-primary" :disabled="check.processing">Save checklist</button><button v-if="checkId" type="button" class="h2o-button-secondary" @click="editCheck()">Cancel</button></div>
                </form>
            </section>

            <section v-if="tab === 'items'" class="rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Inspection items</h2>
                <div class="mt-3 max-h-80 divide-y overflow-y-auto">
                    <div v-for="row in items" :key="row.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span>{{ row.section ? row.section + ' · ' : '' }}{{ row.title }} · {{ row.status }}</span>
                        <button v-if="row.editable" class="h2o-button-secondary" type="button" @click="editItem(row)">Edit</button>
                        <span v-else class="text-xs text-slate-500">Global</span>
                    </div>
                </div>
                <form class="mt-5 space-y-3 border-t pt-4" @submit.prevent="storeItem">
                    <h3 class="font-semibold">{{ itemId ? 'Edit item' : 'New item' }}</h3>
                    <label class="block text-sm">Title<input v-model="item.title" class="h2o-field mt-1 w-full" required maxlength="255"></label>
                    <label class="block text-sm">Section<input v-model="item.section" class="h2o-field mt-1 w-full" maxlength="100"></label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block text-sm">Order<input v-model.number="item.display_order" type="number" min="0" max="10000" class="h2o-field mt-1 w-full" required></label>
                        <label class="block text-sm">Status<select v-model="item.status" class="h2o-field mt-1 w-full"><option value="active">Active</option><option value="inactive">Inactive</option><option v-if="itemId" value="deleted">Archive</option></select></label>
                    </div>
                    <label class="block text-sm">Quote description<textarea v-model="item.quote_info" maxlength="1000" rows="2" class="h2o-field mt-1 w-full" /></label>
                    <div v-if="!global" class="grid gap-3 sm:grid-cols-[1fr_8rem]">
                        <label class="block text-sm">Service Aftersales
                            <select v-model="item.cost_id" class="h2o-field mt-1 w-full">
                                <option :value="null">No linked cost</option>
                                <option v-if="item.cost_id && !service_costs.some(cost => cost.id === item.cost_id)" :value="item.cost_id" disabled>Previously linked cost unavailable</option>
                                <option v-for="cost in service_costs" :key="cost.id" :value="cost.id">{{ cost.name }}</option>
                            </select>
                        </label>
                        <label v-if="item.cost_id" class="block text-sm">Quantity<input v-model="item.cost_quantity" type="number" step="0.01" min="0.01" max="999.99" class="h2o-field mt-1 w-full"></label>
                    </div>
                    <p v-for="error in item.errors" :key="error" class="h2o-error" role="alert">{{ error }}</p>
                    <div class="flex gap-2"><button class="h2o-button-primary" :disabled="item.processing">Save item</button><button v-if="itemId" type="button" class="h2o-button-secondary" @click="editItem()">Cancel</button></div>
                </form>
            </section>
        </div>
    </component>
</template>
