<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import { http } from '../../../http';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import LeadSalespersonFilter from '../../../Components/LeadSalespersonFilter.vue';
import type { AppPageProps } from '../../../types/page';

interface Card { id: number; name: string; phone: string | null; salesperson: string | null; registration: string | null; date: string | null; url: string; has_contact: boolean; note_preview: string }
interface Column { id: number | null; name: string; colour: string | null; is_default: boolean; total: number; cards: Card[] }
interface Board { value: string; label: string; columns: Column[] }
interface Filters { status: string; search: string | null; mine: boolean; salesperson_id: number | null; salesperson_ids: number[]; source: string | null; contact_id: number | null; limits: Record<string, number> }

const props = defineProps<{ can_manage_pipelines: boolean; boards: Board[]; statuses: { value: string; label: string }[]; filters: Filters; salespeople: { id: number; name: string }[] }>();
const page = usePage<AppPageProps>();
const filters = useForm<Filters>({
    ...props.filters,
    salesperson_id: null,
    salesperson_ids: props.filters.salesperson_ids.length ? props.filters.salesperson_ids
        : props.filters.salesperson_id === null ? [] : [props.filters.salesperson_id],
});
const apply = (): void => filters.transform((data) => ({ ...data, mine: data.mine ? 1 : 0 }))
    .get('/app/leads/board', { preserveState: true, preserveScroll: true, replace: true });
const filter = (): void => {
    filters.limits = {};
    apply();
};
const loadMore = (board: Board, column: Column): void => {
    const key = String(column.id ?? board.value);
    filters.limits = { ...filters.limits, [key]: (filters.limits[key] ?? 10) + 10 };
    apply();
};

const stageForm = useForm({ board: 'active', name: '', colour: '', is_default: false });
const editor = ref<{ id: number | null } | null>(null);
const editStage = (board: Board, column?: Column): void => {
    editor.value = { id: column?.id ?? null };
    stageForm.clearErrors();
    stageForm.board = board.value;
    stageForm.name = column?.name ?? '';
    stageForm.colour = column?.colour ?? '';
    stageForm.is_default = column?.is_default ?? false;
};
const stageUrl = '/app/leads/board/pipelines';
const saveStage = (): void => {
    if (!editor.value || stageForm.processing) return;
    const id = editor.value.id;
    stageForm.submit(id ? 'patch' : 'post', id ? `${stageUrl}/${id}` : stageUrl, {
        preserveScroll: true, onSuccess: () => { editor.value = null; },
    });
};
const drag = ref<{ type: 'lead' | 'stage'; id: number; board: string } | null>(null);
const busy = ref(false);
const error = ref('');
const confirmation = ref<{ type: 'delete' | 'close' | 'convert'; id: number; name: string } | null>(null);
const replacePosition = (board: Board, stageId: number, newIndex: number): void => {
    if (busy.value) return;
    const ids = board.columns.flatMap((column) => column.id === null ? [] : [column.id]);
    const current = ids.indexOf(stageId);
    if (current < 0 || newIndex < 0 || newIndex >= ids.length || current === newIndex) return;
    ids.splice(current, 1);
    ids.splice(newIndex, 0, stageId);
    busy.value = true;
    router.patch(`${stageUrl}/order`, { board: board.value, ids }, { preserveScroll: true, onFinish: () => { busy.value = false; } });
};
const moveLead = (id: number, stageId: number, beforeId?: number): void => {
    if (busy.value || id === beforeId) return;
    busy.value = true;
    router.patch(`/app/leads/${id}/pipeline`, { pipeline_id: stageId, before_id: beforeId }, { preserveScroll: true, onFinish: () => { busy.value = false; } });
};
const drop = (board: Board, stage: Column, beforeId?: number): void => {
    const item = drag.value;
    drag.value = null;
    if (!item || item.board !== board.value || stage.id === null) return;
    if (item.type === 'lead') moveLead(item.id, stage.id, beforeId);
    else replacePosition(board, item.id, board.columns.indexOf(stage));
};
const confirm = async (): Promise<void> => {
    const action = confirmation.value;
    if (!action || busy.value) return;
    busy.value = true;
    error.value = '';
    if (action.type === 'delete') {
        router.delete(`${stageUrl}/${action.id}`, {
            preserveScroll: true,
            onSuccess: () => { confirmation.value = null; },
            onFinish: () => { busy.value = false; },
        });
        return;
    }
    try {
        await http(`/app/leads/${action.id}/${action.type}`, { method: 'PATCH' });
        confirmation.value = null;
        router.reload();
    } catch (caught) {
        error.value = caught instanceof Error ? caught.message : 'The lead could not be updated.';
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <Head title="Lead Stream · Board" />
    <DealerLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-slate-950">Lead Stream</h1>
            <div class="flex flex-wrap gap-2">
                <Link v-if="page.props.auth.can.manage_job_card_pipelines" href="/app/manage/job-card-pipelines" class="h2o-button-secondary">Job card pipelines</Link>
                <Link href="/app/leads" :data="{ status: filters.status, search: filters.search, salesperson_ids: filters.mine ? [] : filters.salesperson_ids, source: filters.source, contact_id: filters.contact_id }" class="h2o-button-secondary">List view</Link>
                <Link href="/app/leads/create" class="h2o-button-primary"><Plus :size="18" /> New lead</Link>
            </div>
        </div>

        <form class="mt-5 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-4" @submit.prevent="filter">
            <input v-model="filters.search" type="search" maxlength="100" aria-label="Search leads" placeholder="Name, email or phone" class="h2o-field min-w-44 flex-1">
            <select v-model="filters.status" aria-label="Board" class="h2o-field" @change="filter">
                <option value="all">All boards</option>
                <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
            </select>
            <LeadSalespersonFilter v-model="filters.salesperson_ids" :people="salespeople" :disabled="filters.mine" @change="filter" />
            <label class="flex items-center gap-2 text-sm font-medium"><input v-model="filters.mine" type="checkbox" @change="filter"> My leads</label>
            <button class="h2o-button-secondary" :disabled="filters.processing">Search</button>
        </form>

        <p v-for="(message, key) in $page.props.errors" :key="key" role="alert" class="h2o-error mt-3">{{ message }}</p>
        <section v-for="board in boards" :key="board.value" class="mt-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ board.label }} leads</h2>
                <button v-if="can_manage_pipelines" type="button" class="h2o-button-secondary" @click="editStage(board)"><Plus :size="16" /> Add pipeline</button>
            </div>
            <div class="flex items-start gap-3 overflow-x-auto pb-3">
                <section
                    v-for="(column, index) in board.columns" :key="column.id ?? board.value"
                    :style="{ borderTopColor: column.colour ?? '#087085' }"
                    class="w-72 shrink-0 rounded-lg border border-t-4 border-slate-200 bg-slate-50 p-3"
                    @dragover.prevent @drop.prevent="drop(board, column)"
                >
                    <div class="flex items-center justify-between gap-2" :draggable="can_manage_pipelines && column.id !== null" @dragstart.stop="can_manage_pipelines && column.id !== null && (drag = { type: 'stage', id: column.id, board: board.value })" @dragend="drag = null">
                        <h3 class="min-w-0 break-words font-semibold" :class="{ underline: column.is_default }" :title="column.is_default ? 'Default pipeline' : undefined">{{ column.name }} <span class="text-xs text-slate-500">{{ column.total }}</span></h3>
                        <div v-if="can_manage_pipelines && column.id !== null" class="flex shrink-0 items-center text-slate-600">
                            <button type="button" aria-label="Move pipeline left" :disabled="index === 0 || busy" class="p-1 disabled:opacity-30" @click="replacePosition(board, column.id, index - 1)"><ChevronLeft :size="15" /></button>
                            <button type="button" aria-label="Move pipeline right" :disabled="index === board.columns.length - 1 || busy" class="p-1 disabled:opacity-30" @click="replacePosition(board, column.id, index + 1)"><ChevronRight :size="15" /></button>
                            <button type="button" aria-label="Edit pipeline" class="p-1" @click="editStage(board, column)"><Pencil :size="15" /></button>
                            <button type="button" aria-label="Delete pipeline" class="p-1" @click="confirmation = { type: 'delete', id: column.id, name: column.name }"><Trash2 :size="15" /></button>
                        </div>
                    </div>
                    <div class="mt-3 min-h-10 space-y-2">
                        <article
                            v-for="card in column.cards" :key="card.id" :draggable="column.id !== null"
                            class="rounded-md border border-slate-200 bg-white p-3 text-sm"
                            @dragstart.stop="drag = { type: 'lead', id: card.id, board: board.value }" @dragend="drag = null"
                            @dragover.prevent @drop.stop.prevent="drop(board, column, card.id)"
                        >
                            <div class="flex flex-wrap items-baseline gap-2">
                                <Link :href="card.url" class="break-words font-semibold text-h2o-900">{{ card.name || 'Unnamed lead' }}</Link>
                                <details v-if="card.note_preview" class="relative text-xs" @dragstart.stop>
                                    <summary class="cursor-pointer font-semibold text-h2o-800" :title="card.note_preview">Note</summary>
                                    <p class="mt-1 whitespace-pre-wrap break-words rounded border bg-white p-2 text-slate-700">{{ card.note_preview }}</p>
                                </details>
                            </div>
                            <div v-if="card.phone || card.registration" class="mt-1 text-slate-600">{{ [card.phone, card.registration].filter(Boolean).join(' · ') }}</div>
                            <div class="mt-2 flex flex-wrap justify-between gap-1 text-xs text-slate-600">
                                <span>{{ card.salesperson || 'Unassigned' }}</span><span>{{ card.date }}</span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                <select v-if="board.columns.length > 1" aria-label="Move lead to pipeline" class="w-full rounded border border-slate-300 bg-white p-1" :value="column.id" :disabled="busy" @change="moveLead(card.id, Number(($event.target as HTMLSelectElement).value))">
                                    <option v-for="target in board.columns" :key="target.id ?? ''" :value="target.id">{{ target.name }}</option>
                                </select>
                                <template v-if="board.value === 'active'">
                                    <button type="button" class="font-semibold text-h2o-800" @click="confirmation = { type: 'close', id: card.id, name: card.name }">Close</button>
                                    <button v-if="!card.has_contact" type="button" class="font-semibold text-h2o-800" @click="confirmation = { type: 'convert', id: card.id, name: card.name }">Convert</button>
                                </template>
                            </div>
                        </article>
                        <button v-if="column.cards.length < column.total && column.cards.length < 5000" type="button" class="h2o-button-secondary w-full" :disabled="filters.processing" @click="loadMore(board, column)">Show more ({{ column.total - column.cards.length }} left)</button>
                    </div>
                </section>
            </div>
        </section>

        <ConfirmDialog :open="editor !== null" :title="editor?.id ? 'Edit lead pipeline' : 'Add lead pipeline'" description="Set the name, board and colour for this column." confirm-label="Save pipeline" :processing="stageForm.processing" @close="editor = null" @confirm="saveStage">
            <div class="grid gap-3">
                <label class="text-sm font-medium">Name <input v-model="stageForm.name" maxlength="100" class="h2o-field mt-1 w-full"></label>
                <label class="text-sm font-medium">Board <select v-model="stageForm.board" class="h2o-field mt-1 w-full"><option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option></select></label>
                <label class="text-sm font-medium">Colour <input type="color" :value="stageForm.colour || '#087085'" class="ml-2" @input="stageForm.colour = ($event.target as HTMLInputElement).value"></label>
                <label class="flex items-center gap-2 text-sm font-medium"><input v-model="stageForm.is_default" type="checkbox"> Default pipeline for this board</label>
                <p v-for="(message, field) in stageForm.errors" :key="field" role="alert" class="h2o-error">{{ message }}</p>
            </div>
        </ConfirmDialog>
        <ConfirmDialog :open="confirmation !== null" :title="confirmation?.type === 'delete' ? 'Delete lead pipeline' : confirmation?.type === 'close' ? 'Close lead' : 'Convert lead'" :description="confirmation?.type === 'delete' ? 'Leads in this pipeline will move to another pipeline on this board or become unassigned.' : (confirmation?.name ?? '')" :confirm-label="confirmation?.type === 'delete' ? 'Delete pipeline' : confirmation?.type === 'close' ? 'Close lead' : 'Convert lead'" :processing="busy" :danger="confirmation?.type === 'delete'" @close="confirmation = null; error = ''" @confirm="confirm">
            <p v-if="error" role="alert" class="h2o-error">{{ error }}</p>
        </ConfirmDialog>
    </DealerLayout>
</template>
