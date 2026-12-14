<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { BarChart3, Bot, Building2, CalendarClock, CarFront, CircleCheck, ClipboardList, Columns3, Copy, CreditCard, Eye, FileBarChart, FileText, Gauge, KeyRound, LayoutList, ListOrdered, LogOut, Mail, Menu, MessageCircle, PackageSearch, Percent, PlugZap, ReceiptText, RotateCcw, ShoppingCart, SlidersHorizontal, Star, Target as TargetIcon, TriangleAlert, User, UserCog, UserSearch, UsersRound, X } from '@lucide/vue';
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import BrandMark from '../Components/BrandMark.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';
import GlobalSearch from '../Components/GlobalSearch.vue';
import NotificationCenter from '../Components/NotificationCenter.vue';
import { http, HttpError } from '../http';
import type { AppPageProps } from '../types/page';

interface NavigationItem {
    label: string;
    href: string;
    icon: typeof Gauge;
    visible: boolean;
}

const page = usePage<AppPageProps>();
const xeroExport = ref(page.props.flash.xero_export);
const xeroSending = ref(false);
const xeroError = ref('');
const xeroSent = ref(false);
const xeroReviewUrl = ref<string | null>(null);
const xeroNeedsLineReview = ref(false);
watch(() => page.props.flash.xero_export, (value) => {
    xeroExport.value = value;
    if (value) {
        xeroSent.value = false;
        xeroError.value = '';
        xeroReviewUrl.value = null;
        xeroNeedsLineReview.value = false;
    }
});
const sendToXero = async (): Promise<void> => {
    const pending = xeroExport.value;
    if (!pending || xeroSending.value) return;
    xeroSending.value = true;
    xeroError.value = '';
    xeroSent.value = false;
    xeroReviewUrl.value = null;
    try {
        await http(pending.url, { method: 'POST' });
        xeroSent.value = true;
        xeroExport.value = null;
        router.reload();
    } catch (caught) {
        xeroError.value = caught instanceof Error ? caught.message : 'The record was saved. Check the export before sending it to Xero again.';
        xeroReviewUrl.value = pending.review_url;
        xeroNeedsLineReview.value = caught instanceof HttpError && Object.keys(caught.data.errors ?? {}).some((key) => key.startsWith('lines.'));
    } finally {
        xeroSending.value = false;
    }
};
const reviewOrSendToXero = (): void => {
    if (xeroNeedsLineReview.value && xeroReviewUrl.value) {
        window.location.assign(xeroReviewUrl.value);
        return;
    }

    void sendToXero();
};
const auth = computed(() => page.props.auth);
const dealer = computed(() => page.props.dealer);
const failedDealerIcon = ref<string | null>(null);
const mobileNavigationOpen = ref(false);
const passwordCopied = ref(false);
const isTechnician = computed(() => auth.value.user?.operational_role === 'technician');
const chatUnreadCount = ref(page.props.communications.chat_unread_count);
const chatAlert = ref(false);
let lastChatSoundAt = 0;
let titleTimer: ReturnType<typeof setInterval> | undefined;
const titlePrefix = '(New message) ';
const stopTitleAlert = (): void => { clearInterval(titleTimer); titleTimer = undefined; if (document.title.startsWith(titlePrefix)) document.title = document.title.slice(titlePrefix.length); };
const startTitleAlert = (): void => {
    if (!document.hidden || titleTimer) return;
    titleTimer = setInterval(() => { document.title = document.title.startsWith(titlePrefix) ? document.title.slice(titlePrefix.length) : titlePrefix + document.title; }, 1500);
};
const onVisibility = (): void => { if (!document.hidden) stopTitleAlert(); };
onMounted(() => { document.addEventListener('visibilitychange', onVisibility); window.addEventListener('focus', stopTitleAlert); });
onBeforeUnmount(() => { stopTitleAlert(); document.removeEventListener('visibilitychange', onVisibility); window.removeEventListener('focus', stopTitleAlert); });
watch(() => page.url, stopTitleAlert);
const desktopNavigation = window.matchMedia('(min-width: 1024px)');
const closeOnDesktop = (): void => { if (desktopNavigation.matches) mobileNavigationOpen.value = false; };
onMounted(() => desktopNavigation.addEventListener('change', closeOnDesktop));
onBeforeUnmount(() => desktopNavigation.removeEventListener('change', closeOnDesktop));

watch(() => page.props.communications.chat_unread_count, (count) => {
    chatUnreadCount.value = count;
});

useEcho<{ message: { author: { id: number | null } } }>(`user.${auth.value.user?.id ?? 0}`, '.conversation.message', ({ message }) => {
    if (message.author.id === auth.value.user?.id) return;
    startTitleAlert();
    if (window.location.pathname.startsWith('/app/chat')) return;

    chatUnreadCount.value += 1;
    chatAlert.value = false;
    requestAnimationFrame(() => { chatAlert.value = true; });
    window.setTimeout(() => { chatAlert.value = false; }, 1800);

    const now = Date.now();
    if (now - lastChatSoundAt < 1500) return;
    lastChatSoundAt = now;
    void new Audio('/audio/notification.mp3').play().catch(() => undefined);
});

const navigation = computed<NavigationItem[]>(() => [
    {
        label: 'Dashboard',
        href: auth.value.home_url,
        icon: Gauge,
        visible: true,
    },
    {
        label: 'Dashboard 2.0',
        href: '/app/dashboard-2',
        icon: BarChart3,
        visible: auth.value.can.view_performance_dashboard,
    },
    {
        label: 'Reminders',
        href: '/app/reminders',
        icon: CalendarClock,
        visible: auth.value.can.view_reminders,
    },
    {
        label: 'Chat',
        href: '/app/chat',
        icon: MessageCircle,
        visible: auth.value.can.use_chat,
    },
    {
        label: 'Current Stock',
        href: '/app/vehicles',
        icon: CarFront,
        visible: auth.value.can.view_vehicles,
    },
    {
        label: 'Sold Stock',
        href: '/app/sold-stock',
        icon: CircleCheck,
        visible: auth.value.can.view_vehicle_sales,
    },
    {
        label: 'Contacts',
        href: '/app/contacts',
        icon: UsersRound,
        visible: auth.value.can.view_contacts,
    },
    {
        label: 'My Job Cards',
        href: '/app/technician/job-cards',
        icon: ClipboardList,
        visible: auth.value.can.view_technician_job_cards,
    },
    {
        label: 'Job Cards',
        href: '/app/service/job-cards',
        icon: ClipboardList,
        visible: auth.value.can.view_job_cards,
    },
    {
        label: 'Scheduler',
        href: '/app/service/scheduler',
        icon: CalendarClock,
        visible: auth.value.can.view_scheduler,
    },
    {
        label: 'Lead Stream',
        href: '/app/leads',
        icon: UserSearch,
        visible: auth.value.can.view_leads,
    },
    {
        label: 'Quotes',
        href: '/app/quotes',
        icon: FileText,
        visible: auth.value.can.view_quotes,
    },
    {
        label: 'Health Checks',
        href: '/app/manage/health-checks',
        icon: ClipboardList,
        visible: auth.value.can.manage_health_checks,
    },
    {
        label: 'Parts',
        href: '/app/parts',
        icon: PackageSearch,
        visible: auth.value.can.view_parts,
    },
    {
        label: 'Buy Parts',
        href: '/app/parts/purchases',
        icon: ShoppingCart,
        visible: auth.value.can.view_part_purchases,
    },
    {
        label: 'Sell Parts',
        href: '/app/parts/sales',
        icon: ReceiptText,
        visible: auth.value.can.view_part_sales,
    },
    {
        label: 'Costs',
        href: '/app/manage/costs',
        icon: ReceiptText,
        visible: auth.value.can.view_costs,
    },
    {
        label: 'Invoices',
        href: '/app/manage/invoices',
        icon: FileText,
        visible: auth.value.can.view_financial_documents,
    },
    {
        label: 'Transactions',
        href: '/app/manage/overheads',
        icon: ReceiptText,
        visible: auth.value.can.view_overheads,
    },
    {
        label: 'Profit & Loss',
        href: '/app/profit-loss',
        icon: BarChart3,
        visible: auth.value.can.view_profit_loss,
    },
    {
        label: 'Reports',
        href: '/app/manage/reports',
        icon: FileBarChart,
        visible: auth.value.can.view_reports,
    },
    {
        label: 'Automations',
        href: '/app/manage/automations',
        icon: Bot,
        visible: auth.value.can.manage_automations,
    },
    {
        label: 'Targets',
        href: '/app/manage/targets',
        icon: TargetIcon,
        visible: auth.value.can.manage_targets,
    },
    {
        label: 'Users',
        href: '/app/manage/users',
        icon: UserCog,
        visible: auth.value.can.manage_users,
    },
    {
        label: 'Technicians',
        href: '/app/manage/users/technicians',
        icon: UserCog,
        visible: auth.value.can.manage_technicians,
    },
    {
        label: 'VAT Rates',
        href: '/app/manage/vat-rates',
        icon: Percent,
        visible: auth.value.can.manage_vat_rates,
    },
    {
        label: 'Payment Partners',
        href: '/app/manage/payment-partners',
        icon: CreditCard,
        visible: auth.value.can.manage_payment_partners,
    },
    {
        label: 'System Pipelines',
        href: '/app/manage/job-card-pipelines',
        icon: Columns3,
        visible: auth.value.can.manage_job_card_pipelines,
    },
    {
        label: 'Key Boards',
        href: '/app/manage/keyboards',
        icon: KeyRound,
        visible: auth.value.can.manage_keyboards,
    },
    {
        label: 'Stock Lists',
        href: '/app/manage/stock-lists',
        icon: ListOrdered,
        visible: auth.value.can.manage_stock_lists,
    },
    {
        label: 'Vehicle Categories',
        href: '/app/manage/vehicle-categories',
        icon: LayoutList,
        visible: auth.value.can.manage_vehicle_categories,
    },
    {
        label: 'Custom Fields',
        href: '/app/manage/custom-fields',
        icon: SlidersHorizontal,
        visible: auth.value.can.manage_custom_fields,
    },
    {
        label: 'Email Templates',
        href: '/app/manage/email-templates',
        icon: Mail,
        visible: auth.value.can.manage_email_templates,
    },
    {
        label: 'Dealer Info',
        href: '/app/manage/dealer-info',
        icon: Building2,
        visible: auth.value.can.manage_dealer_info,
    },
    {
        label: 'Vehicle Catalogue',
        href: '/app/manage/vehicle-catalogue',
        icon: CarFront,
        visible: auth.value.can.manage_dealer_info,
    },
    {
        label: 'Views',
        href: '/app/manage/views',
        icon: Eye,
        visible: auth.value.can.manage_views,
    },
    {
        label: 'Xero exports',
        href: '/app/manage/xero',
        icon: PlugZap,
        visible: auth.value.can.manage_integrations,
    },
    {
        label: 'Uploader',
        href: '/app/manage/uploader',
        icon: CarFront,
        visible: auth.value.can.manage_uploader,
    },
    {
        label: 'Stock Check',
        href: '/app/manage/stock-check',
        icon: Eye,
        visible: auth.value.can.manage_integrations,
    },
    {
        label: 'Xero Catalogue',
        href: '/app/manage/xero/catalogue/view',
        icon: ListOrdered,
        visible: auth.value.can.manage_integrations && page.props.xero_connected,
    },
    {
        label: 'Xero Mappings',
        href: '/app/manage/xero/mappings',
        icon: SlidersHorizontal,
        visible: auth.value.can.manage_integrations && page.props.xero_connected,
    },
    {
        label: 'Integrations',
        href: '/app/manage/integrations',
        icon: PlugZap,
        visible: auth.value.can.manage_integrations,
    },
]);
const visibleNavigation = computed(() => navigation.value.filter((item) => item.visible
    && (!isTechnician.value || item.href === '/app/technician/job-cards')));

const isActive = (href: string): boolean => href === '/app'
    ? page.url === '/app' || page.url.startsWith('/app?')
    : page.url === href || page.url.startsWith(`${href}/`) || page.url.startsWith(`${href}?`);

const currentPage = computed(() => page.url.startsWith('/app/profile')
    ? 'My Profile'
    : visibleNavigation.value.find((item) => isActive(item.href))?.label ?? 'H2O');
const initials = computed(() => auth.value.user?.name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || 'U');

const closeMobileNavigation = (): void => {
    mobileNavigationOpen.value = false;
};

const copyTemporaryPassword = async (): Promise<void> => {
    const password = page.props.flash.temporary_password;

    if (!password) {
        return;
    }

    await navigator.clipboard.writeText(password);
    passwordCopied.value = true;
    window.setTimeout(() => {
        passwordCopied.value = false;
    }, 2000);
};
</script>

<template>
    <div class="min-h-screen w-full max-w-full overflow-x-hidden bg-[#f4f7f8]">
        <div
            v-if="mobileNavigationOpen"
            class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden"
            aria-hidden="true"
            @click="closeMobileNavigation"
        />

        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-h2o-800 text-white shadow-xl transition-transform duration-200 lg:translate-x-0"
            :class="mobileNavigationOpen ? 'translate-x-0' : '-translate-x-full'"
            aria-label="Dealer navigation"
        >
            <div class="flex h-20 items-center justify-between border-b border-white/10 px-5">
                <Link :href="auth.home_url" @click="closeMobileNavigation">
                    <BrandMark inverse />
                </Link>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-md text-h2o-100 hover:bg-white/10 lg:hidden"
                    aria-label="Close navigation"
                    @click="closeMobileNavigation"
                >
                    <X :size="20" />
                </button>
            </div>

            <div class="border-b border-white/10 px-5 py-4">
                <div class="flex items-center gap-3">
                    <div class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-md bg-white/10 text-h2o-100">
                        <img v-if="dealer?.icon_url && failedDealerIcon !== dealer.icon_url" :src="dealer.icon_url" :alt="`${dealer.name} icon`" class="size-full object-contain" @error="failedDealerIcon = dealer.icon_url">
                        <Building2 v-else :size="18" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-[11px] font-semibold uppercase text-h2o-200">Current dealer</div>
                        <div class="truncate text-sm font-semibold text-white">
                            {{ dealer?.name ?? `Dealer #${auth.user?.dealer_id}` }}
                        </div>
                    </div>
                </div>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-5" style="scrollbar-width: none">
                <div class="px-3 pb-2 text-[11px] font-bold uppercase text-h2o-200">Workspace</div>
                <Link
                    v-for="item in visibleNavigation"
                    :key="item.href"
                    :href="item.href"
                    class="mb-1 flex h-11 items-center gap-3 rounded-md px-3 text-sm font-semibold transition"
                    :class="isActive(item.href)
                        ? 'bg-white text-h2o-900 shadow-sm'
                        : 'text-h2o-50 hover:bg-white/10 hover:text-white'"
                    @click="closeMobileNavigation"
                >
                    <component :is="item.icon" :size="19" :stroke-width="2" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>

            <div class="border-t border-white/10 p-3">
                <Link
                    href="/app/profile"
                    class="mb-2 flex h-10 w-full items-center gap-3 rounded-md px-3 text-sm font-semibold text-h2o-100 transition hover:bg-white/10 hover:text-white"
                    @click="closeMobileNavigation"
                >
                    <User :size="18" />
                    My Profile
                </Link>
                <div class="mb-2 flex items-center gap-3 rounded-md px-3 py-2">
                    <div class="grid size-9 shrink-0 place-items-center rounded-full bg-h2o-500 text-xs font-bold text-white">
                        {{ initials }}
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-white">{{ auth.user?.name }}</div>
                        <div class="truncate text-xs text-h2o-200">{{ auth.user?.access_level ?? 'Dealer user' }}</div>
                    </div>
                </div>
                <Link
                    :href="auth.logout_url"
                    method="post"
                    as="button"
                    class="flex h-10 w-full items-center gap-3 rounded-md px-3 text-sm font-semibold text-h2o-100 transition hover:bg-white/10 hover:text-white"
                >
                    <LogOut :size="18" />
                    Sign out
                </Link>
            </div>
        </aside>

        <div class="min-h-screen min-w-0 max-w-full lg:pl-64">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        class="grid size-10 shrink-0 place-items-center rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50 lg:hidden"
                        aria-label="Open navigation"
                        @click="mobileNavigationOpen = true"
                    >
                        <Menu :size="21" />
                    </button>
                    <div class="min-w-0">
                        <div class="text-[11px] font-semibold uppercase text-h2o-700">Dealer application</div>
                        <div class="truncate text-base font-bold text-slate-900">{{ currentPage }}</div>
                    </div>
                    <Link v-if="!isTechnician" as="button" method="post" href="/app/profile/favourites"
                        :data="{ name: currentPage, url: page.url.split('?')[0] }" preserve-scroll
                        title="Add this page to favourites" aria-label="Add this page to favourites"
                        class="grid size-8 shrink-0 place-items-center rounded text-slate-600 hover:bg-slate-100"><Star :size="16" /></Link>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <GlobalSearch />
                    <Link v-if="auth.can.use_chat && !isTechnician" href="/app/chat" class="relative grid size-10 place-items-center rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50" :class="chatUnreadCount > 0 || chatAlert ? 'motion-safe:animate-pulse' : ''" aria-label="Open chat">
                        <MessageCircle :size="19" />
                        <span v-if="chatUnreadCount" class="absolute -right-1 -top-1 grid min-h-5 min-w-5 place-items-center rounded-full bg-h2o-800 px-1 text-[10px] font-bold text-white">{{ chatUnreadCount > 99 ? '99+' : chatUnreadCount }}</span>
                    </Link>
                    <NotificationCenter v-if="!isTechnician" />
                    <div class="hidden text-right sm:block">
                        <div class="text-sm font-semibold text-slate-800">{{ auth.user?.name }}</div>
                        <div class="text-xs text-slate-500">{{ dealer?.name }}</div>
                    </div>
                    <div class="grid size-9 place-items-center rounded-full bg-h2o-100 text-xs font-bold text-h2o-900">
                        {{ initials }}
                    </div>
                </div>
            </header>

            <main class="min-w-0 max-w-full px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                <div class="mx-auto min-w-0 w-full max-w-[1600px]">
                    <div
                        v-if="page.props.impersonation?.active"
                        class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"
                        role="status"
                    >
                        <div>
                            <div class="font-bold">Backoffice impersonation active</div>
                            <div class="mt-0.5 text-xs text-amber-800">Actions are performed with this dealer user's permissions and are audit logged.</div>
                        </div>
                        <Link :href="page.props.impersonation.stop_url" method="post" as="button" class="h2o-button-secondary bg-white">
                            <RotateCcw :size="17" /> Return to backoffice
                        </Link>
                    </div>
                    <div
                        v-if="page.props.flash.status"
                        class="mb-5 flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800"
                        role="status"
                    >
                        <CircleCheck :size="18" />
                        {{ page.props.flash.status }}
                    </div>
                    <div v-if="xeroSent" class="mb-5 flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">
                        <CircleCheck :size="18" /> Sent to Xero.
                    </div>
                    <div
                        v-if="page.props.flash.error || (xeroError && !xeroExport)"
                        class="mb-5 flex items-center gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800"
                        role="alert"
                    >
                        <TriangleAlert :size="18" />
                        <div>
                            {{ xeroError || page.props.flash.error }}
                            <Link v-if="xeroReviewUrl || page.props.flash.xero_review_url" :href="(xeroReviewUrl || page.props.flash.xero_review_url)!" class="ml-2 underline">Review Xero export</Link>
                        </div>
                    </div>
                    <ConfirmDialog
                        :open="Boolean(xeroExport)"
                        title="Send to Xero"
                        description="The record has been saved. Send it to this dealer’s Xero organisation?"
                        :confirm-label="xeroNeedsLineReview && xeroReviewUrl ? 'Review Xero accounts and VAT' : 'Send to Xero'"
                        :processing="xeroSending"
                        @close="!xeroSending && (xeroExport = null)"
                        @confirm="reviewOrSendToXero"
                    >
                        <div v-if="xeroError" role="alert" class="text-sm text-red-800">
                            {{ xeroError }}
                            <Link v-if="xeroReviewUrl && !xeroNeedsLineReview" :href="xeroReviewUrl" class="mt-2 block underline">Review Xero export</Link>
                            <p v-if="xeroNeedsLineReview && !xeroReviewUrl" class="mt-2">Ask a user with Xero export access to review the account and VAT rate on this record.</p>
                        </div>
                    </ConfirmDialog>
                    <div
                        v-if="page.props.flash.temporary_password"
                        class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"
                        role="status"
                    >
                        <div>
                            <div class="font-bold">Temporary password for {{ page.props.flash.temporary_password_for }}</div>
                            <code class="mt-1 block select-all font-mono text-base font-bold">{{ page.props.flash.temporary_password }}</code>
                            <div class="mt-1 text-xs text-amber-800">This password is shown once. Share it through a secure channel.</div>
                        </div>
                        <button type="button" class="h2o-button-secondary bg-white" @click="copyTemporaryPassword">
                            <Copy :size="17" />
                            {{ passwordCopied ? 'Copied' : 'Copy' }}
                        </button>
                    </div>
                    <div v-if="dealer?.onboarding_pending && auth.can.manage_users" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm">
                        <div><p class="font-semibold">Set up your dealership team</p><p>Add your sales and workshop users so they can be assigned to sales, appointments and job cards.</p></div>
                        <div class="flex flex-wrap gap-2">
                            <Link href="/app/manage/users/create" class="h2o-button-primary">Add user</Link>
                            <Link href="/app/manage/users/onboarding" method="patch" as="button" class="h2o-button-secondary" preserve-scroll>Dismiss</Link>
                        </div>
                    </div>
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
