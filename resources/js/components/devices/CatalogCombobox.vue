<script setup lang="ts">
/**
 * Selector with search for catalog lists (types, brands, models). When what
 * was typed has no exact match and `creatable` is on, it offers
 * "+ Agregar «texto»" and emits `create` with the text.
 */
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { normalizeText } from '@/lib/devices';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown, LoaderCircle, X } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

interface Item {
    id: number;
    name: string;
}

const props = withDefaults(
    defineProps<{
        id: string;
        items: Item[];
        placeholder: string;
        searchPlaceholder: string;
        emptyText: string;
        /** Text of the "add" row: receives what was typed. */
        createLabel?: (text: string) => string;
        clearLabel?: string;
        clearable?: boolean;
        creatable?: boolean;
        creating?: boolean;
        disabled?: boolean;
        invalid?: boolean;
        describedBy?: string;
    }>(),
    {
        createLabel: undefined,
        clearLabel: undefined,
        clearable: false,
        creatable: false,
        creating: false,
        disabled: false,
        invalid: false,
        describedBy: undefined,
    },
);

const model = defineModel<number | null>({ default: null });

const emit = defineEmits<{
    create: [text: string];
}>();

const open = ref(false);
const query = ref('');
const active = ref(0);
const searchInput = ref<HTMLInputElement | null>(null);

const listboxId = computed(() => `${props.id}-listbox`);
const selected = computed(() => props.items.find((item) => item.id === model.value) ?? null);

type Row = { kind: 'item'; item: Item } | { kind: 'create'; text: string };

const rows = computed<Row[]>(() => {
    const needle = normalizeText(query.value);
    const matches = props.items.filter((item) => needle === '' || normalizeText(item.name).includes(needle));
    const list: Row[] = matches.map((item) => ({ kind: 'item', item }));
    const exact = props.items.some((item) => normalizeText(item.name) === needle);

    if (props.creatable && needle !== '' && !exact) {
        list.push({ kind: 'create', text: query.value.trim() });
    }

    return list;
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    query.value = '';
    active.value = Math.max(
        0,
        props.items.findIndex((item) => item.id === model.value),
    );
});

watch(query, () => {
    active.value = 0;
});

function choose(row: Row): void {
    if (row.kind === 'create') {
        emit('create', row.text);
    } else {
        model.value = row.item.id;
    }

    open.value = false;
}

/** The search box gets the focus as soon as the list opens (Radix would focus the first button). */
function focusSearch(event: Event): void {
    event.preventDefault();
    searchInput.value?.focus();
}

function clear(): void {
    model.value = null;
    open.value = false;
}

function onKeydown(event: KeyboardEvent): void {
    const last = rows.value.length - 1;

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        active.value = active.value >= last ? 0 : active.value + 1;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = active.value <= 0 ? last : active.value - 1;
    } else if (event.key === 'Enter') {
        event.preventDefault();

        if (rows.value[active.value]) {
            choose(rows.value[active.value]);
        }
    }

    nextTick(() => document.getElementById(`${props.id}-option-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                :id="id"
                type="button"
                variant="outline"
                role="combobox"
                :aria-expanded="open"
                aria-haspopup="listbox"
                :aria-controls="open ? listboxId : undefined"
                :aria-invalid="invalid ? 'true' : undefined"
                :aria-describedby="describedBy"
                :disabled="disabled || creating"
                :class="cn('w-full justify-between font-normal', !selected && 'text-muted-foreground', invalid && 'border-destructive')"
            >
                <span class="truncate">{{ selected?.name ?? placeholder }}</span>
                <LoaderCircle v-if="creating" class="size-4 shrink-0 animate-spin" aria-hidden="true" />
                <ChevronsUpDown v-else class="size-4 shrink-0 opacity-50" aria-hidden="true" />
            </Button>
        </PopoverTrigger>

        <PopoverContent class="w-[--radix-popover-trigger-width] min-w-56 p-0" align="start" @open-auto-focus="focusSearch">
            <div class="flex items-center gap-1 border-b p-2">
                <input
                    ref="searchInput"
                    v-model="query"
                    type="text"
                    role="combobox"
                    autocomplete="off"
                    maxlength="150"
                    aria-expanded="true"
                    :aria-controls="listboxId"
                    :aria-activedescendant="rows.length > 0 ? `${id}-option-${active}` : undefined"
                    :aria-label="searchPlaceholder"
                    :placeholder="searchPlaceholder"
                    class="h-9 w-full rounded-md bg-transparent px-2 text-sm outline-none placeholder:text-muted-foreground"
                    @keydown="onKeydown"
                />
                <Button
                    v-if="clearable && selected"
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8 shrink-0"
                    :aria-label="clearLabel ?? $t('devices.form.clear_selection')"
                    @click="clear"
                >
                    <X class="size-4" aria-hidden="true" />
                </Button>
            </div>

            <ul :id="listboxId" role="listbox" :aria-label="placeholder" class="max-h-64 overflow-y-auto p-1">
                <li
                    v-for="(row, index) in rows"
                    :id="`${id}-option-${index}`"
                    :key="row.kind === 'item' ? row.item.id : 'create'"
                    role="option"
                    :aria-selected="row.kind === 'item' && row.item.id === model"
                    :class="
                        cn(
                            'flex cursor-pointer items-center gap-2 rounded-sm px-2 py-2 text-sm',
                            index === active && 'bg-accent text-accent-foreground',
                            row.kind === 'create' && 'font-medium',
                        )
                    "
                    @mousemove="active = index"
                    @click="choose(row)"
                >
                    <template v-if="row.kind === 'item'">
                        <Check :class="cn('size-4 shrink-0', row.item.id === model ? 'opacity-100' : 'opacity-0')" aria-hidden="true" />
                        <span class="truncate">{{ row.item.name }}</span>
                    </template>
                    <span v-else class="truncate">{{ createLabel ? createLabel(row.text) : row.text }}</span>
                </li>
                <li v-if="rows.length === 0" class="px-2 py-6 text-center text-sm text-muted-foreground" role="presentation">
                    {{ emptyText }}
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>
