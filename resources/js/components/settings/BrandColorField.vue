<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { X } from 'lucide-vue-next';
import { computed } from 'vue';

/** Color: system picker + hex field + sample (+ suggested colors). v-model is "#rrggbb" or "". */
const model = defineModel<string>({ default: '' });

const props = defineProps<{
    id: string;
    /** Name of the color, used in accessible labels. */
    label: string;
    suggestions?: string[];
    clearable?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>();

const isHex = computed(() => /^#[0-9a-f]{6}$/i.test(model.value));

function onHex(value: string | number): void {
    const text = String(value).trim().toLowerCase();

    // Accepts "1d4ed8" as well as "#1d4ed8".
    model.value = /^[0-9a-f]{6}$/.test(text) ? `#${text}` : text;
}
</script>

<template>
    <div class="grid gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <input
                type="color"
                :value="isHex ? model : '#000000'"
                :disabled="disabled"
                :aria-label="$t('settings.color.picker', { color: label })"
                class="size-10 shrink-0 cursor-pointer rounded-md border border-input bg-background p-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                @input="model = ($event.target as HTMLInputElement).value"
            />
            <Input
                :id="id"
                :model-value="model"
                :disabled="disabled"
                :aria-invalid="invalid || undefined"
                :aria-describedby="describedBy"
                placeholder="#1d4ed8"
                maxlength="7"
                autocomplete="off"
                spellcheck="false"
                class="w-28 font-mono"
                @update:model-value="onHex"
            />
            <span
                v-if="isHex"
                class="size-10 shrink-0 rounded-md border"
                :style="{ backgroundColor: model }"
                role="img"
                :aria-label="$t('settings.color.sample', { color: label })"
            />
            <Button v-if="clearable && model && !disabled" type="button" variant="ghost" size="sm" @click="model = ''">
                <X aria-hidden="true" />
                {{ $t('settings.color.clear') }}
            </Button>
        </div>
        <div
            v-if="props.suggestions?.length && !disabled"
            class="flex flex-wrap items-center gap-1.5"
            role="group"
            :aria-label="$t('settings.color.suggested')"
        >
            <span class="text-xs text-muted-foreground">{{ $t('settings.color.suggested') }}:</span>
            <button
                v-for="color in props.suggestions"
                :key="color"
                type="button"
                :title="color"
                :aria-label="$t('settings.color.use', { color })"
                :aria-pressed="model.toLowerCase() === color"
                class="size-7 rounded-full border-2 border-background ring-1 ring-border focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring aria-pressed:ring-2 aria-pressed:ring-foreground"
                :style="{ backgroundColor: color }"
                @click="model = color"
            />
        </div>
    </div>
</template>
