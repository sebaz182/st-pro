<script setup lang="ts">
import ActiveField from '@/components/catalog/ActiveField.vue';
import FormField from '@/components/settings/FormField.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { normalizeText } from '@/lib/devices';
import type { CatalogTypeRow } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, LoaderCircle, Plus, X } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';

interface ChecklistRow {
    /** Only to keep the focus when the rows move; never sent. */
    uid: number;
    key?: string;
    label: string;
}

const props = defineProps<{
    type: CatalogTypeRow | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{
    name: string;
    requires_imei: boolean;
    sort_order: number | string;
    is_active: boolean;
    accessory_options: string[];
    intake_checklist: { key?: string; label: string }[];
}>({
    name: '',
    requires_imei: false,
    sort_order: 0,
    is_active: true,
    accessory_options: [],
    intake_checklist: [],
});

const accessories = ref<string[]>([]);
const newAccessory = ref('');
const checklist = ref<ChecklistRow[]>([]);
let uid = 0;

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.clearErrors();
    form.name = props.type?.name ?? '';
    form.requires_imei = props.type?.requires_imei ?? false;
    form.sort_order = props.type?.sort_order ?? 0;
    form.is_active = props.type?.is_active ?? true;
    accessories.value = [...(props.type?.accessory_options ?? [])];
    newAccessory.value = '';
    // The keys of the items the type already has are kept; the new ones go without key.
    checklist.value = (props.type?.intake_checklist ?? []).map((item) => ({ uid: ++uid, key: item.key, label: item.label }));
});

function addAccessory(): void {
    const text = newAccessory.value.trim();

    if (text !== '' && !accessories.value.some((item) => normalizeText(item) === normalizeText(text))) {
        accessories.value.push(text);
    }

    newAccessory.value = '';
}

function removeAccessory(index: number): void {
    accessories.value.splice(index, 1);
}

function moveAccessory(index: number, by: -1 | 1): void {
    const target = index + by;

    if (target < 0 || target >= accessories.value.length) {
        return;
    }

    const [item] = accessories.value.splice(index, 1);
    accessories.value.splice(target, 0, item);
}

async function addChecklistItem(): Promise<void> {
    const row: ChecklistRow = { uid: ++uid, label: '' };

    checklist.value.push(row);
    await nextTick();
    document.getElementById(`checklist-item-${row.uid}`)?.focus();
}

function removeChecklistItem(index: number): void {
    checklist.value.splice(index, 1);
}

async function moveChecklistItem(index: number, by: -1 | 1): Promise<void> {
    const target = index + by;

    if (target < 0 || target >= checklist.value.length) {
        return;
    }

    const [item] = checklist.value.splice(index, 1);
    checklist.value.splice(target, 0, item);
    await nextTick();
    // Keep the focus on the button that was used, now in its new row.
    document.getElementById(`checklist-${by === -1 ? 'up' : 'down'}-${item.uid}`)?.focus();
}

const errors = (key: string): string | undefined => (form.errors as Record<string, string | undefined>)[key];

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    form.accessory_options = [...accessories.value];
    form.intake_checklist = checklist.value.map((item) => (item.key ? { key: item.key, label: item.label } : { label: item.label }));

    if (props.type) {
        form.put(route('catalog.types.update', props.type.id), options);
    } else {
        form.post(route('catalog.types.store'), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-2xl">
            <DialogHeader>
                <DialogTitle>{{ type ? $t('catalog.ui.types.edit_title') : $t('catalog.ui.types.create_title') }}</DialogTitle>
                <DialogDescription>{{ $t('catalog.ui.types.description') }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-5" novalidate @submit.prevent="submit">
                <div v-if="type" class="text-sm text-muted-foreground">
                    <Badge variant="outline">
                        {{
                            type.devices_count === 0
                                ? $t('catalog.ui.types.devices_count_zero')
                                : type.devices_count === 1
                                  ? $t('catalog.ui.types.devices_count_one')
                                  : $t('catalog.ui.types.devices_count', { count: String(type.devices_count) })
                        }}
                    </Badge>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField id="type-name" :label="$t('catalog.ui.name')" :error="form.errors.name" required class="sm:col-span-2">
                        <template #default="{ describedBy, invalid }">
                            <Input
                                id="type-name"
                                v-model="form.name"
                                type="text"
                                required
                                autocomplete="off"
                                maxlength="100"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>

                    <FormField
                        id="type-sort"
                        :label="$t('catalog.ui.sort_order')"
                        :error="form.errors.sort_order"
                        :help="$t('catalog.ui.sort_order_help')"
                    >
                        <template #default="{ describedBy, invalid }">
                            <Input
                                id="type-sort"
                                v-model="form.sort_order"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="65535"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>

                    <div class="grid content-start gap-3">
                        <div class="flex items-start gap-3">
                            <Checkbox
                                id="type-imei"
                                class="mt-0.5"
                                :checked="form.requires_imei"
                                aria-describedby="type-imei-help"
                                @update:checked="(value) => (form.requires_imei = value === true)"
                            />
                            <div class="grid gap-0.5">
                                <Label for="type-imei" class="cursor-pointer">{{ $t('catalog.ui.types.requires_imei') }}</Label>
                                <p id="type-imei-help" class="text-xs text-muted-foreground">{{ $t('catalog.ui.types.requires_imei_help') }}</p>
                            </div>
                        </div>
                        <ActiveField id="type-active" v-model="form.is_active" />
                    </div>
                </div>

                <!-- Accessories: chips -->
                <fieldset class="grid gap-2">
                    <legend class="text-sm font-medium">{{ $t('catalog.ui.types.accessories') }}</legend>
                    <p class="text-xs text-muted-foreground">{{ $t('catalog.ui.types.accessories_help') }}</p>

                    <ul v-if="accessories.length > 0" class="flex flex-wrap gap-2">
                        <li
                            v-for="(item, index) in accessories"
                            :key="item"
                            class="inline-flex items-center rounded-full border bg-muted/40 py-0.5 pl-3 pr-1 text-sm"
                        >
                            <span>{{ item }}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :disabled="index === 0"
                                :aria-label="$t('catalog.ui.types.accessory_left', { name: item })"
                                @click="moveAccessory(index, -1)"
                            >
                                <ChevronLeft class="size-4" aria-hidden="true" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :disabled="index === accessories.length - 1"
                                :aria-label="$t('catalog.ui.types.accessory_right', { name: item })"
                                @click="moveAccessory(index, 1)"
                            >
                                <ChevronRight class="size-4" aria-hidden="true" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="$t('catalog.ui.types.accessory_remove', { name: item })"
                                @click="removeAccessory(index)"
                            >
                                <X class="size-4" aria-hidden="true" />
                            </Button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">{{ $t('catalog.ui.types.accessories_empty') }}</p>

                    <div class="flex gap-2">
                        <Input
                            v-model="newAccessory"
                            type="text"
                            maxlength="60"
                            autocomplete="off"
                            :aria-label="$t('catalog.ui.types.accessories')"
                            :placeholder="$t('catalog.ui.types.accessory_placeholder')"
                            @keydown.enter.prevent="addAccessory"
                        />
                        <Button type="button" variant="secondary" class="shrink-0" :disabled="newAccessory.trim() === ''" @click="addAccessory">
                            <Plus aria-hidden="true" />
                            {{ $t('catalog.ui.types.accessory_add') }}
                        </Button>
                    </div>
                    <p v-if="form.errors.accessory_options" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.accessory_options }}</p>
                </fieldset>

                <!-- Checklist: list of items -->
                <fieldset class="grid gap-2">
                    <legend class="text-sm font-medium">{{ $t('catalog.ui.types.checklist') }}</legend>
                    <p class="text-xs text-muted-foreground">{{ $t('catalog.ui.types.checklist_help') }}</p>

                    <ol v-if="checklist.length > 0" class="grid gap-2">
                        <li v-for="(item, index) in checklist" :key="item.uid" class="grid gap-1">
                            <div class="flex items-center gap-1">
                                <span class="w-6 shrink-0 text-right text-sm text-muted-foreground" aria-hidden="true">{{ index + 1 }}.</span>
                                <Input
                                    :id="`checklist-item-${item.uid}`"
                                    v-model="item.label"
                                    type="text"
                                    maxlength="80"
                                    autocomplete="off"
                                    :aria-label="$t('catalog.ui.types.checklist_item', { number: String(index + 1) })"
                                    :aria-invalid="errors(`intake_checklist.${index}.label`) ? 'true' : undefined"
                                    :placeholder="$t('catalog.ui.types.checklist_placeholder')"
                                />
                                <Button
                                    :id="`checklist-up-${item.uid}`"
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="shrink-0"
                                    :disabled="index === 0"
                                    :aria-label="$t('catalog.ui.types.checklist_up', { number: String(index + 1) })"
                                    @click="moveChecklistItem(index, -1)"
                                >
                                    <ArrowUp class="size-4" aria-hidden="true" />
                                </Button>
                                <Button
                                    :id="`checklist-down-${item.uid}`"
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="shrink-0"
                                    :disabled="index === checklist.length - 1"
                                    :aria-label="$t('catalog.ui.types.checklist_down', { number: String(index + 1) })"
                                    @click="moveChecklistItem(index, 1)"
                                >
                                    <ArrowDown class="size-4" aria-hidden="true" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="shrink-0"
                                    :aria-label="$t('catalog.ui.types.checklist_remove', { number: String(index + 1) })"
                                    @click="removeChecklistItem(index)"
                                >
                                    <X class="size-4" aria-hidden="true" />
                                </Button>
                            </div>
                            <p v-if="errors(`intake_checklist.${index}.label`)" class="pl-7 text-sm text-red-600 dark:text-red-500">
                                {{ errors(`intake_checklist.${index}.label`) }}
                            </p>
                        </li>
                    </ol>
                    <p v-else class="text-sm text-muted-foreground">{{ $t('catalog.ui.types.checklist_empty') }}</p>

                    <Button type="button" variant="secondary" class="justify-self-start" @click="addChecklistItem">
                        <Plus aria-hidden="true" />
                        {{ $t('catalog.ui.types.checklist_add') }}
                    </Button>
                    <p v-if="form.errors.intake_checklist" class="text-sm text-red-600 dark:text-red-500">{{ form.errors.intake_checklist }}</p>
                </fieldset>

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="form.processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ type ? $t('catalog.ui.save') : $t('catalog.ui.create_submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
