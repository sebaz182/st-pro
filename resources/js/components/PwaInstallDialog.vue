<script setup lang="ts">
/** Steps to install the app on an iPhone or iPad (Safari has no install prompt). */
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { usePwaInstall } from '@/composables/usePwaInstall';

const { iosDialogOpen } = usePwaInstall();
</script>

<template>
    <Dialog v-model:open="iosDialogOpen">
        <DialogScrollContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ $t('ui.pwa.ios_title') }}</DialogTitle>
                <DialogDescription>{{ $t('ui.pwa.ios_description') }}</DialogDescription>
            </DialogHeader>
            <ol class="list-decimal space-y-2 pl-5 text-sm">
                <li>{{ $t('ui.pwa.ios_step_share') }}</li>
                <li>{{ $t('ui.pwa.ios_step_add') }}</li>
                <li>{{ $t('ui.pwa.ios_step_confirm') }}</li>
            </ol>
            <DialogFooter>
                <Button type="button" @click="iosDialogOpen = false">{{ $t('ui.pwa.ios_close') }}</Button>
            </DialogFooter>
        </DialogScrollContent>
    </Dialog>
</template>
