<script setup lang="ts">
/**
 * Blocks of the intake that the new order and the edit share: fault, checklist,
 * accessories, physical condition and backup, device lock and who brings it.
 * The v-model is the form object (IntakeFormData), edited in place. When the
 * device type changes, the checklist, accessories and quick faults start over.
 */
import FormField from '@/components/settings/FormField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AccessoriesPicker from '@/components/work-orders/AccessoriesPicker.vue';
import DevicePasswordInput from '@/components/work-orders/DevicePasswordInput.vue';
import FaultChips from '@/components/work-orders/FaultChips.vue';
import IntakeChecklist from '@/components/work-orders/IntakeChecklist.vue';
import { fetchCatalogOptions } from '@/lib/catalog';
import { addFaultText, removeFaultText } from '@/lib/work-orders';
import type { CatalogFault, CatalogType, FormChecklistEntry, IntakeFormData, PasswordType } from '@/types';
import { computed, onMounted, ref, useId, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        /** Type of the chosen device (null while there is none). */
        type: CatalogType | null;
        errors?: Record<string, string | undefined>;
        checklistRequired?: boolean;
        /** Type of the lock already saved in the order (edit). */
        existingPasswordType?: PasswordType | null;
        /** Faults already saved in the order: they stay as chips even if the type does not list them. */
        savedFaults?: CatalogFault[];
    }>(),
    { errors: () => ({}), checklistRequired: false, existingPasswordType: null, savedFaults: () => [] },
);

const form = defineModel<IntakeFormData>({ required: true });

const id = useId();
const faults = ref<CatalogFault[]>([]);
const loadingFaults = ref(false);
const broughtByOpen = ref(form.value.brought_by_name !== '' || form.value.brought_by_phone !== '');

const typeId = computed(() => props.type?.id ?? null);
const accessoryOptions = computed(() => [
    ...(props.type?.accessory_options ?? []),
    // What the order already has stays selectable even if the type no longer lists it.
    ...form.value.accessories.filter((name) => !(props.type?.accessory_options ?? []).includes(name)),
]);

function template(type: CatalogType | null): FormChecklistEntry[] {
    return (type?.intake_checklist ?? [])
        .filter((item) => item.key !== undefined)
        .map((item) => ({ key: item.key as string, label: item.label, result: '', note: '' }));
}

async function loadFaults(): Promise<void> {
    if (typeId.value === null) {
        faults.value = [];

        return;
    }

    loadingFaults.value = true;
    const requested = typeId.value;

    try {
        const options = await fetchCatalogOptions({ type: requested });

        if (requested === typeId.value) {
            faults.value = options.faults ?? [];
        }
    } catch {
        faults.value = [];
    } finally {
        loadingFaults.value = false;
    }
}

const chips = computed(() => [...faults.value, ...props.savedFaults.filter((saved) => !faults.value.some((fault) => fault.id === saved.id))]);

onMounted(() => {
    if (form.value.intake_checklist.length === 0) {
        form.value.intake_checklist = template(props.type);
    }

    void loadFaults();
});

watch(typeId, () => {
    form.value.intake_checklist = template(props.type);
    form.value.accessories = [];
    form.value.reported_fault_ids = [];
    void loadFaults();
});

function onFaultAdded(fault: CatalogFault): void {
    form.value.problem_description = addFaultText(form.value.problem_description, fault.name);
}

function onFaultRemoved(fault: CatalogFault): void {
    form.value.problem_description = removeFaultText(form.value.problem_description, fault.name);
}

function onBroughtBy(checked: boolean): void {
    broughtByOpen.value = checked;

    if (!checked) {
        form.value.brought_by_name = '';
        form.value.brought_by_phone = '';
    }
}

const passwordType = computed({
    get: () => form.value.device_password_type,
    set: (value: PasswordType | '') => (form.value.device_password_type = value),
});
</script>

<template>
    <div class="space-y-6">
        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_fault') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <div v-if="chips.length > 0 || loadingFaults" class="grid gap-2">
                    <p :id="`${id}-faults`" class="text-sm font-medium">{{ $t('work_orders.form.faults_label') }}</p>
                    <p class="text-xs text-muted-foreground">{{ $t('work_orders.form.faults_help') }}</p>
                    <p v-if="loadingFaults && chips.length === 0" class="text-sm text-muted-foreground" role="status">
                        {{ $t('work_orders.form.faults_loading') }}
                    </p>
                    <FaultChips
                        v-model="form.reported_fault_ids"
                        :faults="chips"
                        :labelledby="`${id}-faults`"
                        @added="onFaultAdded"
                        @removed="onFaultRemoved"
                    />
                </div>

                <FormField
                    :id="`${id}-problem`"
                    :label="$t('work_orders.form.problem')"
                    :help="$t('work_orders.form.problem_help')"
                    :error="errors.problem_description"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <Textarea
                            :id="`${id}-problem`"
                            v-model="form.problem_description"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_checklist') }}</CardTitle>
                <p class="text-sm text-muted-foreground">
                    {{ $t('work_orders.form.checklist_help') }}
                    <template v-if="checklistRequired"> {{ $t('work_orders.form.checklist_required') }}</template>
                </p>
            </CardHeader>
            <CardContent class="grid gap-3">
                <p v-if="type === null && form.intake_checklist.length === 0" class="text-sm text-muted-foreground">
                    {{ $t('work_orders.form.checklist_pick_device') }}
                </p>
                <p v-else-if="form.intake_checklist.length === 0" class="text-sm text-muted-foreground">
                    {{ $t('work_orders.form.checklist_none') }}
                </p>
                <IntakeChecklist v-else v-model="form.intake_checklist" :required="checklistRequired" />
                <Alert v-if="errors.intake_checklist" variant="destructive" role="alert">
                    <AlertDescription>{{ errors.intake_checklist }}</AlertDescription>
                </Alert>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_accessories') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <AccessoriesPicker
                    v-model="form.accessories"
                    v-model:other="form.accessories_other"
                    :options="accessoryOptions"
                    :other-error="errors.accessories_other"
                />
                <p v-if="errors.accessories" class="mt-2 text-sm text-red-600 dark:text-red-500" role="alert">{{ errors.accessories }}</p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_condition') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <FormField
                    :id="`${id}-condition`"
                    :label="$t('work_orders.form.condition')"
                    :help="$t('work_orders.form.condition_help')"
                    :error="errors.physical_condition"
                >
                    <template #default="{ describedBy, invalid }">
                        <Textarea
                            :id="`${id}-condition`"
                            v-model="form.physical_condition"
                            rows="2"
                            maxlength="1000"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <div class="flex items-start gap-3">
                    <Checkbox
                        :id="`${id}-backup`"
                        class="mt-0.5"
                        :checked="form.data_backup_authorized"
                        :aria-describedby="`${id}-backup-help`"
                        @update:checked="(checked) => (form.data_backup_authorized = checked === true)"
                    />
                    <div class="grid gap-0.5">
                        <Label :for="`${id}-backup`" class="cursor-pointer">{{ $t('work_orders.form.backup') }}</Label>
                        <p :id="`${id}-backup-help`" class="text-xs text-muted-foreground">{{ $t('work_orders.form.backup_help') }}</p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_password') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <DevicePasswordInput
                    v-model:type="passwordType"
                    v-model:value="form.device_password"
                    v-model:remove="form.remove_device_password"
                    :existing-type="existingPasswordType"
                    :error="errors.device_password"
                    :type-error="errors.device_password_type"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ $t('work_orders.form.section_brought_by') }}</CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <div class="flex items-center gap-3">
                    <Checkbox :id="`${id}-brought`" :checked="broughtByOpen" @update:checked="(checked) => onBroughtBy(checked === true)" />
                    <Label :for="`${id}-brought`" class="cursor-pointer font-normal">{{ $t('work_orders.form.brought_by_toggle') }}</Label>
                </div>
                <div v-if="broughtByOpen" class="grid gap-4 sm:grid-cols-2">
                    <FormField :id="`${id}-brought-name`" :label="$t('work_orders.form.brought_by_name')" :error="errors.brought_by_name">
                        <template #default="{ describedBy, invalid }">
                            <Input
                                :id="`${id}-brought-name`"
                                v-model="form.brought_by_name"
                                maxlength="150"
                                autocomplete="off"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                    <FormField :id="`${id}-brought-phone`" :label="$t('work_orders.form.brought_by_phone')" :error="errors.brought_by_phone">
                        <template #default="{ describedBy, invalid }">
                            <Input
                                :id="`${id}-brought-phone`"
                                v-model="form.brought_by_phone"
                                type="tel"
                                maxlength="30"
                                autocomplete="off"
                                :aria-invalid="invalid ? 'true' : undefined"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
