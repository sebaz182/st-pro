<script setup lang="ts">
/**
 * Client selector of the intake: a search box (lookup.clients) with a
 * "Cliente nuevo" shortcut that opens the quick-add dialog. The v-model is the
 * chosen client or null.
 */
import QuickClientDialog from '@/components/clients/QuickClientDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { lookupClients } from '@/lib/work-orders';
import type { ClientSummary } from '@/types';
import { useDebounceFn } from '@vueuse/core';
import { LoaderCircle, Search, UserPlus, X } from 'lucide-vue-next';
import { ref, useId } from 'vue';

withDefaults(defineProps<{ error?: string; canCreate?: boolean }>(), { error: undefined, canCreate: false });

const client = defineModel<ClientSummary | null>({ required: true });

const emit = defineEmits<{ change: [client: ClientSummary | null] }>();

const id = useId();
const term = ref('');
const results = ref<ClientSummary[]>([]);
const searching = ref(false);
const searchError = ref(false);
const searched = ref(false);
const dialogOpen = ref(false);
let controller: AbortController | null = null;

async function search(): Promise<void> {
    controller?.abort();
    const text = term.value.trim();

    if (text.length < 2) {
        results.value = [];
        searched.value = false;
        searching.value = false;

        return;
    }

    controller = new AbortController();
    searching.value = true;
    searchError.value = false;

    try {
        results.value = await lookupClients(text, controller.signal);
        searched.value = true;
        searching.value = false;
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            searchError.value = true;
            searching.value = false;
        }
    }
}

const debouncedSearch = useDebounceFn(search, 300);

function onInput(): void {
    searching.value = term.value.trim().length >= 2;
    debouncedSearch();
}

function choose(picked: ClientSummary): void {
    client.value = picked;
    term.value = '';
    results.value = [];
    searched.value = false;
    emit('change', picked);
}

function clear(): void {
    client.value = null;
    emit('change', null);
}
</script>

<template>
    <div class="grid gap-3">
        <div
            v-if="client"
            class="flex flex-wrap items-center justify-between gap-3 rounded-md border bg-muted/30 p-3"
            role="group"
            :aria-label="$t('work_orders.form.client_selected')"
        >
            <div class="min-w-0">
                <p class="truncate font-medium">{{ client.name }}</p>
                <p v-if="client.mobile_phone || client.document" class="truncate text-sm text-muted-foreground">
                    {{ [client.mobile_phone, client.document].filter(Boolean).join(' · ') }}
                </p>
            </div>
            <Button type="button" variant="outline" size="sm" @click="clear">
                <X aria-hidden="true" />
                {{ $t('work_orders.form.client_change') }}
            </Button>
        </div>

        <template v-else>
            <div class="grid gap-1.5">
                <Label :for="`${id}-search`"
                    >{{ $t('work_orders.form.client_search') }} <span class="text-destructive" aria-hidden="true">*</span></Label
                >
                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        :id="`${id}-search`"
                        v-model="term"
                        type="search"
                        class="pl-9"
                        autocomplete="off"
                        maxlength="100"
                        :placeholder="$t('work_orders.form.client_search_placeholder')"
                        :aria-invalid="error ? 'true' : undefined"
                        :aria-describedby="`${id}-status`"
                        @input="onInput"
                    />
                    <LoaderCircle
                        v-if="searching"
                        class="absolute right-3 top-1/2 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
                        aria-hidden="true"
                    />
                </div>
                <p :id="`${id}-status`" class="text-xs text-muted-foreground" role="status">
                    <template v-if="searchError">{{ $t('work_orders.form.client_search_error') }}</template>
                    <template v-else-if="term.trim().length > 0 && term.trim().length < 2">{{ $t('work_orders.form.client_min_chars') }}</template>
                    <template v-else-if="searching">{{ $t('work_orders.form.client_searching') }}</template>
                    <template v-else-if="searched && results.length === 0">{{ $t('work_orders.form.client_no_results') }}</template>
                </p>
                <InputError :message="error" />
            </div>

            <ul v-if="results.length > 0" class="divide-y rounded-md border" :aria-label="$t('work_orders.form.client_results')">
                <li v-for="result in results" :key="result.id">
                    <button
                        type="button"
                        class="flex w-full flex-col items-start gap-0.5 px-3 py-2 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                        @click="choose(result)"
                    >
                        <span class="font-medium">{{ result.name }}</span>
                        <span class="text-sm text-muted-foreground">
                            {{ [result.mobile_phone, result.document, result.email].filter(Boolean).join(' · ') }}
                        </span>
                    </button>
                </li>
            </ul>

            <div v-if="canCreate">
                <Button type="button" variant="outline" size="sm" @click="dialogOpen = true">
                    <UserPlus aria-hidden="true" />
                    {{ $t('work_orders.form.client_new') }}
                </Button>
            </div>
        </template>

        <QuickClientDialog v-model:open="dialogOpen" :initial-name="term.trim()" @created="choose" @selected="choose" />
    </div>
</template>
