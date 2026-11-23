<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { File, Image, LogOut, MessageCircle, Paperclip, Plus, Send, Users, X } from '@lucide/vue';
import { computed, nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { HttpError, http } from '../../../http';
import type { AppPageProps } from '../../../types/page';

interface UserOption { id: number; name: string }
interface MessageAuthor { id: number | null; name: string }
interface Attachment { id: number; name: string; mime_type: string | null; size: number | null; url: string }
interface Message { id: number; conversation_id: number; author: MessageAuthor; content: string; type: 'text' | 'file' | 'image' | 'tag'; created_at: string; attachment: Attachment | null }
interface Conversation { id: number; type: 'direct' | 'group' | 'system'; title: string; participants: UserOption[]; unread_count: number; updated_at: string | null; latest_message: Message | null; can_leave: boolean; can_send: boolean }

const props = defineProps<{ conversations: Conversation[]; users: UserOption[] }>();
const page = usePage<AppPageProps>();
const conversations = ref<Conversation[]>(props.conversations.map((item) => ({ ...item })));
const requestedConversation = Number(new URLSearchParams(window.location.search).get('conversation'));
const selectedId = ref<number | null>(conversations.value.find((item) => item.id === requestedConversation)?.id ?? conversations.value[0]?.id ?? null);
const messages = ref<Message[]>([]);
const readReceipts = ref<Record<number, string | null>>({});
const loading = ref(false);
const sending = ref(false);
const draftKey = `chat-draft:${page.props.auth.user?.id}:${page.props.dealer?.id}`;
const messageText = ref(typeof window === 'undefined' ? '' : (sessionStorage.getItem(draftKey) || ''));
if (typeof window !== 'undefined') sessionStorage.removeItem(draftKey);
const file = ref<File | null>(null);
const error = ref('');
const newDialogOpen = ref(false);
const newType = ref<'direct' | 'group'>('direct');
const newTitle = ref('');
const participantIds = ref<number[]>([]);
const messageList = ref<HTMLElement | null>(null);
const selected = computed(() => conversations.value.find((item) => item.id === selectedId.value) ?? null);

const scrollToBottom = async (): Promise<void> => { await nextTick(); if (messageList.value) messageList.value.scrollTop = messageList.value.scrollHeight; };
const loadMessages = async (conversation: Conversation): Promise<void> => {
    selectedId.value = conversation.id;
    loading.value = true;
    error.value = '';
    try {
        const response = await http<{ messages: Message[]; read_receipts: Record<number, string | null> }>(`/app/chat/conversations/${conversation.id}/messages`);
        if (selectedId.value !== conversation.id) return;
        messages.value = response.messages; readReceipts.value = response.read_receipts; conversation.unread_count = 0; await scrollToBottom();
    } catch { if (selectedId.value === conversation.id) error.value = 'Messages could not be loaded. Select the conversation to retry.'; }
    finally { if (selectedId.value === conversation.id) loading.value = false; }
};
if (selected.value) void loadMessages(selected.value);

useEcho<{ message: Message }>(`user.${page.props.auth.user?.id ?? 0}`, '.conversation.message', ({ message }) => {
    const conversation = conversations.value.find((item) => item.id === message.conversation_id);
    if (!conversation) {
        window.location.reload();
        return;
    }
    conversation.latest_message = message;
    conversation.updated_at = message.created_at;
    conversations.value = [conversation, ...conversations.value.filter((item) => item.id !== conversation.id)];

    if (selectedId.value === message.conversation_id) {
        if (!messages.value.some((item) => item.id === message.id)) messages.value.push(message);
        if (!document.hidden) { conversation.unread_count = 0; void http(`/app/chat/conversations/${conversation.id}/read`, { method: 'PATCH' }); }
        else if (message.author.id !== page.props.auth.user?.id) conversation.unread_count += 1;
        void scrollToBottom();
    } else if (message.author.id !== page.props.auth.user?.id) {
        conversation.unread_count += 1;
    }
});

useEcho<{ conversation_id: number; user_id: number; read_at: string }>(`user.${page.props.auth.user?.id ?? 0}`, '.conversation.read', (receipt) => {
    if (selectedId.value === receipt.conversation_id) readReceipts.value[receipt.user_id] = receipt.read_at;
});
const receiptLabel = (message: Message): string => {
    const others = selected.value?.participants.filter((user) => user.id !== page.props.auth.user?.id) || [];
    const read = others.length > 0 && others.every((user) => {
        const readAt = readReceipts.value[user.id];
        return readAt && new Date(readAt.includes('T') ? readAt : `${readAt.replace(' ', 'T')}Z`).getTime() >= new Date(message.created_at).getTime();
    });
    return read ? 'Read' : 'Sent';
};

const sameGroup = (before: Message | undefined, after: Message | undefined): boolean => {
    if (!before || !after || before.author.id !== after.author.id || before.author.name !== after.author.name) return false;
    const start = new Date(before.created_at); const end = new Date(after.created_at);
    const difference = end.getTime() - start.getTime();
    return difference >= 0 && difference <= 180000 && start.toLocaleDateString('en-IE', {timeZone:'Europe/Dublin'}) === end.toLocaleDateString('en-IE', {timeZone:'Europe/Dublin'});
};
const readVisibleConversation = (): void => { if (!document.hidden && selected.value) { selected.value.unread_count = 0; void http(`/app/chat/conversations/${selected.value.id}/read`, { method:'PATCH' }).catch(() => undefined); } };
onMounted(() => document.addEventListener('visibilitychange', readVisibleConversation));
onBeforeUnmount(() => document.removeEventListener('visibilitychange', readVisibleConversation));

const sendMessage = async (): Promise<void> => {
    if (sending.value || !selected.value || (!messageText.value.trim() && !file.value)) return;
    sending.value = true;
    error.value = '';
    const data = new FormData();
    if (messageText.value.trim()) data.append('content', messageText.value.trim());
    if (file.value) data.append('file', file.value);
    try {
        await http(`/app/chat/conversations/${selected.value.id}/messages`, { method: 'POST', body: data });
        messageText.value = '';
        file.value = null;
        await loadMessages(selected.value);
    } catch (exception) {
        error.value = exception instanceof HttpError ? exception.message : 'Message could not be sent.';
    } finally { sending.value = false; }
};

const createConversation = async (): Promise<void> => {
    error.value = '';
    try {
        const response = await http<{ conversation: Conversation }>('/app/chat/conversations', {
            method: 'POST',
            body: JSON.stringify({ type: newType.value, title: newTitle.value || null, participant_ids: participantIds.value }),
        });
        const existing = conversations.value.find((item) => item.id === response.conversation.id);
        if (!existing) conversations.value.unshift(response.conversation);
        newDialogOpen.value = false;
        participantIds.value = [];
        newTitle.value = '';
        await loadMessages(existing ?? response.conversation);
    } catch (exception) {
        const data = exception instanceof HttpError ? exception.data : {};
        const errors = (data.errors ?? {}) as Record<string, string[]>;
        error.value = Object.values(errors)[0]?.[0] ?? (exception instanceof Error ? exception.message : 'Conversation could not be created.');
    }
};

const leaveConversation = async (): Promise<void> => {
    if (!selected.value?.can_leave || !window.confirm('Leave this group conversation?')) return;
    await http(`/app/chat/conversations/${selected.value.id}/leave`, { method: 'DELETE' });
    conversations.value = conversations.value.filter((item) => item.id !== selectedId.value);
    selectedId.value = conversations.value[0]?.id ?? null;
    messages.value = [];
    if (conversations.value[0]) await loadMessages(conversations.value[0]);
};

const onFile = (event: Event): void => { file.value = (event.target as HTMLInputElement).files?.[0] ?? null; };
const formatTime = (value: string): string => new Date(value).toLocaleString('en-IE', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Europe/Dublin' });
const fileSize = (size: number | null): string => size === null ? '' : size < 1024 * 1024 ? `${Math.ceil(size / 1024)} KB` : `${(size / 1024 / 1024).toFixed(1)} MB`;
</script>

<template>
    <Head title="Chat" />
    <DealerLayout>
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Workspace</div><h1 class="text-2xl font-bold text-slate-950">Chat</h1><p class="mt-1 text-sm text-slate-500">Real-time conversations with your dealer team.</p></div><button type="button" class="h2o-button-primary" @click="newDialogOpen = true"><Plus :size="18" /> New conversation</button></div>

        <section class="grid min-h-[620px] overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm lg:h-[calc(100vh-13rem)] lg:grid-cols-[20rem_minmax(0,1fr)]">
            <aside class="max-h-72 overflow-y-auto border-b border-slate-200 lg:max-h-none lg:border-b-0 lg:border-r">
                <div v-if="!conversations.length" class="px-5 py-12 text-center text-sm text-slate-500"><MessageCircle class="mx-auto mb-3 text-slate-300" :size="34" />Start a direct or group conversation.</div>
                <button v-for="conversation in conversations" :key="conversation.id" type="button" class="flex w-full items-start gap-3 border-b border-slate-100 px-4 py-3.5 text-left hover:bg-slate-50" :class="selectedId === conversation.id ? 'bg-h2o-50/70' : ''" @click="loadMessages(conversation)">
                    <div class="grid size-10 shrink-0 place-items-center rounded-full bg-h2o-100 text-h2o-900"><Users v-if="conversation.type === 'group'" :size="18" /><MessageCircle v-else :size="18" /></div>
                    <div class="min-w-0 flex-1"><div class="flex items-center justify-between gap-2"><div class="truncate font-bold text-slate-900">{{ conversation.title }}</div><span v-if="conversation.unread_count" class="grid min-h-5 min-w-5 place-items-center rounded-full bg-h2o-800 px-1 text-[10px] font-bold text-white">{{ conversation.unread_count }}</span></div><div class="mt-0.5 truncate text-xs text-slate-500">{{ conversation.latest_message?.content || conversation.latest_message?.attachment?.name || 'No messages yet' }}</div></div>
                </button>
            </aside>

            <div v-if="selected" class="flex min-h-[32rem] min-w-0 flex-col">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 sm:px-5"><div><div class="font-bold text-slate-950">{{ selected.title }}</div><div class="text-xs text-slate-500">{{ selected.participants.map((user) => user.name).join(', ') }}</div></div><button v-if="selected.can_leave" type="button" class="h2o-button-secondary px-3" title="Leave group" @click="leaveConversation"><LogOut :size="17" /></button></header>
                <div ref="messageList" class="flex-1 overflow-y-auto bg-slate-50/50 p-4 sm:p-5">
                    <div v-if="loading" class="py-10 text-center text-sm text-slate-500">Loading messages...</div>
                    <div v-for="(message, index) in messages" :key="message.id" class="flex" :class="[message.author.id === page.props.auth.user?.id ? 'justify-end' : 'justify-start', sameGroup(messages[index - 1], message) ? 'mt-1' : 'mt-3']">
                        <div class="max-w-[85%] rounded-lg border px-3.5 py-2.5 shadow-sm sm:max-w-[70%]" :class="message.author.id === page.props.auth.user?.id ? 'border-h2o-700 bg-h2o-800 text-white' : 'border-slate-200 bg-white text-slate-800'">
                            <div v-if="message.author.id !== page.props.auth.user?.id && !sameGroup(messages[index - 1], message)" class="mb-1 text-xs font-bold text-h2o-800">{{ message.author.name }}</div>
                            <p v-if="message.content" class="whitespace-pre-wrap break-words text-sm">{{ message.content }}</p>
                            <a v-if="message.attachment" :href="message.attachment.url" target="_blank" class="mt-2 block overflow-hidden rounded-md border" :class="message.author.id === page.props.auth.user?.id ? 'border-white/25 bg-white/10' : 'border-slate-200 bg-slate-50'">
                                <img v-if="message.type === 'image'" :src="message.attachment.url" :alt="message.attachment.name" class="max-h-64 w-full object-contain">
                                <span v-else class="flex items-center gap-2 p-3"><File :size="19" /><span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ message.attachment.name }}</span><span class="text-xs opacity-70">{{ fileSize(message.attachment.size) }}</span></span></span>
                            </a>
                            <div v-if="!sameGroup(message, messages[index + 1])" class="mt-1 text-right text-[10px] opacity-65">{{ formatTime(message.created_at) }} <span v-if="message.author.id === page.props.auth.user?.id"> | {{ receiptLabel(message) }}</span></div>
                        </div>
                    </div>
                </div>
                <form v-if="selected.can_send" class="border-t border-slate-200 bg-white p-3 sm:p-4" @submit.prevent="sendMessage"><div v-if="error" class="mb-2 text-sm font-semibold text-red-600">{{ error }}</div><div v-if="file" class="mb-2 flex items-center justify-between rounded-md bg-slate-100 px-3 py-2 text-sm"><span class="truncate">{{ file.name }}</span><button type="button" title="Remove attachment" @click="file = null"><X :size="16" /></button></div><div class="flex items-end gap-2"><label class="grid size-10 shrink-0 cursor-pointer place-items-center rounded-md border border-slate-300 text-slate-600 hover:bg-slate-50" title="Attach file"><Paperclip :size="18" /><input type="file" class="sr-only" @change="onFile"></label><textarea v-model="messageText" rows="1" class="h2o-field min-h-10 flex-1 resize-y" placeholder="Write a message" @keydown.enter.exact.prevent="sendMessage" /><button type="submit" class="h2o-button-primary size-10 px-0" :disabled="sending" title="Send"><Send :size="18" /></button></div></form>
                <div v-else class="border-t border-slate-200 bg-slate-50 px-4 py-3 text-center text-xs font-semibold text-slate-500">System conversations are read-only.</div>
            </div>
            <div v-else class="hidden place-items-center text-center text-slate-500 lg:grid"><div><MessageCircle class="mx-auto text-slate-300" :size="42" /><div class="mt-3 font-semibold">Select a conversation</div></div></div>
        </section>

        <div v-if="newDialogOpen" class="fixed inset-0 z-[70] grid place-items-center bg-slate-950/50 p-4" @click.self="newDialogOpen = false"><form class="w-full max-w-lg rounded-lg bg-white shadow-2xl" @submit.prevent="createConversation"><div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div class="text-lg font-bold text-slate-950">New conversation</div><button type="button" class="grid size-9 place-items-center rounded-md hover:bg-slate-100" @click="newDialogOpen = false"><X :size="20" /></button></div><div class="space-y-4 p-5"><div class="grid grid-cols-2 gap-2"><button type="button" class="rounded-md border px-3 py-2 text-sm font-bold" :class="newType === 'direct' ? 'border-h2o-800 bg-h2o-50 text-h2o-900' : 'border-slate-300'" @click="newType = 'direct'; participantIds = participantIds.slice(0, 1)">Direct</button><button type="button" class="rounded-md border px-3 py-2 text-sm font-bold" :class="newType === 'group' ? 'border-h2o-800 bg-h2o-50 text-h2o-900' : 'border-slate-300'" @click="newType = 'group'">Group</button></div><label v-if="newType === 'group'"><span class="h2o-label">Group title</span><input v-model="newTitle" class="h2o-field mt-1 w-full" maxlength="255" required></label><div><div class="h2o-label mb-2">Participants</div><div class="max-h-64 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2"><label v-for="user in users" :key="user.id" class="flex cursor-pointer items-center gap-3 rounded-md px-3 py-2 hover:bg-slate-50"><input v-model="participantIds" :type="newType === 'direct' ? 'radio' : 'checkbox'" :value="user.id" name="participants" class="size-4 border-slate-300 text-h2o-800"><span class="text-sm font-semibold text-slate-700">{{ user.name }}</span></label></div></div><div v-if="error" class="text-sm font-semibold text-red-600">{{ error }}</div></div><div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4"><button type="button" class="h2o-button-secondary" @click="newDialogOpen = false">Cancel</button><button type="submit" class="h2o-button-primary">Create</button></div></form></div>
    </DealerLayout>
</template>
