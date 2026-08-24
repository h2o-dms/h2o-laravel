<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, ArrowUp, GripVertical, Pencil, Plus, Save, Wrench } from '@lucide/vue';
import { ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Technician {
    id: number;
    name: string;
    email: string;
    colour: string | null;
    has_pin: boolean;
    edit_url: string;
}

const props = defineProps<{
    technicians: Technician[];
    action: string;
    create_url: string;
}>();

const ordered = ref([...props.technicians]);
const form = useForm<{ user_ids: number[] }>({ user_ids: ordered.value.map((technician) => technician.id) });

const move = (index: number, direction: -1 | 1): void => {
    const target = index + direction;

    if (target < 0 || target >= ordered.value.length) {
        return;
    }

    const next = [...ordered.value];
    [next[index], next[target]] = [next[target], next[index]];
    ordered.value = next;
    form.user_ids = next.map((technician) => technician.id);
};

const submit = (): void => {
    form.patch(props.action, { preserveScroll: true });
};
</script>

<template>
    <Head title="Technicians" />

    <DealerLayout>
        <Link href="/app/manage/users" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to users</Link>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div>
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / Users</div>
            <h1 class="text-2xl font-bold text-slate-950">Technicians</h1>
            <p class="mt-1 text-sm text-slate-500">Manage workshop technicians and the order used by schedules and selectors.</p>
            </div>
            <Link :href="create_url" class="h2o-button-primary"><Plus :size="17" /> Add technician</Link>
        </div>

        <form class="mt-6 max-w-3xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Active technicians</h2></div>
                <div v-if="ordered.length" class="divide-y divide-slate-100">
                    <div v-for="(technician, index) in ordered" :key="technician.id" class="flex items-center gap-3 px-4 py-3 sm:px-5">
                        <GripVertical :size="18" class="shrink-0 text-slate-300" />
                        <div class="grid size-9 shrink-0 place-items-center rounded-md text-xs font-bold text-white" :style="{ backgroundColor: technician.colour || '#086575' }">{{ index + 1 }}</div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-bold text-slate-900">{{ technician.name }}</div>
                            <div class="truncate text-xs text-slate-500">{{ technician.email }} | PIN {{ technician.has_pin ? 'configured' : 'not configured' }}</div>
                        </div>
                        <div class="flex gap-1">
                            <Link :href="technician.edit_url" class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-h2o-300 hover:text-h2o-800" title="Edit technician"><Pencil :size="17" /></Link>
                            <button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 disabled:opacity-30" title="Move up" :disabled="index === 0" @click="move(index, -1)"><ArrowUp :size="17" /></button>
                            <button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 disabled:opacity-30" title="Move down" :disabled="index === ordered.length - 1" @click="move(index, 1)"><ArrowDown :size="17" /></button>
                        </div>
                    </div>
                </div>
                <div v-else class="px-5 py-14 text-center">
                    <Wrench class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No active technicians</div>
                </div>
            </section>
            <div v-if="ordered.length" class="mt-5 flex items-center gap-3">
                <button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : 'Save order' }}</button>
                <Link href="/app/manage/users" class="h2o-button-secondary">Cancel</Link>
            </div>
            <div v-if="form.errors.user_ids" class="mt-3 text-sm text-red-600">{{ form.errors.user_ids }}</div>
        </form>
    </DealerLayout>
</template>
