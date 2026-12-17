<script setup lang="ts">
/**
 * Quick-add dialog for clients, reusable from any screen.
 *
 * Usage:
 *   <QuickClientDialog v-model:open="open" @created="onClient" @selected="onClient" />
 *
 * - `created`: a new client was saved (POST clients.quick-store). Payload: ClientSummary.
 * - `selected`: the person chose an existing client from the duplicates list
 *   ("Usar este"). Payload: ClientSummary of the existing one.
 * Both carry the same shape, so a screen (work order intake in Step 4, Agenda in
 * Step 8) can handle them with one listener. The caller needs `clients.create`.
 */
import DuplicatesList from '@/components/clients/DuplicatesList.vue';
import FormField from '@/components/settings/FormField.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogDescription, DialogFooter, DialogHeader, DialogScrollContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { documentHelpKey, formatDocumentNumber } from '@/lib/clients';
import type { ClientDuplicate, ClientSummary, ClientType, Option } from '@/types';
import { trans } from 'laravel-vue-i18n';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const NONE = 'none';

const props = withDefaults(
    defineProps<{
        /** Pre-fills the name (for example what was typed in a search box). */
        initialName?: string;
    }>(),
    { initialName: '' },
);

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    created: [client: ClientSummary];
    selected: [client: ClientSummary];
}>();

const types: Option<ClientType>[] = [
    { value: 'individual', label: trans('clients.types.individual') },
    { value: 'business', label: trans('clients.types.business') },
];
const documentTypes: Option[] = ['dni', 'cuit', 'cuil', 'passport', 'other'].map((value) => ({
    value,
    label: trans(`clients.document_types.${value}`),
}));

const form = reactive({
    type: 'individual' as ClientType,
    name: '',
    mobile_phone: '',
    email: '',
    document_type: '',
    document_number: '',
});

const processing = ref(false);
const errors = ref<Record<string, string>>({});
const generalError = ref<string | null>(null);
const duplicates = ref<ClientDuplicate[]>([]);

const isBusiness = computed(() => form.type === 'business');

watch(open, (isOpen) => {
    if (isOpen) {
        Object.assign(form, { type: 'individual', name: props.initialName, mobile_phone: '', email: '', document_type: '', document_number: '' });
        errors.value = {};
        generalError.value = null;
        duplicates.value = [];
    }
});

const documentType = computed({
    get: () => form.document_type || NONE,
    set: (value: string) => {
        form.document_type = value === NONE ? '' : value;
        form.document_number = value === NONE ? '' : formatDocumentNumber(value, form.document_number);
    },
});

function onDocumentInput(event: Event): void {
    const input = event.target as HTMLInputElement;

    form.document_number = formatDocumentNumber(form.document_type, input.value);
    input.value = form.document_number;
}

/** Laravel sets the XSRF-TOKEN cookie; it is sent back as a header on same-origin requests. */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function save(confirmDuplicate: boolean): Promise<void> {
    processing.value = true;
    errors.value = {};
    generalError.value = null;

    try {
        const response = await fetch(route('clients.quick-store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({ ...form, confirm_duplicate: confirmDuplicate }),
        });

        if (response.status === 201) {
            const data = (await response.json()) as { client: ClientSummary };

            toast.success(trans('clients.flash.created'));
            open.value = false;
            emit('created', data.client);

            return;
        }

        if (response.status === 422) {
            const data = (await response.json()) as { errors?: Record<string, string[]>; duplicates?: ClientDuplicate[] };

            errors.value = Object.fromEntries(Object.entries(data.errors ?? {}).map(([field, messages]) => [field, messages[0]]));
            duplicates.value = data.duplicates ?? [];

            return;
        }

        generalError.value = response.status === 403 ? trans('ui.errors.forbidden') : trans('clients.quick.error');
    } catch {
        generalError.value = trans('clients.quick.error');
    } finally {
        processing.value = false;
    }
}

function useExisting(duplicate: ClientDuplicate): void {
    open.value = false;
    emit('selected', {
        id: duplicate.id,
        name: duplicate.name,
        mobile_phone: duplicate.mobile_phone,
        email: duplicate.email,
        document: duplicate.document,
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ $t('clients.quick.title') }}</DialogTitle>
                <DialogDescription>{{ $t('clients.quick.description') }}</DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" novalidate @submit.prevent="save(false)">
                <RadioGroup v-model="form.type" class="grid grid-cols-2 gap-2" :aria-label="$t('clients.form.type')">
                    <div v-for="option in types" :key="option.value" class="flex items-center gap-3 rounded-md border p-3">
                        <RadioGroupItem :id="`quick-type-${option.value}`" :value="option.value" />
                        <Label :for="`quick-type-${option.value}`" class="flex-1 cursor-pointer">{{ option.label }}</Label>
                    </div>
                </RadioGroup>

                <FormField
                    id="quick-name"
                    :label="isBusiness ? $t('clients.form.name_business') : $t('clients.form.name_individual')"
                    :error="errors.name"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="quick-name"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="off"
                            maxlength="150"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField id="quick-mobile" :label="$t('clients.form.mobile_phone')" :error="errors.mobile_phone">
                        <template #default="{ describedBy, invalid }">
                            <Input
                                id="quick-mobile"
                                v-model="form.mobile_phone"
                                type="tel"
                                autocomplete="off"
                                maxlength="30"
                                :placeholder="$t('clients.form.mobile_phone_placeholder')"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                    <FormField id="quick-email" :label="$t('clients.form.email')" :error="errors.email">
                        <template #default="{ describedBy, invalid }">
                            <Input
                                id="quick-email"
                                v-model="form.email"
                                type="email"
                                autocomplete="off"
                                maxlength="255"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </div>
                <p class="-mt-2 text-xs text-muted-foreground">{{ $t('clients.form.contact_help') }}</p>

                <fieldset class="grid gap-4 sm:grid-cols-2">
                    <legend class="mb-2 text-sm font-medium">{{ $t('clients.quick.document_optional') }}</legend>
                    <FormField id="quick-document-type" :label="$t('clients.form.document_type')" :error="errors.document_type">
                        <Select v-model="documentType">
                            <SelectTrigger id="quick-document-type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NONE">{{ $t('clients.form.document_type_none') }}</SelectItem>
                                <SelectItem v-for="option in documentTypes" :key="option.value" :value="option.value">{{ option.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        id="quick-document-number"
                        :label="$t('clients.form.document_number')"
                        :error="errors.document_number"
                        :help="form.document_type ? $t(documentHelpKey(form.document_type)) : undefined"
                    >
                        <template #default="{ describedBy, invalid }">
                            <Input
                                id="quick-document-number"
                                :model-value="form.document_number"
                                type="text"
                                :disabled="!form.document_type"
                                autocomplete="off"
                                maxlength="20"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                                @input="onDocumentInput"
                            />
                        </template>
                    </FormField>
                </fieldset>

                <p v-if="generalError" class="text-sm text-red-600 dark:text-red-500" role="alert">{{ generalError }}</p>

                <section
                    v-if="duplicates.length > 0"
                    class="grid gap-3 rounded-md border border-amber-300 bg-amber-50 p-3 dark:border-amber-500/40 dark:bg-amber-500/10"
                    role="alert"
                >
                    <div>
                        <h3 class="text-sm font-medium">{{ $t('clients.quick.duplicates_title') }}</h3>
                        <p class="text-sm text-muted-foreground">{{ $t('clients.quick.duplicates_description') }}</p>
                    </div>
                    <DuplicatesList :duplicates="duplicates" selectable @select="useExisting" />
                </section>

                <DialogFooter class="gap-2 sm:gap-0">
                    <Button type="button" variant="outline" :disabled="processing" @click="open = false">{{ $t('ui.common.cancel') }}</Button>
                    <Button v-if="duplicates.length > 0" type="button" :disabled="processing" @click="save(true)">
                        <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ $t('clients.duplicates.load_anyway') }}
                    </Button>
                    <Button v-else type="submit" :disabled="processing">
                        <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ $t('clients.quick.submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogScrollContent>
    </Dialog>
</template>
