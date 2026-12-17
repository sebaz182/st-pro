<script setup lang="ts">
/** Search and active / inactive filter of a catalog list; extra filters go in the slot. */
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { CatalogStatus } from '@/types';
import { Search, X } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    hasFilters: boolean;
}>();

const emit = defineEmits<{
    clear: [];
}>();

const q = defineModel<string>('q', { required: true });
const status = defineModel<CatalogStatus | null>('status', { required: true });

const ALL = 'all';

// Radix Select does not accept empty values: "all" stands for "no filter".
const statusValue = computed({
    get: () => status.value ?? ALL,
    set: (value: string) => {
        status.value = value === ALL ? null : (value as CatalogStatus);
    },
});
</script>

<template>
    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end" role="search">
        <div class="grid gap-1.5 sm:min-w-64 sm:flex-1">
            <Label for="catalog-search">{{ $t('catalog.ui.search') }}</Label>
            <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <Input
                    id="catalog-search"
                    v-model="q"
                    type="search"
                    class="pl-9"
                    maxlength="100"
                    :placeholder="$t('catalog.ui.search_placeholder')"
                />
            </div>
        </div>

        <slot />

        <div class="grid gap-1.5 sm:w-44">
            <Label for="catalog-status">{{ $t('catalog.ui.status_filter') }}</Label>
            <Select v-model="statusValue">
                <SelectTrigger id="catalog-status">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">{{ $t('catalog.ui.all_statuses') }}</SelectItem>
                    <SelectItem value="active">{{ $t('catalog.ui.active') }}</SelectItem>
                    <SelectItem value="inactive">{{ $t('catalog.ui.inactive') }}</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <Button v-if="hasFilters" variant="ghost" class="self-start" @click="emit('clear')">
            <X aria-hidden="true" />
            {{ $t('ui.common.clear_filters') }}
        </Button>
    </div>
</template>
