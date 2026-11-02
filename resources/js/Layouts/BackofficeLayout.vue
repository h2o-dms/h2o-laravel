<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Building2, CircleCheck, CreditCard, Image, LayoutDashboard, LogOut, Mail, Menu, ShieldCheck, TriangleAlert, Users, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import BrandMark from '../Components/BrandMark.vue';
import type { AppPageProps } from '../types/page';

interface NavigationItem {
    label: string;
    href: string;
    icon: typeof LayoutDashboard;
    visible: boolean;
}

const page = usePage<AppPageProps>();
const auth = computed(() => page.props.auth);
const mobileOpen = ref(false);
const navigation = computed<NavigationItem[]>(() => [
    { label: 'Dashboard', href: '/admin', icon: LayoutDashboard, visible: true },
    { label: 'Dealers', href: '/admin/dealers', icon: Building2, visible: auth.value.can.admin_view_dealers },
    { label: 'Users', href: '/admin/users', icon: Users, visible: auth.value.can.admin_view_dealers },
    { label: 'Plans', href: '/admin/plans', icon: CreditCard, visible: auth.value.can.admin_manage_plans },
    { label: 'Catalogue', href: '/admin/catalogue', icon: Building2, visible: auth.value.can.admin_manage_catalogue },
    { label: 'Dealer imports', href: '/admin/dealer-imports', icon: Building2, visible: auth.value.can.admin_manage_dealer_imports },
    { label: 'Email', href: '/admin/email-settings', icon: Mail, visible: auth.value.can.admin_manage_mail },
    { label: 'Branding', href: '/admin/branding', icon: Image, visible: auth.value.can.admin_manage_branding },
]);
const isActive = (href: string): boolean => href === '/admin'
    ? page.url === '/admin' || page.url.startsWith('/admin?')
    : page.url === href || page.url.startsWith(`${href}/`) || page.url.startsWith(`${href}?`);
</script>

<template>
    <div class="min-h-screen bg-[#f4f7f8]">
        <header class="border-b border-slate-800 bg-slate-950 text-white">
            <div class="mx-auto flex min-h-18 max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 flex-wrap items-center gap-4">
                    <Link :href="auth.home_url"><BrandMark inverse /></Link>
                    <nav aria-label="Backoffice navigation" class="hidden flex-wrap items-center gap-1 md:flex">
                        <Link v-for="item in navigation.filter((entry) => entry.visible)" :key="item.href" :href="item.href" class="flex items-center gap-2 border-b-2 px-3 py-6 text-sm font-semibold transition" :class="isActive(item.href) ? 'border-h2o-400 text-white' : 'border-transparent text-slate-300 hover:text-white'">
                            <component :is="item.icon" :size="18" /> {{ item.label }}
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block"><div class="text-sm font-semibold">{{ auth.user?.name }}</div><div class="text-xs text-slate-400">Global administration</div></div>
                    <div class="hidden size-9 place-items-center rounded-full bg-slate-800 text-h2o-300 sm:grid"><ShieldCheck :size="18" /></div>
                    <Link :href="auth.logout_url" method="post" as="button" class="grid size-9 place-items-center rounded-md text-slate-300 hover:bg-slate-800 hover:text-white" aria-label="Sign out"><LogOut :size="18" /></Link>
                    <button type="button" class="grid size-9 place-items-center rounded-md text-slate-300 hover:bg-slate-800 md:hidden" aria-label="Open navigation" @click="mobileOpen = !mobileOpen"><X v-if="mobileOpen" :size="20" /><Menu v-else :size="20" /></button>
                </div>
            </div>
            <nav v-if="mobileOpen" aria-label="Mobile backoffice navigation" class="border-t border-slate-800 px-4 py-3 md:hidden">
                <Link v-for="item in navigation.filter((entry) => entry.visible)" :key="item.href" :href="item.href" class="flex items-center gap-3 rounded-md px-3 py-3 text-sm font-semibold" :class="isActive(item.href) ? 'bg-slate-800 text-white' : 'text-slate-300'" @click="mobileOpen = false"><component :is="item.icon" :size="18" /> {{ item.label }}</Link>
            </nav>
        </header>

        <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <div v-if="page.props.flash.status" class="mb-5 flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status"><CircleCheck :size="18" /> {{ page.props.flash.status }}</div>
            <div v-if="page.props.flash.error" class="mb-5 flex items-center gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert"><TriangleAlert :size="18" /> {{ page.props.flash.error }}</div>
            <slot />
        </main>
    </div>
</template>
