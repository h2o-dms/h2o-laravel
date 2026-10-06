<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import VehicleWebsiteDetails from '../../../Components/VehicleWebsiteDetails.vue';
import VehiclePhotoManager from '../../../Components/VehiclePhotoManager.vue';
import type { WebsiteDetails } from '../../../Components/VehicleWebsiteDetails.vue';
import type { AppPageProps } from '../../../types/page';
import type { PhotoCollection, UploaderVehicle } from './types';

interface Details {
    chassis: string; colour: string; transmission: string | null; odometer: number | null; doors: number | null;
    seats: number | null; owners: number | null; emissions: string | null; first_reg: string | null;
    original_registration: string; salesperson_id: number | null; key_location: number | null; key_position: number | null; advertise: boolean;
}
const props = defineProps<{
    vehicle: UploaderVehicle; details: Details; website: WebsiteDetails; photos: PhotoCollection;
    finance: { deposit: number; apr_id: number | null; apr_name: string | null; payments: Record<string, number> };
    aprs: Array<{ id: number; name: string; periods: Record<string, number | string> }>;
    keyboards: Array<{ id: number; name: string; positions: number }>;
    occupied_positions: Record<string, number[]>; salespeople: Array<{ id: number; name: string }>;
    update_url: string; photos_url: string;
}>();
const page = usePage<AppPageProps>();
const form = useForm({ ...props.details, finance_deposit: props.finance.deposit, apr_id: props.finance.apr_id });
const errors = computed(() => Object.values(form.errors));
const board = computed(() => props.keyboards.find((item) => item.id === form.key_location));
const occupied = (position: number): boolean => (props.occupied_positions[String(form.key_location)] ?? []).includes(position);
const money = (amount: number | null): string => amount === null ? '—' : new Intl.NumberFormat('en-IE', { style: 'currency', currency: page.props.dealer?.currency || 'EUR' }).format(amount);
const payments = computed(() => {
    const apr = props.aprs.find((item) => item.id === form.apr_id);
    const deposit = Number(form.finance_deposit ?? 0);
    return ['3 years', '4 years', '5 years'].map((term) => {
        const rate = apr?.periods[term];
        const valid = rate !== undefined && Number.isFinite(Number(rate)) && deposit >= 0 && deposit <= props.website.retail_history.current_price;
        return { term, payment: valid ? Math.round((props.website.retail_history.current_price - deposit) / 1000 * Number(rate) * 100) / 100 : null };
    });
});
const save = (): void => { form.patch(props.update_url, { preserveScroll: true }); };
const changeBoard = (): void => { form.key_position = null; };
</script>

<template>
    <Head :title="`Uploader · ${vehicle.registration}`" />
    <DealerLayout>
        <Link href="/app/manage/uploader" class="mb-4 inline-block text-sm font-semibold text-h2o-800">← Back to Uploader</Link>
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase text-h2o-700">Uploader</p><h1 class="mt-1 text-2xl font-bold">{{ vehicle.display_name }}</h1><p class="mt-2 text-sm text-slate-500">{{ vehicle.registration }} · Stock #{{ vehicle.stock_number }} · {{ vehicle.days_in_stock ?? '—' }} days in stock</p></div><Link :href="vehicle.vehicle_url" class="h2o-button-secondary">View Vehicle</Link></div>
        <div class="mb-6 grid items-start gap-6 xl:grid-cols-2">
            <VehiclePhotoManager :photos="photos" :url="photos_url" />
            <form class="space-y-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="save">
                <h2 class="font-bold">Vehicle &amp; Advertising Details</h2>
                <div v-if="errors.length" role="alert" class="space-y-1 text-sm text-red-700"><p v-for="error in errors" :key="error">{{ error }}</p></div>
                <fieldset :disabled="form.processing" class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold">Chassis<input v-model="form.chassis" required maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Colour<input v-model="form.colour" maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Odometer ({{ vehicle.odometer_type === 'm' ? 'miles' : 'km' }})<input v-model="form.odometer" type="number" min="0" max="999999999" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Transmission<input v-model="form.transmission" maxlength="11" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Doors<input v-model="form.doors" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Seats<input v-model="form.seats" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Owners<input v-model="form.owners" type="number" min="0" max="99" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">CO₂ emissions<input v-model="form.emissions" maxlength="11" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">First registration date<input v-model="form.first_reg" type="date" max="9999-12-31" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Original registration<input v-model="form.original_registration" maxlength="255" class="h2o-field mt-1 w-full"></label>
                    <label class="text-sm font-semibold">Key board<select v-model="form.key_location" class="h2o-field mt-1 w-full" @change="changeBoard"><option :value="null">Unassigned</option><option v-if="form.key_location && !board" :value="form.key_location">Current board #{{ form.key_location }}</option><option v-for="item in keyboards" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
                    <label class="text-sm font-semibold">Key position<select v-model="form.key_position" class="h2o-field mt-1 w-full" :disabled="!board"><option :value="null">Unassigned</option><option v-for="position in board?.positions ?? 0" :key="position" :value="position" :disabled="occupied(position)">{{ position }}{{ occupied(position) ? ' (Occupied)' : '' }}</option></select></label>
                    <label class="text-sm font-semibold">Advertise<select v-model="form.advertise" class="h2o-field mt-1 w-full"><option :value="true">Yes</option><option :value="false">No</option></select></label>
                    <label class="text-sm font-semibold">Salesperson<select v-model="form.salesperson_id" class="h2o-field mt-1 w-full"><option :value="null">Unassigned</option><option v-if="form.salesperson_id && !salespeople.some(person => person.id === form.salesperson_id)" :value="form.salesperson_id">Current salesperson #{{ form.salesperson_id }}</option><option v-for="person in salespeople" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
                </fieldset>
                <fieldset :disabled="form.processing" class="border-t pt-5">
                    <legend class="pt-3 font-bold">Website Finance Options</legend>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2"><label class="text-sm font-semibold">Finance deposit<input v-model="form.finance_deposit" type="number" min="0" :max="website.retail_history.current_price" step="0.01" class="h2o-field mt-1 w-full"></label><label class="text-sm font-semibold">APR<select v-model="form.apr_id" class="h2o-field mt-1 w-full"><option :value="null">No finance illustration</option><option v-for="apr in aprs" :key="apr.id" :value="apr.id">{{ apr.name }}</option></select></label></div>
                    <dl class="mt-4 grid grid-cols-3 gap-3 rounded-md bg-slate-50 p-3"><div v-for="payment in payments" :key="payment.term"><dt class="text-xs font-bold uppercase text-slate-500">{{ payment.term }}</dt><dd class="mt-1 font-semibold">{{ money(payment.payment) }}</dd><dd class="text-xs text-slate-500">per month</dd></div></dl>
                    <p class="mt-2 text-xs text-slate-500">Calculated from the retail price, deposit and configured APR factors.</p>
                </fieldset>
                <button class="h2o-button-primary" :disabled="form.processing">{{ form.processing ? 'Saving...' : 'Save Vehicle & Finance Details' }}</button>
            </form>
        </div>
        <VehicleWebsiteDetails :website="website" />
    </DealerLayout>
</template>
