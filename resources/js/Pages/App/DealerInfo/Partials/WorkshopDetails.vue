<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Clock3, Coffee, Plus, Save, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';

interface DayHours {
    open: number;
    closed: number;
}

type DayKey = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';
type WeekHours = Record<DayKey, DayHours>;
type OpeningWeeks = Record<string, WeekHours>;

interface TechnicianBreak {
    id?: number;
    day: number;
    start_time: string;
    end_time: string;
}

const props = defineProps<{
    workshop: {
        opening_weeks: OpeningWeeks;
        breaks: TechnicianBreak[];
    };
    actions: {
        hours_update_url: string;
        breaks_update_url: string;
    };
}>();

const days: { key: DayKey; label: string; value: number }[] = [
    { key: 'mon', label: 'Monday', value: 1 },
    { key: 'tue', label: 'Tuesday', value: 2 },
    { key: 'wed', label: 'Wednesday', value: 3 },
    { key: 'thu', label: 'Thursday', value: 4 },
    { key: 'fri', label: 'Friday', value: 5 },
    { key: 'sat', label: 'Saturday', value: 6 },
    { key: 'sun', label: 'Sunday', value: 7 },
];
const hourOptions = Array.from({ length: 97 }, (_, index) => index / 4);

const blankWeek = (): WeekHours => Object.fromEntries(
    days.map((day) => [day.key, { open: 0, closed: 0 }]),
) as WeekHours;

const parseDate = (value: string): Date => new Date(`${value}T00:00:00Z`);
const isoDate = (date: Date): string => date.toISOString().slice(0, 10);
const addDays = (value: string, amount: number): string => {
    const date = parseDate(value);
    date.setUTCDate(date.getUTCDate() + amount);
    return isoDate(date);
};
const mondayFor = (date: Date): string => {
    const copy = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()));
    copy.setUTCDate(copy.getUTCDate() - ((copy.getUTCDay() + 6) % 7));
    return isoDate(copy);
};
const thisMonday = (): string => {
    const now = new Date();
    return mondayFor(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())));
};
const cloneWeek = (week?: WeekHours): WeekHours => Object.fromEntries(
    days.map((day) => [day.key, {
        open: Number(week?.[day.key]?.open ?? 0),
        closed: Number(week?.[day.key]?.closed ?? 0),
    }]),
) as WeekHours;

const currentWeek = ref(thisMonday());
const scheduleBaseline = ref('');
const scheduleForm = useForm<{ week_start: string; hours: WeekHours; carry_over: boolean }>({
    week_start: currentWeek.value,
    hours: cloneWeek(props.workshop.opening_weeks[currentWeek.value]),
    carry_over: false,
});

const hydrateWeek = (week: string): void => {
    currentWeek.value = week;
    scheduleForm.week_start = week;
    scheduleForm.hours = cloneWeek(props.workshop.opening_weeks[week]);
    scheduleForm.carry_over = false;
    scheduleForm.clearErrors();
    scheduleBaseline.value = JSON.stringify(scheduleForm.hours);
};
hydrateWeek(currentWeek.value);

const scheduleDirty = computed(() => (
    scheduleForm.carry_over || JSON.stringify(scheduleForm.hours) !== scheduleBaseline.value
));

const weekLabel = computed(() => {
    const start = parseDate(currentWeek.value);
    const end = parseDate(addDays(currentWeek.value, 6));
    const formatter = new Intl.DateTimeFormat('en-IE', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
    return `${formatter.format(start)} - ${formatter.format(end)}`;
});

const datedDayLabel = (dayIndex: number): string => {
    const date = parseDate(addDays(currentWeek.value, dayIndex));
    return new Intl.DateTimeFormat('en-IE', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(date);
};

const netHours = (hours: DayHours): number => Math.max(0, Number(hours.open) - Number(hours.closed));

const monthTotals = computed(() => {
    const selected = parseDate(currentWeek.value);
    const first = new Date(Date.UTC(selected.getUTCFullYear(), selected.getUTCMonth(), 1));
    const last = new Date(Date.UTC(selected.getUTCFullYear(), selected.getUTCMonth() + 1, 0));
    let open = 0;
    let closed = 0;

    for (const date = new Date(first); date <= last; date.setUTCDate(date.getUTCDate() + 1)) {
        const week = mondayFor(date);
        const day = days[(date.getUTCDay() + 6) % 7].key;
        const source = week === currentWeek.value
            ? scheduleForm.hours
            : props.workshop.opening_weeks[week];

        open += Number(source?.[day]?.open ?? 0);
        closed += Number(source?.[day]?.closed ?? 0);
    }

    return {
        label: new Intl.DateTimeFormat('en-IE', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(first),
        open,
        closed,
        total: Math.max(0, open - closed),
    };
});

const moveWeek = (amount: number): void => {
    if (scheduleDirty.value && !window.confirm('Discard unsaved workshop hour changes?')) return;
    hydrateWeek(addDays(currentWeek.value, amount * 7));
};

const saveHours = (): void => {
    scheduleForm.put(props.actions.hours_update_url, {
        preserveScroll: true,
        onSuccess: () => nextTick(() => hydrateWeek(currentWeek.value)),
    });
};

const breakForm = useForm<{ breaks: TechnicianBreak[] }>({
    breaks: props.workshop.breaks.map((period) => ({
        id: period.id,
        day: period.day,
        start_time: period.start_time,
        end_time: period.end_time,
    })),
});
const breakBaseline = ref(JSON.stringify(breakForm.breaks));
const breaksDirty = computed(() => JSON.stringify(breakForm.breaks) !== breakBaseline.value);
const breaksForDay = (day: number): TechnicianBreak[] => breakForm.breaks.filter((period) => period.day === day);
const addBreak = (day: number): void => {
    breakForm.breaks.push({ day, start_time: '11:00', end_time: '11:15' });
};
const removeBreak = (period: TechnicianBreak): void => {
    const index = breakForm.breaks.indexOf(period);
    if (index >= 0) breakForm.breaks.splice(index, 1);
};
const saveBreaks = (): void => {
    breakForm.put(props.actions.breaks_update_url, {
        preserveScroll: true,
        onSuccess: () => nextTick(() => {
            breakForm.breaks = props.workshop.breaks.map((period) => ({
                id: period.id,
                day: period.day,
                start_time: period.start_time,
                end_time: period.end_time,
            }));
            breakBaseline.value = JSON.stringify(breakForm.breaks);
        }),
    });
};
const firstScheduleError = computed(() => Object.values(scheduleForm.errors)[0]);
const firstBreakError = computed(() => Object.values(breakForm.errors)[0]);
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
            <Clock3 :size="19" class="text-h2o-800" />
            <h2 class="font-bold text-slate-900">Workshop details</h2>
        </div>

        <div class="p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="font-bold text-slate-900">Workshop opening time</h3>
                    <p class="mt-1 text-sm text-slate-500">Set available and closed hours for the selected week.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="grid size-9 place-items-center rounded-md border border-slate-300 text-slate-700 hover:bg-slate-50" aria-label="Previous week" @click="moveWeek(-1)"><ChevronLeft :size="18" /></button>
                    <div class="min-w-48 text-center text-sm font-bold text-slate-800">{{ weekLabel }}</div>
                    <button type="button" class="grid size-9 place-items-center rounded-md border border-slate-300 text-slate-700 hover:bg-slate-50" aria-label="Next week" @click="moveWeek(1)"><ChevronRight :size="18" /></button>
                </div>
            </div>

            <div class="mt-5 overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-[840px] w-full table-fixed text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="w-28 px-3 py-3">Hours</th>
                            <th v-for="(day, index) in days" :key="day.key" class="px-2 py-3 text-center">{{ datedDayLabel(index) }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr>
                            <th class="px-3 py-3 text-left font-bold text-emerald-700">Open</th>
                            <td v-for="day in days" :key="`${day.key}-open`" class="px-2 py-3">
                                <select v-model.number="scheduleForm.hours[day.key].open" class="h2o-field w-full text-center">
                                    <option v-for="option in hourOptions" :key="option" :value="option">{{ option.toFixed(2) }}</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th class="px-3 py-3 text-left font-bold text-red-700">Closed</th>
                            <td v-for="day in days" :key="`${day.key}-closed`" class="px-2 py-3">
                                <select v-model.number="scheduleForm.hours[day.key].closed" class="h2o-field w-full text-center">
                                    <option v-for="option in hourOptions" :key="option" :value="option">{{ option.toFixed(2) }}</option>
                                </select>
                            </td>
                        </tr>
                        <tr class="bg-slate-50">
                            <th class="px-3 py-3 text-left font-bold text-slate-700">Total</th>
                            <td v-for="day in days" :key="`${day.key}-total`" class="px-2 py-3 text-center font-bold text-slate-800">{{ netHours(scheduleForm.hours[day.key]).toFixed(2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-4 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <label class="flex items-center gap-3">
                        <input v-model="scheduleForm.carry_over" type="checkbox" class="rounded border-slate-300 text-h2o-800">
                        <span class="text-sm font-semibold text-slate-700">Carry open hours over to future weeks</span>
                    </label>
                    <p class="mt-1 text-xs text-slate-500">Copies only Open hours from the following week through the end of the selected year.</p>
                </div>
                <div class="grid grid-cols-3 gap-3 rounded-lg bg-slate-50 px-4 py-3 text-sm">
                    <div><div class="text-xs font-bold uppercase text-slate-500">{{ monthTotals.label }} open</div><div class="mt-1 font-bold text-slate-900">{{ monthTotals.open.toFixed(2) }} hrs</div></div>
                    <div><div class="text-xs font-bold uppercase text-slate-500">Closed</div><div class="mt-1 font-bold text-slate-900">{{ monthTotals.closed.toFixed(2) }} hrs</div></div>
                    <div><div class="text-xs font-bold uppercase text-slate-500">Total</div><div class="mt-1 font-bold text-h2o-800">{{ monthTotals.total.toFixed(2) }} hrs</div></div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                <span v-if="firstScheduleError" class="mr-auto text-sm font-semibold text-red-600">{{ firstScheduleError }}</span>
                <button v-if="scheduleDirty" type="button" class="h2o-button-secondary" :disabled="scheduleForm.processing" @click="hydrateWeek(currentWeek)">Cancel changes</button>
                <button type="button" class="h2o-button-primary" :disabled="scheduleForm.processing || !scheduleDirty" @click="saveHours"><Save :size="17" /> {{ scheduleForm.processing ? 'Saving...' : 'Save hours' }}</button>
            </div>
        </div>

        <div class="border-t border-slate-200 p-5">
            <div class="flex items-center gap-3">
                <Coffee :size="18" class="text-h2o-800" />
                <div>
                    <h3 class="font-bold text-slate-900">Technician break times</h3>
                    <p class="mt-1 text-sm text-slate-500">These recurring breaks are used when workshop availability is calculated.</p>
                </div>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="day in days" :key="day.value" class="rounded-lg border border-slate-200 p-4">
                    <div class="font-bold text-slate-900">{{ day.label }}</div>
                    <div class="mt-3 space-y-3">
                        <div v-for="(period, periodIndex) in breaksForDay(day.value)" :key="period.id ?? `${day.value}-${periodIndex}`" class="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
                            <div><label class="h2o-label">Start</label><input v-model="period.start_time" type="time" class="h2o-field mt-1 w-full"></div>
                            <div><label class="h2o-label">End</label><input v-model="period.end_time" type="time" class="h2o-field mt-1 w-full"></div>
                            <button type="button" class="mb-0.5 grid size-9 place-items-center rounded-md text-red-600 hover:bg-red-50" aria-label="Remove break" @click="removeBreak(period)"><Trash2 :size="16" /></button>
                        </div>
                        <div v-if="!breaksForDay(day.value).length" class="text-sm text-slate-400">No breaks.</div>
                    </div>
                    <button type="button" class="mt-3 inline-flex items-center gap-1.5 text-sm font-bold text-h2o-800 hover:text-h2o-950" @click="addBreak(day.value)"><Plus :size="16" /> Add break</button>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                <span v-if="firstBreakError" class="mr-auto text-sm font-semibold text-red-600">{{ firstBreakError }}</span>
                <button type="button" class="h2o-button-primary" :disabled="breakForm.processing || !breaksDirty" @click="saveBreaks"><Save :size="17" /> {{ breakForm.processing ? 'Saving...' : 'Save break times' }}</button>
            </div>
        </div>
    </section>
</template>
