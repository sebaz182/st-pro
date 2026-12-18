<script setup lang="ts">
/** Internal notes of the work order: list, add, edit and delete (with confirmation). */
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/composables/useFormat';
import type { WorkOrderNoteItem } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Pencil, Trash2 } from 'lucide-vue-next';
import { ref, useId } from 'vue';

const props = defineProps<{
    orderNumber: number;
    notes: WorkOrderNoteItem[];
    canAdd: boolean;
}>();

const id = useId();
const addForm = useForm({ body: '' });
const editForm = useForm({ body: '' });
const editingId = ref<number | null>(null);
const deleting = ref<WorkOrderNoteItem | null>(null);
const deleteOpen = ref(false);
const deleteProcessing = ref(false);

function add(): void {
    addForm.post(route('work-orders.notes.store', props.orderNumber), {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

function startEdit(note: WorkOrderNoteItem): void {
    editingId.value = note.id;
    editForm.body = note.body;
    editForm.clearErrors();
}

function saveEdit(note: WorkOrderNoteItem): void {
    editForm.put(route('work-orders.notes.update', [props.orderNumber, note.id]), {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
    });
}

function askDelete(note: WorkOrderNoteItem): void {
    deleting.value = note;
    deleteOpen.value = true;
}

function destroy(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(route('work-orders.notes.destroy', [props.orderNumber, deleting.value.id]), {
        preserveScroll: true,
        onStart: () => (deleteProcessing.value = true),
        onFinish: () => {
            deleteProcessing.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <div class="grid gap-4">
        <form v-if="canAdd" class="grid gap-2" novalidate @submit.prevent="add">
            <FormField :id="`${id}-new`" :label="$t('work_orders.show.notes_label')" :error="addForm.errors.body">
                <template #default="{ describedBy, invalid }">
                    <Textarea
                        :id="`${id}-new`"
                        v-model="addForm.body"
                        rows="2"
                        maxlength="5000"
                        :placeholder="$t('work_orders.show.notes_placeholder')"
                        :aria-invalid="invalid ? 'true' : undefined"
                        :aria-describedby="describedBy"
                    />
                </template>
            </FormField>
            <div>
                <Button type="submit" size="sm" :disabled="addForm.processing || addForm.body.trim() === ''">
                    <LoaderCircle v-if="addForm.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                    {{ $t('work_orders.show.notes_add') }}
                </Button>
            </div>
        </form>

        <ul v-if="notes.length > 0" class="divide-y rounded-md border">
            <li v-for="note in notes" :key="note.id" class="grid gap-2 p-3">
                <template v-if="editingId === note.id">
                    <form class="grid gap-2" novalidate @submit.prevent="saveEdit(note)">
                        <FormField :id="`${id}-edit-${note.id}`" :label="$t('work_orders.show.notes_edit')" :error="editForm.errors.body">
                            <template #default="{ describedBy, invalid }">
                                <Textarea
                                    :id="`${id}-edit-${note.id}`"
                                    v-model="editForm.body"
                                    rows="3"
                                    maxlength="5000"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    :aria-describedby="describedBy"
                                />
                            </template>
                        </FormField>
                        <div class="flex gap-2">
                            <Button type="submit" size="sm" :disabled="editForm.processing || editForm.body.trim() === ''">
                                <LoaderCircle v-if="editForm.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                                {{ $t('work_orders.show.notes_save') }}
                            </Button>
                            <Button type="button" size="sm" variant="outline" :disabled="editForm.processing" @click="editingId = null">{{
                                $t('ui.common.cancel')
                            }}</Button>
                        </div>
                    </form>
                </template>
                <template v-else>
                    <p class="whitespace-pre-line break-words text-sm">{{ note.body }}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-muted-foreground">
                            {{ $t('work_orders.show.notes_by', { name: note.by ?? '-', date: formatDateTime(note.created_at) ?? '' }) }}
                            <template v-if="note.updated_at && note.updated_at !== note.created_at">
                                ({{ $t('work_orders.show.notes_edited') }})</template
                            >
                        </p>
                        <div v-if="note.can_update || note.can_delete" class="flex gap-1">
                            <Button
                                v-if="note.can_update"
                                type="button"
                                size="icon"
                                variant="ghost"
                                class="size-8"
                                :aria-label="$t('work_orders.show.notes_edit')"
                                @click="startEdit(note)"
                            >
                                <Pencil class="size-4" aria-hidden="true" />
                            </Button>
                            <Button
                                v-if="note.can_delete"
                                type="button"
                                size="icon"
                                variant="ghost"
                                class="size-8 text-destructive hover:text-destructive dark:text-red-400"
                                :aria-label="$t('work_orders.show.notes_delete')"
                                @click="askDelete(note)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>
                </template>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">{{ $t('work_orders.show.notes_empty') }}</p>

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="$t('work_orders.show.notes_delete_title')"
            :description="$t('work_orders.show.notes_delete_description')"
            :confirm-label="$t('ui.common.delete')"
            destructive
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
