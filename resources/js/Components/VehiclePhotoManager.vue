<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import type { PhotoCollection } from '../Pages/App/Uploader/types';

const props = defineProps<{ photos: PhotoCollection; url: string }>();
const order = ref([...props.photos.items]);
const upload = useForm({ photos: [] as File[] });
const edit = useForm({ revision: props.photos.revision, operation: 'order', names: [] as string[] });
const dragging = ref<number | null>(null);
const removing = ref<string[] | null>(null);
const busy = computed(() => upload.processing || edit.processing);
const input = ref<HTMLInputElement | null>(null);
const errors = computed(() => [...Object.values(upload.errors), ...Object.values(edit.errors)]);
watch(() => props.photos, (value) => { order.value = [...value.items]; edit.revision = value.revision; });
const add = (event: Event): void => {
    const target = event.target as HTMLInputElement;
    upload.photos = Array.from(target.files ?? []);
    if (!upload.photos.length) return;
    upload.clearErrors();
    if (upload.photos.length > 20 || upload.photos.length + props.photos.items.length > 100) {
        upload.setError('photos', 'Select up to 20 photos per upload, with at most 100 photos per vehicle.');
        target.value = '';
        return;
    }
    if (upload.photos.some((file) => file.size > 5 * 1024 * 1024)) {
        upload.setError('photos', 'Each photo must be no larger than 5 MB.');
        target.value = '';
        return;
    }
    upload.post(props.url, { forceFormData: true, preserveScroll: true, onSuccess: () => { upload.reset(); }, onFinish: () => { target.value = ''; } });
};
const saveOrder = (): void => {
    if (busy.value) return;
    edit.clearErrors(); edit.operation = 'order'; edit.names = order.value.map((photo) => photo.name); edit.revision = props.photos.revision;
    edit.patch(props.url, { preserveScroll: true, onError: () => { order.value = [...props.photos.items]; } });
};
const move = (from: number, to: number): void => {
    if (busy.value || from === to || to < 0 || to >= order.value.length) return;
    const [photo] = order.value.splice(from, 1);
    if (!photo) return;
    order.value.splice(to, 0, photo); saveOrder();
};
const drop = (to: number): void => { if (dragging.value !== null) move(dragging.value, to); dragging.value = null; };
const remove = (): void => {
    if (busy.value || !removing.value) return;
    edit.clearErrors(); edit.operation = 'remove'; edit.names = removing.value; edit.revision = props.photos.revision;
    edit.patch(props.url, { preserveScroll: true, onSuccess: () => { removing.value = null; } });
};
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b p-5"><h2 class="font-bold">Vehicle Photos</h2><span class="text-sm text-slate-500">{{ photos.items.length }} / 100</span></div>
        <div class="space-y-4 p-5">
            <img v-if="order[0]?.url" :src="order[0].url" alt="Vehicle main photo" class="max-h-96 w-full rounded-lg bg-slate-50 object-contain">
            <div v-else class="grid h-52 place-items-center rounded-lg bg-slate-50 text-slate-400">No main photo</div>
            <div class="flex flex-wrap items-center gap-2">
                <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" aria-label="Upload vehicle photos" :disabled="busy" @change="add">
                <button class="h2o-button-primary" :disabled="busy || photos.items.length >= 100" @click="input?.click()">{{ upload.processing ? 'Uploading...' : 'Upload Photos' }}</button>
                <button class="h2o-button-secondary" :disabled="busy || !photos.items.length" @click="removing = photos.items.map(photo => photo.name)">Delete All Photos</button>
            </div>
            <p class="text-xs text-slate-500">JPEG, PNG or WebP, up to 5 MB each. Select up to 20 photos per upload. Drag to reorder; the first photo is the main image.</p>
            <progress v-if="upload.progress" :value="upload.progress.percentage" max="100" class="w-full" aria-label="Photo upload progress" />
            <div v-if="errors.length" role="alert" class="space-y-1 text-sm text-red-700"><p v-for="error in errors" :key="error">{{ error }}</p><button class="h2o-button-secondary" :disabled="busy" @click="router.reload()">Reload page</button></div>
            <ol class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                <li v-for="(photo, index) in order" :key="photo.name" :draggable="!busy" class="rounded-lg border p-2" :class="index === 0 ? 'border-h2o-700 bg-h2o-50' : 'border-slate-200'" @dragstart="dragging = index" @dragend="dragging = null" @dragover.prevent @drop.prevent="drop(index)">
                    <img v-if="photo.url" :src="photo.url" :alt="`Vehicle photo ${index + 1}`" class="h-24 w-full rounded object-cover" draggable="false"><div v-else class="grid h-24 place-items-center text-xs text-slate-400">Photo unavailable</div>
                    <div class="my-2 text-xs font-semibold">{{ index === 0 ? 'Main photo' : `Photo ${index + 1}` }}</div>
                    <div class="flex flex-wrap gap-2 text-xs font-semibold text-h2o-800">
                        <button :disabled="busy || index === 0" aria-label="Move photo earlier" @click="move(index, index - 1)">←</button><button :disabled="busy || index === order.length - 1" aria-label="Move photo later" @click="move(index, index + 1)">→</button>
                        <button v-if="index > 0" :disabled="busy" @click="move(index, 0)">Make main</button><button :disabled="busy" class="text-red-700" @click="removing = [photo.name]">Delete</button>
                    </div>
                </li>
            </ol>
        </div>
    </section>
    <ConfirmDialog :open="removing !== null" title="Delete vehicle photos" :description="`Remove ${removing?.length ?? 0} photo(s) from this vehicle?`" confirm-label="Delete Photos" :processing="edit.processing" danger @close="removing = null" @confirm="remove" />
</template>
