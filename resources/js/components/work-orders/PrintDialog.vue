<script setup lang="ts">
/**
 * What to print: the intake receipt (A4, two copies) and the label of the
 * device (one label). Both open in a new tab so the browser prints them.
 * There is no thermal ticket of the receipt.
 */
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import type { WorkOrderDocument, WorkOrderUrls } from '@/types';
import { FileText, Tag } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    documents: WorkOrderDocument[];
    urls: WorkOrderUrls;
}>();

const open = defineModel<boolean>('open', { default: false });

const receipt = computed(() => props.documents.find((document) => document.type === 'intake_receipt' && document.current) ?? null);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ $t('work_orders.print.title') }}</DialogTitle>
                <DialogDescription>{{ $t('work_orders.print.description') }}</DialogDescription>
            </DialogHeader>

            <ul class="grid gap-3">
                <li class="flex items-start gap-3 rounded-md border p-3">
                    <FileText class="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <div class="grid flex-1 gap-1">
                        <p class="font-medium">{{ $t('work_orders.print.receipt') }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ receipt ? $t('work_orders.print.receipt_help') : $t('work_orders.print.receipt_missing') }}
                        </p>
                        <div v-if="receipt" class="pt-1">
                            <Button size="sm" as-child>
                                <a :href="receipt.url" target="_blank" rel="noopener">{{ $t('work_orders.print.receipt_open') }}</a>
                            </Button>
                        </div>
                    </div>
                </li>
                <li class="flex items-start gap-3 rounded-md border p-3">
                    <Tag class="mt-0.5 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <div class="grid flex-1 gap-1">
                        <p class="font-medium">{{ $t('work_orders.print.label') }}</p>
                        <p class="text-sm text-muted-foreground">{{ $t('work_orders.print.label_help') }}</p>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <Button size="sm" as-child>
                                <a :href="urls.label" target="_blank" rel="noopener">{{ $t('work_orders.print.label_open') }}</a>
                            </Button>
                            <Button size="sm" variant="outline" as-child>
                                <a :href="urls.label_pdf" target="_blank" rel="noopener" :title="$t('work_orders.print.label_pdf_help')">{{
                                    $t('work_orders.print.label_pdf')
                                }}</a>
                            </Button>
                        </div>
                    </div>
                </li>
            </ul>

            <DialogFooter>
                <Button type="button" variant="outline" @click="open = false">{{ $t('work_orders.print.done') }}</Button>
            </DialogFooter>
        </DialogScrollContent>
    </Dialog>
</template>
