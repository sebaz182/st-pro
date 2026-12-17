<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import type { UserAction, UserActionTarget } from '@/types';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    action: UserAction | null;
    user: UserActionTarget | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const processing = ref(false);
const error = ref<string | null>(null);

watch(open, (isOpen) => {
    if (isOpen) {
        error.value = null;
    }
});

const texts = computed(() => {
    if (!props.action || !props.user) {
        return { title: '', description: '', confirm: '' };
    }

    const replacements = { name: props.user.name, email: props.user.email };
    // Activating someone who never accepted the invitation sends a new one.
    const descriptionKey = props.action === 'activate' && props.user.awaiting_invitation ? 'description_pending' : 'description';

    return {
        title: trans(`users.confirm.${props.action}.title`, replacements),
        description: trans(`users.confirm.${props.action}.${descriptionKey}`, replacements),
        confirm: trans(`users.confirm.${props.action}.action`),
    };
});

const destructive = computed(() => props.action === 'deactivate' || props.action === 'delete');

function confirm(): void {
    if (!props.action || !props.user) {
        return;
    }

    const id = props.user.id;
    const options = {
        preserveScroll: true,
        onStart: () => {
            processing.value = true;
            error.value = null;
        },
        onSuccess: () => {
            open.value = false;
        },
        onError: (errors: Record<string, string>) => {
            // Business rule errors arrive as "user" (e.g. last administrator).
            error.value = errors.user ?? Object.values(errors)[0] ?? trans('ui.common.error_title');
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    switch (props.action) {
        case 'resend_invitation':
            router.post(route('users.invitation.resend', id), {}, options);
            break;
        case 'send_password_reset':
            router.post(route('users.password-reset.send', id), {}, options);
            break;
        case 'deactivate':
            router.post(route('users.deactivate', id), {}, options);
            break;
        case 'activate':
            router.post(route('users.activate', id), {}, options);
            break;
        case 'delete':
            router.delete(route('users.destroy', id), options);
            break;
    }
}
</script>

<template>
    <ConfirmDialog
        v-model:open="open"
        :title="texts.title"
        :description="texts.description"
        :confirm-label="texts.confirm"
        :destructive="destructive"
        :processing="processing"
        :error="error"
        @confirm="confirm"
    />
</template>
