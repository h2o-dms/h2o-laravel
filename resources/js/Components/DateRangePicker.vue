<script setup lang="ts">
import { CalendarDays, ChevronLeft, ChevronRight, X } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = withDefaults(defineProps<{ title?: string }>(), { title: 'Sale date range' });

const from = defineModel<string>('from', { required: true });
const to = defineModel<string>('to', { required: true });
const emit = defineEmits<{ change: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
const draftFrom = ref('');
const draftTo = ref('');
const selectingEnd = ref(false);
const month = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const isoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const parseDate = (date: string): Date => {
    const [year, month, day] = date.split('-').map(Number);
    return new Date(year, month - 1, day);
};
const formatDate = (date: string): string => new Intl.DateTimeFormat('en-IE').format(parseDate(date));
const label = computed(() => {
    if (from.value && to.value) return `${formatDate(from.value)} – ${formatDate(to.value)}`;
    if (from.value) return `From ${formatDate(from.value)}`;
    if (to.value) return `Until ${formatDate(to.value)}`;
    return props.title;
});
const monthLabel = computed(() => new Intl.DateTimeFormat('en-IE', { month: 'long', year: 'numeric' }).format(month.value));
const days = computed(() => {
    const firstWeekday = (month.value.getDay() + 6) % 7;
    const count = new Date(month.value.getFullYear(), month.value.getMonth() + 1, 0).getDate();
    return Array.from({ length: Math.ceil((firstWeekday + count) / 7) * 7 }, (_, index) => {
        const day = index - firstWeekday + 1;
        return day > 0 && day <= count ? isoDate(new Date(month.value.getFullYear(), month.value.getMonth(), day)) : null;
    });
});
const open = (): void => {
    draftFrom.value = from.value;
    draftTo.value = to.value;
    selectingEnd.value = Boolean(from.value && !to.value);
    const date = from.value || to.value;
    const initial = date ? parseDate(date) : new Date();
    month.value = new Date(initial.getFullYear(), initial.getMonth(), 1);
    dialog.value?.showModal();
};
const moveMonth = (offset: number): void => {
    month.value = new Date(month.value.getFullYear(), month.value.getMonth() + offset, 1);
};
const selectDate = (date: string): void => {
    if (!selectingEnd.value) {
        draftFrom.value = date;
        draftTo.value = '';
        selectingEnd.value = true;
        return;
    }
    const start = draftFrom.value;
    draftFrom.value = date < start ? date : start;
    draftTo.value = date < start ? start : date;
    selectingEnd.value = false;
};
const apply = (): void => {
    from.value = draftFrom.value;
    to.value = draftTo.value;
    dialog.value?.close();
    emit('change');
};
const clear = (): void => {
    from.value = '';
    to.value = '';
    dialog.value?.close();
    emit('change');
};
const inRange = (date: string): boolean => Boolean(draftFrom.value && draftTo.value && date > draftFrom.value && date < draftTo.value);
const endpoint = (date: string): boolean => date === draftFrom.value || date === draftTo.value;
</script>

<template>
    <button type="button" class="h2o-field flex w-full items-center gap-2 text-left" aria-haspopup="dialog" :aria-label="`${title}: ${label}`" @click="open">
        <CalendarDays :size="17" class="shrink-0 text-slate-400" />
        <span class="truncate" :class="from || to ? 'text-slate-900' : 'text-slate-500'">{{ label }}</span>
    </button>

    <Teleport to="body">
        <dialog ref="dialog" :aria-label="`Select ${title.toLowerCase()}`" class="m-auto w-[calc(100%_-_2rem)] max-w-sm rounded-lg border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/40" @click="($event.target === dialog) && dialog?.close()">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 p-4">
                <div><h2 class="font-bold">{{ title }}</h2><p class="mt-1 text-sm text-slate-500">Select the start date, then the end date.</p></div>
                <button type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" aria-label="Close date range" @click="dialog?.close()"><X :size="19" /></button>
            </div>
            <div class="p-4">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <button type="button" class="rounded-md border border-slate-200 p-2 hover:bg-slate-50" aria-label="Previous month" @click="moveMonth(-1)"><ChevronLeft :size="18" /></button>
                    <div class="font-semibold" aria-live="polite">{{ monthLabel }}</div>
                    <button type="button" class="rounded-md border border-slate-200 p-2 hover:bg-slate-50" aria-label="Next month" @click="moveMonth(1)"><ChevronRight :size="18" /></button>
                </div>
                <div class="grid grid-cols-7 text-center text-xs font-semibold text-slate-500"><span v-for="day in weekdays" :key="day" class="py-2">{{ day }}</span></div>
                <div class="grid grid-cols-7 gap-y-1">
                    <template v-for="(day, index) in days" :key="day || `empty-${index}`">
                        <button v-if="day" type="button" class="min-h-10 rounded-md text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-h2o-700" :class="endpoint(day) ? 'bg-h2o-800 font-bold text-white' : inRange(day) ? 'bg-h2o-50 text-h2o-900' : 'hover:bg-slate-100'" :aria-label="formatDate(day)" :aria-pressed="endpoint(day) || inRange(day)" :aria-current="day === isoDate(new Date()) ? 'date' : undefined" @click="selectDate(day)">{{ Number(day.slice(-2)) }}</button>
                        <span v-else />
                    </template>
                </div>
                <p class="mt-4 min-h-5 text-center text-sm text-slate-600" aria-live="polite">{{ draftFrom ? `${formatDate(draftFrom)} – ${draftTo ? formatDate(draftTo) : 'Select end date'}` : 'Select start date' }}</p>
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 p-4">
                <button type="button" class="text-sm font-semibold text-slate-600 hover:text-slate-900" @click="clear">Clear dates</button>
                <div class="flex gap-2"><button type="button" class="h2o-button-secondary" @click="dialog?.close()">Cancel</button><button type="button" class="h2o-button-primary" :disabled="!draftFrom || !draftTo" @click="apply">Apply range</button></div>
            </div>
        </dialog>
    </Teleport>
</template>
