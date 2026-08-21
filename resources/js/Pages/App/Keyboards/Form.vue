<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Archive, ArrowLeft, RotateCcw, Save } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface KeyboardData { id: number; name: string; positions: number; occupied_positions: number[]; occupied_count: number; status: 'active' | 'inactive' }
const props = defineProps<{ mode: 'create' | 'edit'; keyboard: KeyboardData | null; action: string; actions: { can_update: boolean; archive_url?: string | null; restore_url?: string | null } }>();
const form = useForm({ name: props.keyboard?.name ?? '', positions: props.keyboard?.positions ?? 10 });
const archiveDialog = ref(false);
const actionForm = useForm({});
const canSave = props.mode === 'create' || props.actions.can_update;
const submit = (): void => props.mode === 'create' ? form.post(props.action) : form.put(props.action);
const archive = (): void => { if (props.actions.archive_url) actionForm.patch(props.actions.archive_url, { onSuccess: () => { archiveDialog.value = false; } }); };
const restore = (): void => { if (props.actions.restore_url) actionForm.patch(props.actions.restore_url); };
</script>

<template>
    <Head :title="mode === 'create' ? 'New Key Board' : keyboard?.name" />
    <DealerLayout>
        <Link href="/app/manage/keyboards" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back to key boards</Link>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">{{ mode === 'create' ? 'New Key Board' : keyboard?.name }}</h1></div>
            <div class="flex gap-2">
                <button v-if="actions.restore_url" type="button" class="h2o-button-secondary" @click="restore"><RotateCcw :size="17" /> Restore</button>
                <button v-if="actions.archive_url" type="button" class="h2o-button-secondary border-red-200 text-red-700" @click="archiveDialog = true"><Archive :size="17" /> Archive</button>
            </div>
        </div>
        <form class="mt-5 max-w-3xl" @submit.prevent="submit">
            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div><label for="keyboard-name" class="h2o-label">Name *</label><input id="keyboard-name" v-model="form.name" class="h2o-field mt-1 w-full" maxlength="255" :disabled="!canSave"><span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span></div>
                    <div><label for="keyboard-positions" class="h2o-label">Number of positions *</label><input id="keyboard-positions" v-model.number="form.positions" type="number" min="1" max="500" class="h2o-field mt-1 w-full" :disabled="!canSave"><span v-if="form.errors.positions" class="h2o-error">{{ form.errors.positions }}</span></div>
                </div>
                <div v-if="keyboard" class="mt-6 border-t border-slate-200 pt-5">
                    <div class="h2o-label">Board positions</div>
                    <div class="mt-3 flex flex-wrap gap-1.5"><span v-for="position in form.positions" :key="position" class="grid size-9 place-items-center rounded border text-xs font-bold" :class="keyboard.occupied_positions.includes(position) ? 'border-amber-300 bg-amber-100 text-amber-900' : 'border-slate-200 bg-slate-50 text-slate-500'">{{ position }}</span></div>
                    <p class="mt-3 text-xs text-slate-500">Occupied positions must be moved before this board can be reduced or archived.</p>
                </div>
            </section>
            <div class="mt-5 flex justify-end gap-3"><Link href="/app/manage/keyboards" class="h2o-button-secondary">Cancel</Link><button v-if="canSave" class="h2o-button-primary" :disabled="form.processing"><Save :size="17" /> {{ form.processing ? 'Saving...' : 'Save key board' }}</button></div>
        </form>
        <ConfirmDialog :open="archiveDialog" title="Archive key board" description="This board can only be archived when none of its positions are assigned to a current-stock vehicle." confirm-label="Archive key board" :processing="actionForm.processing" danger @close="archiveDialog = false" @confirm="archive" />
    </DealerLayout>
</template>
