<script setup lang="ts">
/** Frame of the small dialogs of the work order card: title, a form in the body and cancel / submit buttons. */
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { LoaderCircle } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        submitLabel: string;
        processing?: boolean;
        destructive?: boolean;
    }>(),
    { description: undefined, processing: false, destructive: false },
);

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{ submit: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-lg">
            <form class="grid gap-4" novalidate @submit.prevent="emit('submit')">
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">{{ description }}</DialogDescription>
                </DialogHeader>

                <slot />

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button type="submit" :variant="destructive ? 'destructive' : 'default'" :disabled="processing">
                        <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
