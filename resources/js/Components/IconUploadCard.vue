<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Image, Trash2, Upload } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';

const props = defineProps<{ title: string; description: string; iconUrl: string | null; storeUrl: string; deleteUrl: string; displaySize: number }>();
const form = useForm<{ file: File | null }>({ file: null });
const input = ref<HTMLInputElement | null>(null);
const confirming = ref(false);
const deleting = ref(false);
const upload = (event: Event): void => {
    const field = event.target as HTMLInputElement;
    form.file = field.files?.[0] ?? null;
    if (!form.file) return;
    form.clearErrors();
    form.post(props.storeUrl, { forceFormData: true, preserveScroll: true,
        onFinish: () => { form.file = null; field.value = ''; },
    });
};
const remove = (): void => {
    if (deleting.value) return;
    deleting.value = true;
    router.delete(props.deleteUrl, { preserveScroll: true,
        onFinish: () => { deleting.value = false; confirming.value = false; },
    });
};
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row">
            <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-lg bg-h2o-800 p-2 text-white">
                <img v-if="iconUrl" :src="iconUrl" :alt="title" class="size-full object-contain">
                <Image v-else :size="28" />
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="font-bold text-slate-900">{{ title }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ description }}</p>
                <p class="mt-3 text-sm font-semibold text-slate-800">Recommended: 256 × 256 px, square PNG with a transparent background.</p>
                <p class="mt-1 text-xs leading-5 text-slate-500">PNG, JPG or WebP · Maximum 2 MB · Dimensions from 64 × 64 to 2048 × 2048 px. Displayed at {{ displaySize }} × {{ displaySize }} px with the full image visible.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="h2o-button-secondary" :disabled="form.processing || deleting" @click="input?.click()"><Upload :size="16" /> {{ form.processing ? 'Uploading...' : iconUrl ? 'Replace icon' : 'Upload icon' }}</button>
                    <button v-if="iconUrl" type="button" class="h2o-button-secondary border-red-200 text-red-700" :disabled="form.processing || deleting" @click="confirming = true"><Trash2 :size="16" /> Remove icon</button>
                </div>
                <input ref="input" type="file" accept="image/png,image/jpeg,image/webp" class="hidden" :aria-label="`Upload ${title.toLowerCase()}`" @change="upload">
                <p v-if="form.errors.file" role="alert" class="h2o-error mt-2">{{ form.errors.file }}</p>
            </div>
        </div>
        <ConfirmDialog :open="confirming" :title="`Remove ${title.toLowerCase()}?`" description="The default icon will be displayed after removal." confirm-label="Remove icon" :processing="deleting" danger @close="!deleting && (confirming = false)" @confirm="remove" />
    </section>
</template>
