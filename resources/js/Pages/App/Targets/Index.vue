<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, RotateCcw, Save, Target as TargetIcon, TriangleAlert } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

type TargetCalculation = 'sum' | 'mean' | 'median' | 'mode' | 'min' | 'max';
type TargetType = 'sales' | 'service' | 'stock';
type TargetUnit = 'units' | 'currency' | 'hours' | 'percentage' | 'days';

interface SelectOption {
    value: string;
    label: string;
}

interface TargetMetric {
    id: number;
    name: string;
    type: TargetType;
    type_label: string;
    unit: TargetUnit;
    calculation: TargetCalculation;
    metric_key: string;
    must_match: boolean;
    flip: boolean;
    scopes: string[];
}

interface TargetDimension {
    id: number;
    label: string;
}

interface PersistedTarget {
    id: number;
    month: number;
    user_id: number | null;
    split_id: number;
    value: string;
}

interface TargetRow {
    key: string;
    label: string;
    userId: number | null;
    splitId: number;
    breakdown: boolean;
}

interface TargetSection {
    key: 'overall' | 'split' | 'user';
    label: string;
    rows: TargetRow[];
}

interface TargetChange {
    month: number;
    user_id: number | null;
    split_id: number;
    value: number;
}

const props = defineProps<{
    years: number[];
    types: SelectOption[];
    fields: TargetMetric[];
    selection: {
        year: number;
        type: TargetType;
        field_id: number;
    };
    field: TargetMetric;
    dimensions: {
        split_label: string;
        user_label: string;
        splits: TargetDimension[];
        users: TargetDimension[];
        breakdown_split_ids: number[];
    };
    values: PersistedTarget[];
    currency: string;
    save_url: string;
    can_update: boolean;
}>();

const months = [
    { value: 1, label: 'Jan' },
    { value: 2, label: 'Feb' },
    { value: 3, label: 'Mar' },
    { value: 4, label: 'Apr' },
    { value: 5, label: 'May' },
    { value: 6, label: 'Jun' },
    { value: 7, label: 'Jul' },
    { value: 8, label: 'Aug' },
    { value: 9, label: 'Sep' },
    { value: 10, label: 'Oct' },
    { value: 11, label: 'Nov' },
    { value: 12, label: 'Dec' },
];

const selectedYear = ref(props.selection.year);
const selectedType = ref<TargetType>(props.selection.type);
const selectedFieldId = ref(props.selection.field_id);
const hideEmptyRows = ref(false);
const expandedUsers = ref<Set<number>>(new Set());
const clientError = ref<string | null>(null);
let allowNextVisit = false;

const overallRow: TargetRow = {
    key: 'overall',
    label: `${props.field.name} Target`,
    userId: null,
    splitId: 0,
    breakdown: false,
};
const splitRows: TargetRow[] = props.dimensions.splits.map((split) => ({
    key: `split-${split.id}`,
    label: split.label,
    userId: null,
    splitId: split.id,
    breakdown: false,
}));
const userRows: TargetRow[] = props.dimensions.users.map((user) => ({
    key: `user-${user.id}`,
    label: user.label,
    userId: user.id,
    splitId: 0,
    breakdown: false,
}));
const allBreakdownRows: TargetRow[] = props.dimensions.users.flatMap((user) =>
    props.dimensions.splits.map((split) => ({
        key: `user-${user.id}-split-${split.id}`,
        label: split.label,
        userId: user.id,
        splitId: split.id,
        breakdown: true,
    })),
);
const allRows = [overallRow, ...splitRows, ...userRows, ...allBreakdownRows];
const persistedByCell = new Map(
    props.values.map((target) => [
        `${target.month}|${target.user_id ?? 0}|${target.split_id}`,
        Number(target.value),
    ]),
);
const cellValues = reactive<Record<string, string>>({});
const originalValues = reactive<Record<string, number>>({});

const cellKey = (row: TargetRow, month: number): string => `${month}|${row.userId ?? 0}|${row.splitId}`;

for (const row of allRows) {
    for (const month of months) {
        const key = cellKey(row, month.value);
        const value = persistedByCell.get(key) ?? 0;
        originalValues[key] = value;
        cellValues[key] = String(value);
    }
}

const fieldsForType = computed(() => props.fields.filter((field) => field.type === selectedType.value));
const breakdownSplitIds = computed(() => {
    const used = props.dimensions.splits
        .filter((split) => months.some((month) => numericValue(cellValues[`${month.value}|0|${split.id}`]) !== 0))
        .map((split) => split.id);

    return used.length > 1 ? used : [];
});
const sections = computed<TargetSection[]>(() => [
    { key: 'overall', label: 'Monthly Target', rows: [overallRow] },
    { key: 'split', label: props.dimensions.split_label, rows: splitRows },
    {
        key: 'user',
        label: props.dimensions.user_label,
        rows: userRows.flatMap((userRow) => [
            userRow,
            ...allBreakdownRows.filter((row) =>
                row.userId === userRow.userId && breakdownSplitIds.value.includes(row.splitId)),
        ]),
    },
].filter((section) => section.key === 'overall' || section.rows.length > 0) as TargetSection[]);

const saveForm = useForm<{
    year: number;
    field_id: number;
    targets: TargetChange[];
}>({
    year: props.selection.year,
    field_id: props.selection.field_id,
    targets: [],
});

const numericValue = (value: string | number | undefined): number => {
    const parsed = Number(String(value ?? '').replace(/,/g, ''));
    return Number.isFinite(parsed) ? parsed : 0;
};

const rounded = (value: number): number => props.field.unit === 'units'
    ? Math.round(value)
    : Math.round(value * 100) / 100;

const calculate = (values: number[]): number => {
    const nonZero = values.filter((value) => value !== 0);

    if (nonZero.length === 0) {
        return 0;
    }

    switch (props.field.calculation) {
        case 'mean':
            return nonZero.reduce((total, value) => total + value, 0) / nonZero.length;
        case 'median': {
            const sorted = [...nonZero].sort((first, second) => first - second);
            const middle = Math.floor(sorted.length / 2);
            return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
        }
        case 'mode':
            return [...nonZero].sort((first, second) =>
                nonZero.filter((value) => value === first).length
                - nonZero.filter((value) => value === second).length,
            ).at(-1) ?? 0;
        case 'min':
            return Math.min(...nonZero);
        case 'max':
            return Math.max(...nonZero);
        default:
            return nonZero.reduce((total, value) => total + value, 0);
    }
};

const formatValue = (value: number): string => {
    const normalized = rounded(value);

    if (props.field.unit === 'currency') {
        return new Intl.NumberFormat('en-IE', {
            style: 'currency',
            currency: props.currency || 'EUR',
            maximumFractionDigits: 2,
        }).format(normalized);
    }

    const formatted = new Intl.NumberFormat('en-IE', { maximumFractionDigits: 2 }).format(normalized);

    if (props.field.unit === 'hours') {
        return `${formatted} hrs`;
    }

    if (props.field.unit === 'percentage') {
        return `${formatted}%`;
    }

    if (props.field.unit === 'days') {
        return `${formatted} days`;
    }

    return formatted;
};

const rowValues = (row: TargetRow): number[] => months.map((month) =>
    numericValue(cellValues[cellKey(row, month.value)]),
);
const rowTotal = (row: TargetRow): number => calculate(rowValues(row));
const rowIsEmpty = (row: TargetRow): boolean => rowValues(row).every((value) => value === 0);
const primaryRows = (section: TargetSection): TargetRow[] => section.rows.filter((row) => !row.breakdown);
const sectionMonthTotal = (section: TargetSection, month: number): number => calculate(
    primaryRows(section).map((row) => numericValue(cellValues[cellKey(row, month)])),
);
const sectionGrandTotal = (section: TargetSection): number => {
    if (props.field.calculation === 'sum') {
        return calculate(primaryRows(section).flatMap((row) => rowValues(row)));
    }

    return calculate(months.map((month) => sectionMonthTotal(section, month.value)));
};
const overallValue = (month: number): number => numericValue(cellValues[cellKey(overallRow, month)]);
const valuesMatch = (first: number, second: number): boolean => rounded(first) === rounded(second);
const sectionUsesMonth = (section: TargetSection, month: number): boolean => primaryRows(section).some((row) =>
    numericValue(cellValues[cellKey(row, month)]) !== 0,
);
const sectionMonthMismatch = (section: TargetSection, month: number): boolean => section.key !== 'overall'
    && sectionUsesMonth(section, month)
    && !valuesMatch(sectionMonthTotal(section, month), overallValue(month));
const userBreakdownRows = (row: TargetRow): TargetRow[] => allBreakdownRows.filter((candidate) =>
    candidate.userId === row.userId && breakdownSplitIds.value.includes(candidate.splitId),
);
const userCellMismatch = (row: TargetRow, month: number): boolean => {
    if (row.breakdown || row.userId === null || row.splitId !== 0) {
        return false;
    }

    const values = userBreakdownRows(row).map((child) => numericValue(cellValues[cellKey(child, month)]));

    return values.some((value) => value !== 0)
        && !valuesMatch(calculate(values), numericValue(cellValues[cellKey(row, month)]));
};
const hasMismatch = computed(() => sections.value.some((section) =>
    months.some((month) => sectionMonthMismatch(section, month.value))
    || section.rows.some((row) => months.some((month) => userCellMismatch(row, month.value))),
));

const isCellDirty = (row: TargetRow, month: number): boolean => {
    const key = cellKey(row, month);
    return Math.round(numericValue(cellValues[key]) * 100) !== Math.round(originalValues[key] * 100);
};
const dirtyTargets = computed<TargetChange[]>(() => allRows.flatMap((row) => months
    .filter((month) => isCellDirty(row, month.value))
    .map((month) => ({
        month: month.value,
        user_id: row.userId,
        split_id: row.splitId,
        value: numericValue(cellValues[cellKey(row, month.value)]),
    }))));
const hasChanges = computed(() => dirtyTargets.value.length > 0);
const errorMessages = computed(() => [...new Set(Object.values(saveForm.errors))]);

const normalizeCell = (row: TargetRow, month: number): void => {
    const key = cellKey(row, month);
    cellValues[key] = String(Math.round(numericValue(cellValues[key]) * 100) / 100);
    clientError.value = null;
};

const toggleUser = (userId: number): void => {
    const next = new Set(expandedUsers.value);
    next.has(userId) ? next.delete(userId) : next.add(userId);
    expandedUsers.value = next;
};

const rowVisible = (row: TargetRow): boolean => {
    if (hideEmptyRows.value && rowIsEmpty(row)) {
        return false;
    }

    return !row.breakdown || (row.userId !== null && expandedUsers.value.has(row.userId));
};

const hasUserBreakdown = (row: TargetRow): boolean => row.userId !== null
    && row.splitId === 0
    && userBreakdownRows(row).length > 0;

const resetSelections = (): void => {
    selectedYear.value = props.selection.year;
    selectedType.value = props.selection.type;
    selectedFieldId.value = props.selection.field_id;
};

const visitSelection = (year: number, type: TargetType, fieldId: number): void => {
    if (hasChanges.value && !window.confirm('You have unsaved target changes. Leave without saving?')) {
        resetSelections();
        return;
    }

    allowNextVisit = true;
    router.get('/app/manage/targets', { year, type, field: fieldId }, {
        preserveState: false,
        replace: true,
    });
};

const changeYear = (): void => visitSelection(selectedYear.value, selectedType.value, selectedFieldId.value);
const changeType = (): void => {
    const firstField = props.fields.find((field) => field.type === selectedType.value);
    selectedFieldId.value = firstField?.id ?? props.selection.field_id;
    visitSelection(selectedYear.value, selectedType.value, selectedFieldId.value);
};
const changeField = (): void => visitSelection(selectedYear.value, selectedType.value, selectedFieldId.value);

const discardChanges = (): void => {
    if (hasChanges.value && !window.confirm('Discard all unsaved target changes?')) {
        return;
    }

    for (const [key, value] of Object.entries(originalValues)) {
        cellValues[key] = String(value);
    }

    clientError.value = null;
    saveForm.clearErrors();
};

const submit = (): void => {
    clientError.value = null;

    if (!hasChanges.value) {
        return;
    }

    if (props.field.must_match && hasMismatch.value) {
        clientError.value = 'Some monthly breakdowns do not match the main target. Review the red cells before saving.';
        return;
    }

    const changes = dirtyTargets.value;
    saveForm.year = props.selection.year;
    saveForm.field_id = props.selection.field_id;
    saveForm.targets = changes;
    allowNextVisit = true;
    saveForm.put(props.save_url, {
        preserveScroll: true,
        onSuccess: () => {
            for (const change of changes) {
                const key = `${change.month}|${change.user_id ?? 0}|${change.split_id}`;
                originalValues[key] = change.value;
                cellValues[key] = String(change.value);
            }
        },
    });
};

const beforeUnload = (event: BeforeUnloadEvent): void => {
    if (!hasChanges.value) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
};

const removeInertiaGuard = router.on('before', (event) => {
    if (allowNextVisit) {
        allowNextVisit = false;
        return;
    }

    if (hasChanges.value && !window.confirm('You have unsaved target changes. Leave without saving?')) {
        event.preventDefault();
    }
});

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    removeInertiaGuard();
});
</script>

<template>
    <Head title="Targets" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Targets</h1>
                <p class="mt-1 text-sm text-slate-500">Set monthly {{ field.type_label.toLowerCase() }} targets and distribute them across the team.</p>
            </div>
            <div v-if="hasChanges" class="rounded-md bg-amber-100 px-3 py-2 text-xs font-bold text-amber-900">{{ dirtyTargets.length }} unsaved {{ dirtyTargets.length === 1 ? 'cell' : 'cells' }}</div>
        </div>

        <section class="mt-5 flex flex-wrap items-end gap-3 border-y border-slate-200 bg-white px-4 py-4">
            <label class="min-w-28">
                <span class="h2o-label">Year</span>
                <select v-model.number="selectedYear" class="h2o-field mt-1 w-full" @change="changeYear">
                    <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                </select>
            </label>
            <label class="min-w-36">
                <span class="h2o-label">Section</span>
                <select v-model="selectedType" class="h2o-field mt-1 w-full" @change="changeType">
                    <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</option>
                </select>
            </label>
            <label class="min-w-52 flex-1 sm:max-w-xs">
                <span class="h2o-label">Target</span>
                <select v-model.number="selectedFieldId" class="h2o-field mt-1 w-full" @change="changeField">
                    <option v-for="option in fieldsForType" :key="option.id" :value="option.id">{{ option.name }}</option>
                </select>
            </label>
            <label class="mb-2 flex cursor-pointer items-center gap-2 text-sm font-semibold text-slate-700">
                <input v-model="hideEmptyRows" type="checkbox" class="size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                Hide empty
            </label>
            <div class="ml-auto flex gap-2">
                <button type="button" class="h2o-button-secondary" :disabled="!hasChanges || saveForm.processing" @click="discardChanges"><RotateCcw :size="17" /> Cancel</button>
                <button type="button" class="h2o-button-primary min-w-32" :disabled="!can_update || !hasChanges || saveForm.processing" @click="submit"><Save :size="17" /> {{ saveForm.processing ? 'Saving...' : 'Save targets' }}</button>
            </div>
        </section>

        <div v-if="clientError || errorMessages.length" class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <div class="flex items-start gap-2"><TriangleAlert class="mt-0.5 shrink-0" :size="17" /><div><p v-if="clientError">{{ clientError }}</p><p v-for="message in errorMessages" :key="message">{{ message }}</p></div></div>
        </div>

        <div class="mt-5 space-y-4">
            <section v-for="section in sections" :key="section.key" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                    <div class="flex items-center gap-2">
                        <TargetIcon :size="17" class="text-h2o-800" />
                        <h2 class="text-sm font-bold text-slate-900">{{ section.label }}</h2>
                    </div>
                    <span v-if="section.key === 'user' && breakdownSplitIds.length" class="text-xs text-slate-500">Select a user to view category breakdown</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-[1180px] w-full table-fixed text-sm">
                        <thead>
                            <tr class="border-b-2 border-h2o-700 bg-slate-100 text-xs font-bold uppercase text-h2o-900">
                                <th class="sticky left-0 z-10 w-48 bg-slate-100 px-3 py-2 text-left">{{ section.label }}</th>
                                <th v-for="month in months" :key="month.value" class="w-20 px-1 py-2 text-center">{{ month.label }}</th>
                                <th class="w-28 px-2 py-2 text-center">{{ field.calculation === 'mean' ? 'Average' : 'Total' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in section.rows" v-show="rowVisible(row)" :key="row.key" class="border-b border-slate-100 hover:bg-h2o-50/40">
                                <th class="sticky left-0 z-[1] bg-white px-3 py-2 text-left font-medium text-slate-700" :class="row.breakdown ? 'pl-8 italic text-slate-500' : ''">
                                    <button v-if="hasUserBreakdown(row)" type="button" class="flex w-full items-center gap-1 text-left" @click="toggleUser(row.userId!)">
                                        <ChevronDown :size="15" class="shrink-0 transition" :class="expandedUsers.has(row.userId!) ? '' : '-rotate-90'" />
                                        <span class="truncate">{{ row.label }}</span>
                                    </button>
                                    <span v-else class="block truncate">{{ row.label }}</span>
                                </th>
                                <td v-for="month in months" :key="month.value" class="p-0.5">
                                    <input
                                        v-model="cellValues[cellKey(row, month.value)]"
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        max="99999999.99"
                                        step="0.01"
                                        :disabled="!can_update"
                                        :aria-label="`${row.label}, ${month.label}`"
                                        class="h-9 w-full border-0 bg-transparent px-1 text-center text-sm outline-none focus:bg-white focus:ring-2 focus:ring-inset focus:ring-h2o-400 disabled:cursor-not-allowed"
                                        :class="{
                                            'bg-amber-100': isCellDirty(row, month.value),
                                            'bg-red-100 font-semibold text-red-800': userCellMismatch(row, month.value),
                                            'text-slate-300': numericValue(cellValues[cellKey(row, month.value)]) === 0 && !isCellDirty(row, month.value),
                                        }"
                                        @blur="normalizeCell(row, month.value)"
                                    >
                                </td>
                                <td class="px-2 py-2 text-center font-bold" :class="rowTotal(row) === 0 ? 'text-slate-300' : 'text-slate-700'">{{ formatValue(rowTotal(row)) }}</td>
                            </tr>
                            <tr v-if="section.rows.length === 0">
                                <td colspan="14" class="px-4 py-8 text-center text-sm text-slate-500">No active {{ section.label.toLowerCase() }} records are available.</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="section.key !== 'overall' && section.rows.length">
                            <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-700">
                                <th class="sticky left-0 z-[1] bg-slate-50 px-3 py-2 text-left">{{ section.label }} {{ field.calculation === 'mean' ? 'Average' : 'Total' }}</th>
                                <td v-for="month in months" :key="month.value" class="px-1 py-2 text-center" :class="sectionMonthMismatch(section, month.value) ? 'bg-red-100 text-red-800' : sectionMonthTotal(section, month.value) === 0 ? 'text-slate-300' : ''">{{ formatValue(sectionMonthTotal(section, month.value)) }}</td>
                                <td class="px-2 py-2 text-center" :class="months.some((month) => sectionMonthMismatch(section, month.value)) ? 'bg-red-100 text-red-800' : sectionGrandTotal(section) === 0 ? 'text-slate-300' : ''">{{ formatValue(sectionGrandTotal(section)) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>

        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
            <span><span class="mr-1 inline-block size-2.5 rounded-sm bg-amber-200"></span>Unsaved change</span>
            <span><span class="mr-1 inline-block size-2.5 rounded-sm bg-red-200"></span>Breakdown mismatch</span>
            <span><span class="mr-1 inline-block size-2.5 rounded-sm bg-slate-200"></span>No target set</span>
        </div>
    </DealerLayout>
</template>
