<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Archive, ArrowLeft, CheckCircle2, RotateCcw, Save } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface PipelineFormData {
    id: number;
    name: string;
    is_default: boolean;
    status: 'active' | 'inactive';
    job_status: string;
    job_cards: number;
    created_by: string | null;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    job_card_pipeline: PipelineFormData | null;
    action: string;
    actions: {
        can_update: boolean;
        archive_url?: string | null;
        restore_url?: string | null;
    };
}>();

const form = useForm({
    name: props.job_card_pipeline?.name ?? '',
    is_default: props.job_card_pipeline?.is_default ?? false,
});
const archiveDialogOpen = ref(false);
const archiveForm = useForm({});
const restoreForm = useForm({});
const canSave = props.mode === 'create' || props.actions.can_update;

const submit = (): void => {
    if (!canSave) {
        return;
    }

    if (props.mode === 'create') {
        form.post(props.action);
        return;
    }

    form.put(props.action);
};

const archivePipeline = (): void => {
    if (!props.actions.archive_url) {
        return;
    }

    archiveForm.patch(props.actions.archive_url, {
        onSuccess: () => {
            archiveDialogOpen.value = false;
        },
    });
};

const restorePipeline = (): void => {
    if (props.actions.restore_url) {
        restoreForm.patch(props.actions.restore_url);
    }
};
</script>

<template>
    <Head :title="mode === 'create' ? 'New Job Card Pipeline' : job_card_pipeline?.name" />
    <DealerLayout>
        <Link href="/app/manage/job-card-pipelines" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to job card pipelines
        </Link>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">{{ mode === 'create' ? 'New Job Card Pipeline' : job_card_pipeline?.name }}</h1>
                <p class="mt-1 text-sm text-slate-500">Configure a dealer-specific stage for active job cards.</p>
            </div>
            <div v-if="job_card_pipeline" class="flex flex-wrap gap-2">
                <button v-if="actions.restore_url" type="button" class="h2o-button-secondary" :disabled="restoreForm.processing" @click="restorePipeline">
                    <RotateCcw :size="17" />
                    Restore pipeline
                </button>
                <button v-if="actions.archive_url" type="button" class="h2o-button-secondary border-red-200 text-red-700 hover:border-red-300 hover:text-red-800" @click="archiveDialogOpen = true">
                    <Archive :size="17" />
                    Archive pipeline
                </button>
            </div>
        </div>

        <div v-if="job_card_pipeline?.status === 'inactive'" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            This pipeline is inactive. Existing job cards keep their historical pipeline reference.
        </div>

        <form class="mt-5 max-w-3xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="font-bold text-slate-900">Pipeline details</h2>
                </div>
                <div class="grid gap-5 p-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="pipeline-name" class="h2o-label">Name *</label>
                        <input id="pipeline-name" v-model="form.name" type="text" maxlength="100" class="h2o-field mt-1 w-full" :disabled="!canSave" autofocus>
                        <span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span>
                    </div>
                    <div>
                        <div class="h2o-label">Used for</div>
                        <div class="mt-1 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700">Active job cards</div>
                    </div>
                    <div>
                        <div class="h2o-label">Historical use</div>
                        <div class="mt-1 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700">{{ job_card_pipeline?.job_cards ?? 0 }} job cards</div>
                    </div>
                    <label class="flex items-start gap-3 rounded-md border border-slate-200 p-4 sm:col-span-2" :class="canSave && !job_card_pipeline?.is_default ? 'cursor-pointer hover:border-h2o-300' : ''">
                        <input v-model="form.is_default" type="checkbox" class="mt-0.5 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500" :disabled="!canSave || job_card_pipeline?.is_default">
                        <span>
                            <span class="flex items-center gap-2 text-sm font-bold text-slate-900"><CheckCircle2 :size="17" /> Default pipeline</span>
                            <span class="mt-1 block text-xs leading-5 text-slate-500">New job cards use the default pipeline automatically. To replace the current default, select another pipeline and set it as default.</span>
                        </span>
                    </label>
                </div>
            </section>

            <div class="mt-5 flex flex-wrap justify-end gap-3">
                <Link href="/app/manage/job-card-pipelines" class="h2o-button-secondary">Cancel</Link>
                <button v-if="canSave" type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="17" />
                    {{ form.processing ? 'Saving...' : 'Save pipeline' }}
                </button>
            </div>
        </form>

        <ConfirmDialog
            :open="archiveDialogOpen"
            title="Archive pipeline"
            description="Existing job cards will keep this pipeline. If it is the default, another active pipeline will be promoted automatically."
            confirm-label="Archive pipeline"
            :processing="archiveForm.processing"
            danger
            @close="archiveDialogOpen = false"
            @confirm="archivePipeline"
        />
    </DealerLayout>
</template>
