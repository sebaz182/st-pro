<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { LoaderCircle } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel: string;
        destructive?: boolean;
        processing?: boolean;
        error?: string | null;
    }>(),
    {
        description: undefined,
        destructive: false,
        processing: false,
        error: null,
    },
);

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    confirm: [];
}>();
</script>

<template>
    <AlertDialog v-model:open="open">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ title }}</AlertDialogTitle>
                <AlertDialogDescription v-if="description">{{ description }}</AlertDialogDescription>
            </AlertDialogHeader>

            <slot />

            <InputError v-if="error" :message="error" role="alert" />

            <AlertDialogFooter>
                <AlertDialogCancel :disabled="processing">{{ $t('ui.common.cancel') }}</AlertDialogCancel>
                <Button :variant="destructive ? 'destructive' : 'default'" :disabled="processing" @click="emit('confirm')">
                    <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                    {{ confirmLabel }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
