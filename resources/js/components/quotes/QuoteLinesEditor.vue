<script setup lang="ts">
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatCents } from '@/lib/quotes';
import type { QuoteFormLine, QuoteOption } from '@/types';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-vue-next';
import { nextTick, useId } from 'vue';

const props = defineProps<{
    kinds: QuoteOption[];
    max: number;
    errors: Record<string, string>;
    lineTotals: (bigint | null)[];
}>();

const lines = defineModel<QuoteFormLine[]>('lines', { required: true });

const root = useId();
let sequence = Math.max(0, ...lines.value.map((line) => line.uid));

function blank(): QuoteFormLine {
    sequence += 1;

    return { uid: sequence, kind: 'labor', description: '', quantity: '1', unit_price: '' };
}

async function add(): Promise<void> {
    if (lines.value.length >= props.max) {
        return;
    }

    const line = blank();

    lines.value = [...lines.value, line];
    await nextTick();
    document.getElementById(`${root}-${line.uid}-description`)?.focus();
}

function remove(index: number): void {
    lines.value = lines.value.filter((_, position) => position !== index);
}

function move(index: number, delta: number): void {
    const target = index + delta;

    if (target < 0 || target >= lines.value.length) {
        return;
    }

    const copy = [...lines.value];
    [copy[index], copy[target]] = [copy[target], copy[index]];
    lines.value = copy;
}

function update(index: number, patch: Partial<QuoteFormLine>): void {
    lines.value = lines.value.map((line, position) => (position === index ? { ...line, ...patch } : line));
}

const error = (index: number, field: string) => props.errors[`lines.${index}.${field}`];
</script>

<template>
    <div class="grid gap-3">
        <!-- Column titles: only where each line is a row -->
        <div
            class="hidden gap-3 px-3 text-xs font-medium text-muted-foreground xl:grid xl:grid-cols-[14rem_1fr_6rem_9rem_9rem_7.5rem]"
            aria-hidden="true"
        >
            <span>{{ $t('quotes.editor.line_kind') }}</span>
            <span>{{ $t('quotes.editor.line_description') }}</span>
            <span>{{ $t('quotes.editor.line_quantity') }}</span>
            <span>{{ $t('quotes.editor.line_price') }}</span>
            <span>{{ $t('quotes.editor.line_amount') }}</span>
            <span />
        </div>

        <ul class="grid gap-3">
            <li
                v-for="(line, index) in lines"
                :key="line.uid"
                class="grid gap-3 rounded-lg border bg-card p-3 xl:grid-cols-[14rem_1fr_6rem_9rem_9rem_7.5rem] xl:items-start"
            >
                <fieldset class="grid gap-1.5">
                    <legend class="text-sm font-medium xl:sr-only">
                        {{ $t('quotes.editor.line_kind_of', { number: String(index + 1) }) }}
                    </legend>
                    <div class="flex flex-wrap gap-1.5" role="group">
                        <Button
                            v-for="kind in kinds"
                            :key="kind.value"
                            type="button"
                            size="sm"
                            :variant="line.kind === kind.value ? 'default' : 'outline'"
                            :aria-pressed="line.kind === kind.value"
                            class="h-9 px-2.5"
                            @click="update(index, { kind: kind.value as QuoteFormLine['kind'] })"
                        >
                            {{ kind.label }}
                        </Button>
                    </div>
                    <p v-if="error(index, 'kind')" class="text-sm text-red-600 dark:text-red-500">{{ error(index, 'kind') }}</p>
                </fieldset>

                <FormField
                    :id="`${root}-${line.uid}-description`"
                    :label="$t('quotes.editor.line_description')"
                    :error="error(index, 'description')"
                    class="xl:[&>label]:sr-only"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            :id="`${root}-${line.uid}-description`"
                            :model-value="line.description"
                            maxlength="255"
                            autocomplete="off"
                            :placeholder="$t('quotes.editor.line_description_placeholder')"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                            @update:model-value="(value) => update(index, { description: String(value) })"
                        />
                    </template>
                </FormField>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:contents">
                    <FormField
                        :id="`${root}-${line.uid}-quantity`"
                        :label="$t('quotes.editor.line_quantity')"
                        :error="error(index, 'quantity')"
                        class="xl:[&>label]:sr-only"
                    >
                        <template #default="{ describedBy, invalid }">
                            <Input
                                :id="`${root}-${line.uid}-quantity`"
                                :model-value="line.quantity"
                                inputmode="decimal"
                                autocomplete="off"
                                class="tabular-nums"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                                @update:model-value="(value) => update(index, { quantity: String(value) })"
                            />
                        </template>
                    </FormField>
                    <FormField
                        :id="`${root}-${line.uid}-price`"
                        :label="$t('quotes.editor.line_price')"
                        :error="error(index, 'unit_price')"
                        class="xl:[&>label]:sr-only"
                    >
                        <template #default="{ describedBy, invalid }">
                            <Input
                                :id="`${root}-${line.uid}-price`"
                                :model-value="line.unit_price"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0,00"
                                class="tabular-nums"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                                @update:model-value="(value) => update(index, { unit_price: String(value) })"
                            />
                        </template>
                    </FormField>
                    <div class="col-span-2 grid content-start gap-1.5 sm:col-span-1">
                        <span class="text-sm font-medium leading-none xl:sr-only">{{ $t('quotes.editor.line_amount') }}</span>
                        <p class="flex h-9 items-center text-sm font-semibold tabular-nums" aria-live="polite">
                            {{ lineTotals[index] === null || lineTotals[index] === undefined ? '-' : formatCents(lineTotals[index]) }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-1 xl:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-9"
                        :disabled="index === 0"
                        :aria-label="$t('quotes.editor.line_up', { number: String(index + 1) })"
                        @click="move(index, -1)"
                    >
                        <ArrowUp aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-9"
                        :disabled="index === lines.length - 1"
                        :aria-label="$t('quotes.editor.line_down', { number: String(index + 1) })"
                        @click="move(index, 1)"
                    >
                        <ArrowDown aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-9 text-destructive hover:text-destructive dark:text-red-400"
                        :disabled="lines.length === 1"
                        :aria-label="$t('quotes.editor.line_remove', { number: String(index + 1) })"
                        @click="remove(index)"
                    >
                        <Trash2 aria-hidden="true" />
                    </Button>
                </div>
            </li>
        </ul>

        <div class="flex flex-wrap items-center gap-3">
            <Button type="button" variant="outline" :disabled="lines.length >= max" @click="add">
                <Plus aria-hidden="true" />{{ $t('quotes.editor.add_line') }}
            </Button>
            <p v-if="lines.length >= max" class="text-sm text-muted-foreground">{{ $t('quotes.editor.max_lines', { max: String(max) }) }}</p>
        </div>
    </div>
</template>
