<script setup lang="ts">
import DuplicatesList from '@/components/clients/DuplicatesList.vue';
import FormField from '@/components/settings/FormField.vue';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { documentHelpKey, formatDocumentNumber } from '@/lib/clients';
import type { ClientDuplicate, ClientFields, ClientFormData, ClientOptions, ClientType } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const NOTES_MAX = 2000;
const NONE = 'none';

const props = defineProps<{
    initial: Partial<ClientFields> & { type: ClientType };
    options: ClientOptions;
    /** Possible duplicates found by the last save attempt (flash). */
    duplicates: ClientDuplicate[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
}>();

const form = useForm<ClientFormData & { confirm_duplicate: boolean }>({
    type: props.initial.type,
    name: props.initial.name ?? '',
    document_type: props.initial.document_type ?? '',
    document_number: props.initial.document_number ?? '',
    tax_condition: props.initial.tax_condition ?? 'final_consumer',
    mobile_phone: props.initial.mobile_phone ?? '',
    phone: props.initial.phone ?? '',
    email: props.initial.email ?? '',
    address: props.initial.address ?? '',
    city: props.initial.city ?? '',
    notes: props.initial.notes ?? '',
    confirm_duplicate: false,
});

const isBusiness = computed(() => form.type === 'business');

// Radix Select does not accept empty values: "none" stands for "no document".
const documentType = computed({
    get: () => form.document_type || NONE,
    set: (value: string) => {
        form.document_type = value === NONE ? '' : value;

        if (value === NONE) {
            form.document_number = '';
        } else {
            form.document_number = formatDocumentNumber(value, form.document_number);
        }
    },
});

function onDocumentInput(event: Event): void {
    const input = event.target as HTMLInputElement;

    form.document_number = formatDocumentNumber(form.document_type, input.value);
    input.value = form.document_number;
}

const duplicatesOpen = ref(false);

watch(
    () => (form.errors as Record<string, string | undefined>).duplicates,
    (message) => {
        duplicatesOpen.value = !!message && props.duplicates.length > 0;
    },
);

function submit(confirmDuplicate = false): void {
    form.confirm_duplicate = confirmDuplicate;
    duplicatesOpen.value = false;
    form.submit(props.method, props.url, { preserveScroll: true });
}

function loadAnyway(): void {
    submit(true);
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit(false)">
        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('clients.form.section_type') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <RadioGroup v-model="form.type" class="grid gap-2 sm:grid-cols-2" :aria-label="$t('clients.form.type')">
                    <div v-for="option in options.types" :key="option.value" class="flex items-center gap-3 rounded-md border p-3">
                        <RadioGroupItem :id="`type-${option.value}`" :value="option.value" />
                        <Label :for="`type-${option.value}`" class="flex-1 cursor-pointer">{{ option.label }}</Label>
                    </div>
                </RadioGroup>

                <FormField
                    id="name"
                    :label="isBusiness ? $t('clients.form.name_business') : $t('clients.form.name_individual')"
                    :error="form.errors.name"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            autofocus
                            autocomplete="off"
                            maxlength="150"
                            :placeholder="isBusiness ? $t('clients.form.name_placeholder_business') : $t('clients.form.name_placeholder_individual')"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('clients.form.section_document') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <FormField id="document_type" :label="$t('clients.form.document_type')" :error="form.errors.document_type">
                    <Select v-model="documentType">
                        <SelectTrigger id="document_type" :aria-invalid="form.errors.document_type ? 'true' : undefined">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="NONE">{{ $t('clients.form.document_type_none') }}</SelectItem>
                            <SelectItem v-for="option in options.document_types" :key="option.value" :value="option.value">{{
                                option.label
                            }}</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>

                <FormField
                    id="document_number"
                    :label="$t('clients.form.document_number')"
                    :error="form.errors.document_number"
                    :help="form.document_type ? $t(documentHelpKey(form.document_type)) : undefined"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="document_number"
                            :model-value="form.document_number"
                            type="text"
                            :disabled="!form.document_type"
                            :inputmode="form.document_type === 'other' || form.document_type === 'passport' ? 'text' : 'numeric'"
                            autocomplete="off"
                            maxlength="20"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                            @input="onDocumentInput"
                        />
                    </template>
                </FormField>

                <FormField id="tax_condition" :label="$t('clients.form.tax_condition')" :error="form.errors.tax_condition" class="sm:col-span-2">
                    <Select v-model="form.tax_condition">
                        <SelectTrigger id="tax_condition" :aria-invalid="form.errors.tax_condition ? 'true' : undefined">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="option in options.tax_conditions" :key="option.value" :value="option.value">{{
                                option.label
                            }}</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('clients.form.section_contact') }}</CardTitle>
                <p class="text-sm text-muted-foreground">{{ $t('clients.form.contact_help') }}</p>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <FormField id="mobile_phone" :label="$t('clients.form.mobile_phone')" :error="form.errors.mobile_phone">
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="mobile_phone"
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

                <FormField id="phone" :label="$t('clients.form.phone')" :error="form.errors.phone">
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="phone"
                            v-model="form.phone"
                            type="tel"
                            autocomplete="off"
                            maxlength="30"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField id="email" :label="$t('clients.form.email')" :error="form.errors.email" class="sm:col-span-2">
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="email"
                            v-model="form.email"
                            type="email"
                            autocomplete="off"
                            maxlength="255"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('clients.form.section_address') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <FormField id="address" :label="$t('clients.form.address')" :error="form.errors.address">
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="address"
                            v-model="form.address"
                            type="text"
                            autocomplete="off"
                            maxlength="150"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField id="city" :label="$t('clients.form.city')" :error="form.errors.city">
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="city"
                            v-model="form.city"
                            type="text"
                            autocomplete="off"
                            maxlength="100"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField
                    id="notes"
                    :label="$t('clients.form.notes')"
                    :error="form.errors.notes"
                    :help="$t('clients.form.notes_help')"
                    class="sm:col-span-2"
                >
                    <template #default="{ describedBy, invalid }">
                        <Textarea
                            id="notes"
                            v-model="form.notes"
                            rows="4"
                            :maxlength="NOTES_MAX"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="`${describedBy ?? ''} notes-counter`.trim()"
                        />
                        <p id="notes-counter" class="text-right text-xs text-muted-foreground">
                            {{ $t('clients.form.notes_counter', { count: String(form.notes.length), max: String(NOTES_MAX) }) }}
                        </p>
                    </template>
                </FormField>
            </CardContent>
        </Card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
            <Button variant="outline" as-child>
                <Link :href="cancelHref">{{ $t('ui.common.cancel') }}</Link>
            </Button>
            <Button type="submit" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ submitLabel }}
            </Button>
        </div>

        <AlertDialog v-model:open="duplicatesOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{ $t('clients.duplicates.title') }}</AlertDialogTitle>
                    <AlertDialogDescription>{{ $t('clients.duplicates.description') }}</AlertDialogDescription>
                </AlertDialogHeader>

                <DuplicatesList :duplicates="duplicates" />

                <AlertDialogFooter>
                    <Button type="button" variant="outline" @click="duplicatesOpen = false">{{ $t('clients.duplicates.review') }}</Button>
                    <Button type="button" :disabled="form.processing" @click="loadAnyway">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ $t('clients.duplicates.load_anyway') }}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </form>
</template>
