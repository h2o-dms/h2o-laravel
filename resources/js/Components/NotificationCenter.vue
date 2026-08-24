<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { http } from '../http';
import type { AppPageProps, InternalNotification } from '../types/page';

const page = usePage<AppPageProps>();
const open = ref(false);
const notifications = ref<InternalNotification[]>([...page.props.communications.notifications.latest]);
const unreadCount = ref(page.props.communications.notifications.unread_count);
const userId = computed(() => page.props.auth.user?.id ?? 0);

useEcho<{ notification: InternalNotification }>(`user.${userId.value}`, '.notification.created', ({ notification }) => {
    if (!notifications.value.some((item) => item.id === notification.id)) {
        notifications.value.unshift(notification);
        notifications.value = notifications.value.slice(0, 10);
        unreadCount.value += 1;
    }
});

const markRead = async (notification: InternalNotification): Promise<void> => {
    if (notification.read_at) return;
    const response = await http<{ read_at: string }>(`/app/notifications/${notification.id}/read`, { method: 'PATCH' });
    notification.read_at = response.read_at;
    unreadCount.value = Math.max(0, unreadCount.value - 1);
};

const markAllRead = async (): Promise<void> => {
    await http('/app/notifications/read-all', { method: 'PATCH' });
    notifications.value.forEach((item) => { item.read_at = item.read_at ?? new Date().toISOString(); });
    unreadCount.value = 0;
};

const closeOnOutsideClick = (event: MouseEvent): void => {
    if (!(event.target as Element).closest('[data-notification-center]')) open.value = false;
};
onMounted(() => document.addEventListener('click', closeOnOutsideClick));
onUnmounted(() => document.removeEventListener('click', closeOnOutsideClick));
</script>

<template>
    <div class="relative" data-notification-center>
        <button type="button" class="relative grid size-10 place-items-center rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50" aria-label="Notifications" @click="open = !open">
            <Bell :size="19" />
            <span v-if="unreadCount" class="absolute -right-1 -top-1 grid min-h-5 min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{{ unreadCount > 99 ? '99+' : unreadCount }}</span>
        </button>
        <div v-if="open" class="absolute right-0 top-12 z-50 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <div class="font-bold text-slate-900">Notifications</div>
                <button v-if="unreadCount" type="button" class="flex items-center gap-1 text-xs font-semibold text-h2o-800 hover:text-h2o-950" @click="markAllRead"><CheckCheck :size="15" /> Mark all read</button>
            </div>
            <div class="max-h-96 overflow-y-auto">
                <div v-if="!notifications.length" class="px-5 py-10 text-center text-sm text-slate-500">No notifications yet.</div>
                <component :is="notification.link ? Link : 'button'" v-for="notification in notifications" :key="notification.id" :href="notification.link ?? undefined" type="button" class="block w-full border-b border-slate-100 px-4 py-3 text-left hover:bg-slate-50" :class="!notification.read_at ? 'bg-h2o-50/60' : ''" @click="markRead(notification)">
                    <div class="text-sm font-bold text-slate-900">{{ notification.title }}</div>
                    <div v-if="notification.body" class="mt-0.5 text-xs text-slate-600">{{ notification.body }}</div>
                    <div class="mt-1 text-[11px] text-slate-400">{{ new Date(notification.created_at).toLocaleString('en-IE') }}</div>
                </component>
            </div>
        </div>
    </div>
</template>
