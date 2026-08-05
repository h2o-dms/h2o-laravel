<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, BriefcaseBusiness, CalendarDays, Check, Mail, MapPin, Phone, UserRound, X } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface ContactDetails {
    id: number;
    display_name: string;
    type: string;
    status: string;
    email: string;
    phone: string | null;
    first_name: string;
    last_name: string;
    company_name: string | null;
    phone_number: string;
    mobile: string | null;
    created_at: string | null;
    xero_id: string | null;
    address: Record<'line_1' | 'line_2' | 'town' | 'county' | 'postcode' | 'country', string>;
    gdpr: Record<string, string>;
    comms: Record<string, string>;
    counts: Record<'leads' | 'sales' | 'job_cards' | 'part_purchases' | 'part_sales', number>;
}

const props = defineProps<{ contact: ContactDetails }>();
const page = usePage<AppPageProps>();

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const address = Object.values(props.contact.address).filter(Boolean).join(', ');
const initials = props.contact.display_name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || 'C';

const roleLabel = ({
    customer: 'Customer',
    supplier: 'Supplier',
    both: 'Customer & supplier',
} as Record<string, string>)[props.contact.type] ?? props.contact.type;

const activityLabels: Record<keyof ContactDetails['counts'], string> = {
    leads: 'Leads',
    sales: 'Sales',
    job_cards: 'Job cards',
    part_purchases: 'Part purchases',
    part_sales: 'Part sales',
};

const communicationChannels = ['post', 'sms', 'email', 'phone'];
const consentGranted = (channel: string): boolean => ['yes', '1', 'true', 'on'].includes(
    String(props.contact.gdpr[channel] ?? '').toLowerCase(),
);
</script>

<template>
    <Head :title="contact.display_name" />

    <DealerLayout>
        <Link href="/app/contacts" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to contacts
        </Link>

        <div class="mt-5 flex flex-wrap items-start justify-between gap-5 border-b border-slate-200 pb-6">
            <div class="flex min-w-0 items-center gap-4">
                <div class="grid size-14 shrink-0 place-items-center rounded-lg bg-h2o-100 text-lg font-bold text-h2o-900">
                    {{ initials }}
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-2xl font-bold text-slate-950">{{ contact.display_name }}</h1>
                        <span class="rounded-full border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-semibold text-h2o-800">
                            {{ roleLabel }}
                        </span>
                        <span v-if="contact.status === 'archived'" class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            Archived
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">Contact #{{ contact.id }} &middot; Created {{ formatDate(contact.created_at) }}</p>
                </div>
            </div>
        </div>

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-6">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                            <UserRound :size="19" />
                        </div>
                        <h2 class="font-bold text-slate-900">Contact details</h2>
                    </div>

                    <dl class="grid gap-x-8 gap-y-5 p-5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">First name</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ contact.first_name || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Last name</dt>
                            <dd class="mt-1.5 font-semibold text-slate-900">{{ contact.last_name || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Company</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <BriefcaseBusiness :size="16" class="text-slate-400" />
                                {{ contact.company_name || '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Email</dt>
                            <dd class="mt-1.5 flex min-w-0 items-center gap-2 font-semibold text-slate-900">
                                <Mail :size="16" class="shrink-0 text-slate-400" />
                                <span class="truncate">{{ contact.email || '-' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Mobile</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <Phone :size="16" class="text-slate-400" />
                                {{ contact.mobile || '-' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-slate-500">Phone</dt>
                            <dd class="mt-1.5 flex items-center gap-2 font-semibold text-slate-900">
                                <Phone :size="16" class="text-slate-400" />
                                {{ contact.phone_number || '-' }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase text-slate-500">Address</dt>
                            <dd class="mt-1.5 flex items-start gap-2 font-semibold text-slate-900">
                                <MapPin :size="16" class="mt-0.5 shrink-0 text-slate-400" />
                                {{ address || '-' }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Communication consent</h2>
                        <p class="mt-1 text-sm text-slate-500">Recorded GDPR communication preferences.</p>
                    </div>
                    <div class="grid divide-y divide-slate-100 sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-4">
                        <div v-for="channel in communicationChannels" :key="channel" class="flex items-center justify-between gap-3 px-5 py-4 sm:block">
                            <div class="text-xs font-semibold uppercase text-slate-500">{{ channel }}</div>
                            <div
                                class="mt-0 flex items-center gap-2 text-sm font-semibold sm:mt-3"
                                :class="consentGranted(channel) ? 'text-emerald-700' : 'text-slate-500'"
                            >
                                <span
                                    class="grid size-6 place-items-center rounded-full"
                                    :class="consentGranted(channel) ? 'bg-emerald-50' : 'bg-slate-100'"
                                >
                                    <Check v-if="consentGranted(channel)" :size="14" />
                                    <X v-else :size="14" />
                                </span>
                                {{ consentGranted(channel) ? 'Allowed' : 'Not allowed' }}
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4">
                        <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                            <CalendarDays :size="19" />
                        </div>
                        <h2 class="font-bold text-slate-900">Activity</h2>
                    </div>
                    <dl class="divide-y divide-slate-100 px-5 text-sm">
                        <div v-for="(value, key) in contact.counts" :key="key" class="flex items-center justify-between py-3.5">
                            <dt class="text-slate-600">{{ activityLabels[key] }}</dt>
                            <dd class="grid min-w-8 place-items-center rounded-md bg-slate-100 px-2 py-1 text-xs font-bold text-slate-800">
                                {{ value }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section v-if="contact.xero_id" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase text-slate-500">Xero contact ID</div>
                    <p class="mt-2 break-all text-sm font-semibold text-slate-800">{{ contact.xero_id }}</p>
                </section>
            </aside>
        </div>
    </DealerLayout>
</template>
