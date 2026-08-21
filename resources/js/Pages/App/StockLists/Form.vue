<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Archive, ArrowLeft, RotateCcw, Save } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Data { id: number; name: string; order: number; status: 'active' | 'inactive'; vehicles_count: number }
const props = defineProps<{ mode: 'create' | 'edit'; stock_list: Data | null; action: string; actions: { can_update: boolean; archive_url?: string | null; restore_url?: string | null } }>();
const form = useForm({ name: props.stock_list?.name ?? '', order: props.stock_list?.order ?? 0 });
const dialog = ref(false); const actionForm = useForm({}); const canSave = props.mode === 'create' || props.actions.can_update;
const submit = (): void => props.mode === 'create' ? form.post(props.action) : form.put(props.action);
const archive = (): void => { if (props.actions.archive_url) actionForm.patch(props.actions.archive_url, { onSuccess: () => { dialog.value = false; } }); };
const restore = (): void => { if (props.actions.restore_url) actionForm.patch(props.actions.restore_url); };
</script>
<template>
    <Head :title="mode === 'create' ? 'New Stock List' : stock_list?.name" /><DealerLayout>
        <Link href="/app/manage/stock-lists" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back to stock lists</Link>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">{{ mode === 'create' ? 'New Stock List' : stock_list?.name }}</h1></div><div class="flex gap-2"><button v-if="actions.restore_url" class="h2o-button-secondary" type="button" @click="restore"><RotateCcw :size="17" /> Restore</button><button v-if="actions.archive_url" class="h2o-button-secondary border-red-200 text-red-700" type="button" @click="dialog = true"><Archive :size="17" /> Archive</button></div></div>
        <form class="mt-5 max-w-3xl" @submit.prevent="submit"><section class="grid gap-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2"><div><label for="stock-list-name" class="h2o-label">Name *</label><input id="stock-list-name" v-model="form.name" class="h2o-field mt-1 w-full" maxlength="255" :disabled="!canSave"><span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span></div><div><label for="stock-list-order" class="h2o-label">Display order *</label><input id="stock-list-order" v-model.number="form.order" type="number" min="0" max="9999" class="h2o-field mt-1 w-full" :disabled="!canSave"><span v-if="form.errors.order" class="h2o-error">{{ form.errors.order }}</span></div><div v-if="stock_list" class="sm:col-span-2 text-sm text-slate-500">Referenced by {{ stock_list.vehicles_count }} vehicles.</div></section><div class="mt-5 flex justify-end gap-3"><Link href="/app/manage/stock-lists" class="h2o-button-secondary">Cancel</Link><button v-if="canSave" class="h2o-button-primary" :disabled="form.processing"><Save :size="17" /> {{ form.processing ? 'Saving...' : 'Save stock list' }}</button></div></form>
        <ConfirmDialog :open="dialog" title="Archive stock list" description="Current-stock vehicles must be moved to another stock list first. Historical references are preserved." confirm-label="Archive stock list" :processing="actionForm.processing" danger @close="dialog = false" @confirm="archive" />
    </DealerLayout>
</template>
