<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArrowLeft, CalendarClock, ChevronLeft, ChevronRight, KeyRound, LoaderCircle, RotateCcw, Save, ShieldCheck, UserRound } from '@lucide/vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface RoleOption {
    value: string;
    label: string;
}

interface ManagedUser {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    operational_role: string;
    access_level: string;
    colour: string;
    status: 'active' | 'archived';
    has_pin: boolean;
    can_access_admin: boolean;
}

interface UserFormData {
    first_name: string;
    last_name: string;
    email: string;
    operational_role: string;
    access_level: string;
    colour: string;
    pin: string;
    clear_pin: boolean;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    managed_user: ManagedUser | null;
    roles: RoleOption[];
    colours: string[];
    action: string;
    hours_url: string | null;
    lock_access_fields: boolean;
    actions: {
        can_update?: boolean;
        archive_url?: string | null;
        restore_url?: string | null;
        reset_password_url?: string | null;
    };
}>();

const requestedRole = new URLSearchParams(usePage().url.split('?')[1] ?? '').get('role');
const defaultRole = props.roles.find((role) => role.value === requestedRole)?.value
    ?? props.roles.find((role) => role.value === 'sales executive')?.value
    ?? props.roles[0]?.value
    ?? '';
const form = useForm<UserFormData>({
    first_name: props.managed_user?.first_name ?? '',
    last_name: props.managed_user?.last_name ?? '',
    email: props.managed_user?.email ?? '',
    operational_role: props.managed_user?.operational_role ?? defaultRole,
    access_level: props.managed_user?.access_level ?? defaultRole,
    colour: props.managed_user?.colour ?? props.colours[1] ?? props.colours[0] ?? '#20A8C1',
    pin: '',
    clear_pin: false,
});

const title = computed(() => props.mode === 'edit' ? `Edit ${props.managed_user?.first_name}` : 'New user');
const isTechnician = computed(() => form.operational_role === 'technician');
const canSave = computed(() => props.mode === 'create' || props.actions.can_update);
type HourType = 'available' | 'unavailable' | 'holiday';
type DayKey = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';
const dayKeys: DayKey[] = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
const hourTypes: HourType[] = ['available', 'unavailable', 'holiday'];
const dayLabels: Record<DayKey, string> = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' };
const hours = reactive<Record<DayKey, Record<HourType, number>>>(Object.fromEntries(dayKeys.map((day) => [day, { available: 0, unavailable: 0, holiday: 0 }])) as Record<DayKey, Record<HourType, number>>);
const weekStart = ref(''); const weekEnd = ref(''); const hoursLoading = ref(false); const hoursSaving = ref(false); const hoursMessage = ref(''); const hoursError = ref(''); const carryOver = ref(false);
const dayTotal = (day: DayKey): number => Math.max(0, Number(hours[day].available) - Number(hours[day].unavailable) - Number(hours[day].holiday));
const weekTotal = computed(() => dayKeys.reduce((total, day) => total + dayTotal(day), 0));
const formatWeekDate = (value: string): string => value ? new Intl.DateTimeFormat('en-IE', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`)) : '';
const shiftDate = (value: string, days: number): string => { const date = new Date(`${value}T00:00:00Z`); date.setUTCDate(date.getUTCDate() + days); return date.toISOString().slice(0, 10); };
const loadHours = async (requestedWeek?: string): Promise<void> => {
    if (!props.hours_url) return;
    hoursLoading.value = true; hoursError.value = ''; hoursMessage.value = '';
    try {
        const query = requestedWeek ? `?week_start=${encodeURIComponent(requestedWeek)}` : '';
        const response = await fetch(`${props.hours_url}${query}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Unable to load technician hours.');
        weekStart.value = payload.week_start; weekEnd.value = payload.week_end;
        dayKeys.forEach((day) => hourTypes.forEach((type) => { hours[day][type] = Number(payload.hours?.[day]?.[type] || 0); }));
    } catch (caught) { hoursError.value = caught instanceof Error ? caught.message : 'Unable to load technician hours.'; }
    finally { hoursLoading.value = false; }
};
const saveHours = async (): Promise<void> => {
    if (!props.hours_url) return;
    hoursSaving.value = true; hoursError.value = ''; hoursMessage.value = '';
    try {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
        const response = await fetch(props.hours_url, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ week_start: weekStart.value, carry_over: carryOver.value, hours }) });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {}).flat().join(' ') || 'Unable to save technician hours.');
        hoursMessage.value = payload.message; carryOver.value = false;
    } catch (caught) { hoursError.value = caught instanceof Error ? caught.message : 'Unable to save technician hours.'; }
    finally { hoursSaving.value = false; }
};
onMounted(() => { if (props.hours_url) void loadHours(); });

watch(isTechnician, (technician) => {
    if (!technician) {
        form.pin = '';
        form.clear_pin = true;
    }
});

const submit = (): void => {
    if (!canSave.value) {
        return;
    }

    if (props.mode === 'edit') {
        form.put(props.action);
        return;
    }

    form.post(props.action);
};

const archiveUser = (): void => {
    if (!props.actions.archive_url || !window.confirm('Archive this user? They will no longer be able to sign in.')) {
        return;
    }

    router.patch(props.actions.archive_url);
};

const restoreUser = (): void => {
    if (props.actions.restore_url) {
        router.patch(props.actions.restore_url);
    }
};

const resetPassword = (): void => {
    if (!props.actions.reset_password_url || !window.confirm('Reset this user password and generate a new temporary password?')) {
        return;
    }

    router.patch(props.actions.reset_password_url);
};
</script>

<template>
    <Head :title="title" />

    <DealerLayout>
        <Link v-if="managed_user" :href="`/app/correspondence/user/${managed_user.id}`" class="h2o-button-secondary mb-4">Email &amp; sent history</Link>
        <Link href="/app/manage/users" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to users
        </Link>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / Users</div>
                <h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1>
                <p class="mt-1 text-sm text-slate-500">Company role describes the job; access level controls what the user can do.</p>
            </div>
            <span v-if="managed_user" class="rounded-full border px-3 py-1.5 text-xs font-bold uppercase" :class="managed_user.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">
                {{ managed_user.status }}
            </span>
        </div>

        <div v-if="!managed_user" class="mt-5 max-w-5xl rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
            <p>To assign a user to job cards, choose Technician for their company role and access level.</p>
            <p class="mt-1">To assign vehicle sales, choose Sales Manager or Sales Executive for both fields.</p>
        </div>

        <form class="mt-6 max-w-5xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><UserRound :size="19" /></div>
                    <div>
                        <h2 class="font-bold text-slate-900">User details</h2>
                        <p class="text-xs text-slate-500">Identity and dealer-facing role.</p>
                    </div>
                </div>

                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div>
                        <label for="user-first-name" class="mb-1.5 block text-sm font-semibold text-slate-700">First name</label>
                        <input id="user-first-name" v-model="form.first_name" type="text" maxlength="100" required :disabled="!canSave" class="h2o-field w-full disabled:bg-slate-100">
                        <div v-if="form.errors.first_name" class="mt-1 text-sm text-red-600">{{ form.errors.first_name }}</div>
                    </div>
                    <div>
                        <label for="user-last-name" class="mb-1.5 block text-sm font-semibold text-slate-700">Last name</label>
                        <input id="user-last-name" v-model="form.last_name" type="text" maxlength="100" required :disabled="!canSave" class="h2o-field w-full disabled:bg-slate-100">
                        <div v-if="form.errors.last_name" class="mt-1 text-sm text-red-600">{{ form.errors.last_name }}</div>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="user-email" class="mb-1.5 block text-sm font-semibold text-slate-700">Email</label>
                        <input id="user-email" v-model="form.email" type="email" maxlength="255" required :disabled="!canSave" autocomplete="off" class="h2o-field w-full disabled:bg-slate-100">
                        <div v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</div>
                    </div>
                </div>
            </section>

            <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><ShieldCheck :size="19" /></div>
                    <div>
                        <h2 class="font-bold text-slate-900">Role and access</h2>
                        <p class="text-xs text-slate-500">These fields are intentionally independent.</p>
                    </div>
                </div>

                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div>
                        <div class="mb-1.5 flex flex-wrap items-center gap-x-3">
                            <label for="user-role" class="text-sm font-semibold text-slate-700">Company role</label>
                            <a href="https://www.h2o.ie/permissions" target="_blank" rel="noopener" class="text-xs text-h2o-800 underline">What can each role do?</a>
                        </div>
                        <select id="user-role" v-model="form.operational_role" required :disabled="!canSave || lock_access_fields" class="h2o-field w-full disabled:bg-slate-100">
                            <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                        </select>
                        <div v-if="form.errors.operational_role" class="mt-1 text-sm text-red-600">{{ form.errors.operational_role }}</div>
                    </div>
                    <div>
                        <label for="user-access" class="mb-1.5 block text-sm font-semibold text-slate-700">Access level</label>
                        <select id="user-access" v-model="form.access_level" required :disabled="!canSave || lock_access_fields" class="h2o-field w-full disabled:bg-slate-100">
                            <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                        </select>
                        <div v-if="form.errors.access_level" class="mt-1 text-sm text-red-600">{{ form.errors.access_level }}</div>
                    </div>
                    <p v-if="lock_access_fields" class="sm:col-span-2 text-sm text-amber-800">Your own company role and access level are locked here to prevent accidental loss of administration access.</p>

                    <div class="sm:col-span-2">
                        <span class="mb-2 block text-sm font-semibold text-slate-700">Calendar colour</span>
                        <div class="flex flex-wrap gap-2">
                            <label v-for="colour in colours" :key="colour" class="relative cursor-pointer">
                                <input v-model="form.colour" type="radio" name="colour" :value="colour" class="peer sr-only" :disabled="!canSave">
                                <span class="grid size-10 place-items-center rounded-md border-2 border-white shadow-sm ring-1 ring-slate-300 peer-checked:ring-2 peer-checked:ring-h2o-900" :style="{ backgroundColor: colour }">
                                    <span v-if="form.colour === colour" class="size-2 rounded-full bg-white" />
                                </span>
                                <span class="sr-only">{{ colour }}</span>
                            </label>
                        </div>
                        <div v-if="form.errors.colour" class="mt-1 text-sm text-red-600">{{ form.errors.colour }}</div>
                    </div>
                </div>
            </section>

            <section v-if="isTechnician" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><KeyRound :size="19" /></div>
                    <div>
                        <h2 class="font-bold text-slate-900">Technician PIN</h2>
                        <p class="text-xs text-slate-500">Used only for technician clocking. Existing PINs are never displayed.</p>
                    </div>
                </div>
                <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                    <div>
                        <label for="user-pin" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ managed_user?.has_pin ? 'Replace PIN' : 'PIN' }}</label>
                        <input id="user-pin" v-model="form.pin" type="password" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="8" :disabled="!canSave" autocomplete="new-password" class="h2o-field w-full disabled:bg-slate-100">
                        <div class="mt-1 text-xs text-slate-500">Leave blank to keep the current PIN. Use 4 to 8 digits.</div>
                        <div v-if="form.errors.pin" class="mt-1 text-sm text-red-600">{{ form.errors.pin }}</div>
                    </div>
                    <label v-if="managed_user?.has_pin" class="mt-7 flex items-center gap-2 text-sm font-semibold text-slate-700">
                        <input v-model="form.clear_pin" type="checkbox" :disabled="!canSave" class="size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                        Clear existing PIN
                    </label>
                </div>
            </section>

            <section v-if="isTechnician && mode === 'edit' && hours_url" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6"><div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><CalendarClock :size="19" /></div><div><h2 class="font-bold text-slate-900">Hours available</h2><p class="text-xs text-slate-500">Available, unavailable and holiday capacity for workshop planning.</p></div></div>
                <div class="p-5 sm:p-6"><div class="flex items-center justify-between gap-3"><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200 hover:bg-slate-50" title="Previous week" :disabled="hoursLoading || !weekStart" @click="loadHours(shiftDate(weekStart, -7))"><ChevronLeft :size="18" /></button><div class="text-center"><div class="font-bold">{{ formatWeekDate(weekStart) }} - {{ formatWeekDate(weekEnd) }}</div><div class="text-xs text-slate-500">{{ weekTotal.toFixed(2) }} net hours</div></div><button type="button" class="grid size-9 place-items-center rounded-md border border-slate-200 hover:bg-slate-50" title="Next week" :disabled="hoursLoading || !weekStart" @click="loadHours(shiftDate(weekStart, 7))"><ChevronRight :size="18" /></button></div>
                    <div v-if="hoursLoading" class="grid min-h-48 place-items-center"><LoaderCircle class="animate-spin text-h2o-800" :size="24" /></div>
                    <div v-else class="mt-5 overflow-x-auto"><table class="min-w-[760px] w-full border-collapse text-sm"><thead><tr class="border-b bg-slate-50 text-left text-xs uppercase text-slate-500"><th class="px-3 py-3">Day</th><th v-for="type in hourTypes" :key="type" class="px-3 py-3 capitalize">{{ type }}</th><th class="px-3 py-3 text-right">Net hours</th></tr></thead><tbody><tr v-for="day in dayKeys" :key="day" class="border-b last:border-0"><th class="px-3 py-3 text-left font-semibold">{{ dayLabels[day] }}</th><td v-for="type in hourTypes" :key="type" class="px-3 py-2"><input v-model.number="hours[day][type]" type="number" min="0" max="12" step="0.25" class="h2o-field w-28" :aria-label="`${dayLabels[day]} ${type}`"></td><td class="px-3 py-3 text-right font-bold">{{ dayTotal(day).toFixed(2) }}</td></tr></tbody></table></div>
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3"><label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input v-model="carryOver" type="checkbox" class="size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">Carry Available hours to future weeks until year end</label><button type="button" class="h2o-button-primary" :disabled="hoursSaving || hoursLoading" @click="saveHours"><LoaderCircle v-if="hoursSaving" :size="17" class="animate-spin" /><Save v-else :size="17" /> {{ hoursSaving ? 'Saving...' : 'Save hours' }}</button></div>
                    <p v-if="hoursMessage" class="mt-3 text-sm font-semibold text-emerald-700">{{ hoursMessage }}</p><p v-if="hoursError" class="mt-3 text-sm font-semibold text-red-700">{{ hoursError }}</p>
                </div>
            </section>

            <div v-if="canSave" class="mt-5 flex flex-wrap items-center gap-3">
                <button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : 'Save user' }}</button>
                <Link href="/app/manage/users" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>

        <section v-if="mode === 'edit' && (actions.reset_password_url || actions.archive_url || actions.restore_url)" class="mt-8 max-w-5xl border-t border-slate-300 pt-5">
            <h2 class="text-sm font-bold uppercase text-slate-500">Administrative actions</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                <button v-if="actions.reset_password_url" type="button" class="h2o-button-secondary" @click="resetPassword"><KeyRound :size="17" /> Reset password</button>
                <button v-if="actions.archive_url" type="button" class="inline-flex items-center gap-2 rounded-md border border-red-200 bg-white px-4 py-2.5 text-sm font-bold text-red-700 hover:bg-red-50" @click="archiveUser"><Archive :size="17" /> Archive user</button>
                <button v-if="actions.restore_url" type="button" class="h2o-button-primary" @click="restoreUser"><RotateCcw :size="17" /> Restore user</button>
            </div>
        </section>
    </DealerLayout>
</template>
