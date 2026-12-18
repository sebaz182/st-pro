<script setup lang="ts">
/**
 * Unlock pattern on a 3x3 grid. The v-model is the dots in order ("1-5-9-6"):
 * tap each dot in the order of the pattern. It works with the keyboard (every
 * dot is a button) and tells the order of each pressed dot.
 */
import { Button } from '@/components/ui/button';
import { Eraser } from 'lucide-vue-next';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ readonly?: boolean; labelledby?: string }>(), { readonly: false, labelledby: undefined });

const value = defineModel<string>({ default: '' });

const dots = [1, 2, 3, 4, 5, 6, 7, 8, 9];
const order = computed(() => (value.value === '' ? [] : value.value.split('-').map(Number)));

function press(dot: number): void {
    if (props.readonly || order.value.includes(dot) || order.value.length >= 9) {
        return;
    }

    value.value = [...order.value, dot].join('-');
}

function clear(): void {
    value.value = '';
}
</script>

<template>
    <div class="grid gap-2">
        <div class="grid w-44 grid-cols-3 gap-3" role="group" :aria-labelledby="labelledby">
            <button
                v-for="dot in dots"
                :key="dot"
                type="button"
                :disabled="readonly && !order.includes(dot)"
                :aria-pressed="order.includes(dot)"
                :aria-label="
                    order.includes(dot)
                        ? $t('work_orders.form.pattern_order', { n: String(dot), order: String(order.indexOf(dot) + 1) })
                        : $t('work_orders.form.pattern_dot', { n: String(dot) })
                "
                class="flex size-12 items-center justify-center rounded-full border-2 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                :class="readonly ? 'cursor-default disabled:opacity-40' : 'hover:bg-accent'"
                @click="press(dot)"
            >
                <template v-if="order.includes(dot)">{{ order.indexOf(dot) + 1 }}</template>
            </button>
        </div>
        <p class="text-xs text-muted-foreground" role="status">
            {{ order.length > 0 ? $t('work_orders.form.pattern_current', { value }) : readonly ? '' : $t('work_orders.form.pattern_empty') }}
        </p>
        <div v-if="!readonly">
            <Button type="button" variant="outline" size="sm" :disabled="order.length === 0" @click="clear">
                <Eraser aria-hidden="true" />
                {{ $t('work_orders.form.pattern_clear') }}
            </Button>
        </div>
    </div>
</template>
