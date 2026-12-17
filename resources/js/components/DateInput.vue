<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNextButton,
    CalendarPrevButton,
} from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { displayToIso, isCompleteDisplay, isoToDisplay, maskDisplay, splitIsoDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { CalendarDate, getDayOfWeek, type DateValue } from '@internationalized/date';
import { trans } from 'laravel-vue-i18n';
import { CalendarDays } from 'lucide-vue-next';
import { CalendarRoot } from 'radix-vue';
import { computed, onMounted, ref, useAttrs, useId, watch, type HTMLAttributes } from 'vue';

/**
 * Date field that always reads and types "dd/mm/aaaa" (the native
 * `<input type="date">` follows the language of the browser), with a
 * calendar in Spanish, Monday first. The v-model is the ISO "YYYY-MM-DD"
 * the backend expects, or '' when empty. Attributes such as `aria-invalid`
 * go to the text field; `class` sizes the whole control.
 */
defineOptions({ inheritAttrs: false });

const LOCALE = 'es-AR';

// The calendar counts week days from the first day of the locale: the index
// of a Monday (1 January 2024) keeps Monday first whatever the locale data says.
const MONDAY = getDayOfWeek(new CalendarDate(2024, 1, 1), LOCALE) as 0 | 1 | 2 | 3 | 4 | 5 | 6;

/** "noviembre de 2026" → "Noviembre de 2026". */
const capitalize = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

const props = defineProps<{
    modelValue?: string | null;
    id?: string;
    name?: string;
    min?: string | null;
    max?: string | null;
    disabled?: boolean;
    required?: boolean;
    class?: HTMLAttributes['class'];
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const attrs: Record<string, unknown> = useAttrs();
const fallbackId = useId();
const inputId = computed(() => props.id ?? `date-${fallbackId}`);
const hintId = computed(() => `${inputId.value}-format`);
const problemId = computed(() => `${inputId.value}-problem`);

const text = ref(isoToDisplay(props.modelValue));
const showProblem = ref(false);
const open = ref(false);
const field = ref<InstanceType<typeof Input> | null>(null);

/** Keeps the text in step when the value changes from outside (reset, filters from the URL). */
watch(
    () => props.modelValue,
    (value) => {
        if ((value ?? '') !== (displayToIso(text.value) ?? '')) {
            text.value = isoToDisplay(value);
            showProblem.value = false;
        }
    },
);

const problem = computed(() => {
    if (text.value.trim() === '') {
        return '';
    }

    const iso = displayToIso(text.value);

    if (!iso) {
        return trans('ui.date_input.invalid');
    }

    if (props.min && splitIsoDate(props.min) && iso < props.min) {
        return trans('ui.date_input.before_min', { date: isoToDisplay(props.min) });
    }

    if (props.max && splitIsoDate(props.max) && iso > props.max) {
        return trans('ui.date_input.after_max', { date: isoToDisplay(props.max) });
    }

    return '';
});

function element(): HTMLInputElement | null {
    return (field.value?.$el as HTMLInputElement | undefined) ?? null;
}

// As the native field: an invalid or out of range date blocks sending the form.
watch(problem, (message) => element()?.setCustomValidity(message), { flush: 'post' });
onMounted(() => element()?.setCustomValidity(problem.value));

function setValue(iso: string): void {
    if (iso !== (props.modelValue ?? '')) {
        emit('update:modelValue', iso);
    }
}

function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const typing = (event as InputEvent).inputType?.startsWith('insert') && input.selectionStart === input.value.length;
    const value = typing ? maskDisplay(input.value) : input.value;

    input.value = value;
    text.value = value;
    showProblem.value = false;

    if (value.trim() === '') {
        setValue('');
    } else if (isCompleteDisplay(value)) {
        const iso = displayToIso(value);

        if (iso) {
            setValue(iso);
        }
    }
}

/** On leaving the field (or Enter): accepts "1/2/26", "01-02-2026"… and shows "01/02/2026". */
function commit(): void {
    const iso = displayToIso(text.value);

    if (iso) {
        text.value = isoToDisplay(iso);
        setValue(iso);
    } else {
        setValue('');
    }

    showProblem.value = problem.value !== '';
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter') {
        commit();
    } else if (event.key === 'ArrowDown' && event.altKey && !props.disabled) {
        event.preventDefault();
        open.value = true;
    }
}

function toCalendarDate(iso: string | null | undefined): CalendarDate | undefined {
    const parts = splitIsoDate(iso);

    return parts ? new CalendarDate(...parts) : undefined;
}

const selected = computed(() => toCalendarDate(displayToIso(text.value) ?? props.modelValue));
const minValue = computed(() => toCalendarDate(props.min));
const maxValue = computed(() => toCalendarDate(props.max));

function onPick(date: DateValue | undefined): void {
    if (!date) {
        return;
    }

    const iso = `${String(date.year).padStart(4, '0')}-${String(date.month).padStart(2, '0')}-${String(date.day).padStart(2, '0')}`;

    text.value = isoToDisplay(iso);
    setValue(iso);
    showProblem.value = false;
    open.value = false;
}

const describedBy = computed<string>(() =>
    [attrs['aria-describedby'], hintId.value, showProblem.value && problem.value ? problemId.value : null].filter(Boolean).join(' '),
);

const inputAttrs = computed<Record<string, unknown>>(() => {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    const { class: _class, 'aria-describedby': _describedBy, 'aria-invalid': _invalid, ...rest } = attrs;

    return rest;
});

const invalid = computed<boolean>(
    () => (showProblem.value && problem.value !== '') || ['true', true].includes(attrs['aria-invalid'] as string | boolean),
);
</script>

<template>
    <div :class="cn('grid w-44 max-w-full gap-1', props.class)" data-date-input>
        <div class="relative">
            <Input
                v-bind="inputAttrs"
                :id="inputId"
                ref="field"
                :model-value="text"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                maxlength="10"
                :placeholder="$t('ui.date_input.placeholder')"
                :disabled="disabled"
                :required="required"
                :aria-invalid="invalid ? 'true' : undefined"
                :aria-describedby="describedBy"
                class="pr-10 tabular-nums"
                @input="onInput"
                @blur="commit"
                @keydown="onKeydown"
            />
            <input v-if="name" type="hidden" :name="name" :value="modelValue ?? ''" />

            <Popover v-model:open="open">
                <PopoverTrigger as-child>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="absolute right-0.5 top-1/2 h-9 w-9 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        :disabled="disabled"
                        :aria-label="$t('ui.date_input.open_calendar')"
                        data-date-input-trigger
                    >
                        <CalendarDays aria-hidden="true" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent class="w-auto p-0" align="end" :collision-padding="8" data-date-input-calendar>
                    <CalendarRoot
                        v-slot="{ grid, weekDays }"
                        :model-value="selected"
                        :min-value="minValue"
                        :max-value="maxValue"
                        :locale="LOCALE"
                        :week-starts-on="MONDAY"
                        weekday-format="short"
                        fixed-weeks
                        initial-focus
                        prevent-deselect
                        :calendar-label="$t('ui.date_input.calendar')"
                        class="p-3"
                        @update:model-value="onPick"
                    >
                        <CalendarHeader>
                            <CalendarPrevButton :aria-label="$t('ui.date_input.previous_month')" />
                            <CalendarHeading v-slot="{ headingValue }" data-date-input-heading>{{ capitalize(headingValue) }}</CalendarHeading>
                            <CalendarNextButton :aria-label="$t('ui.date_input.next_month')" />
                        </CalendarHeader>

                        <div class="mt-4">
                            <CalendarGrid v-for="month in grid" :key="month.value.toString()">
                                <CalendarGridHead>
                                    <CalendarGridRow>
                                        <CalendarHeadCell v-for="day in weekDays" :key="day" class="capitalize">{{ day }}</CalendarHeadCell>
                                    </CalendarGridRow>
                                </CalendarGridHead>
                                <CalendarGridBody>
                                    <CalendarGridRow v-for="(weekDates, index) in month.rows" :key="`week-${index}`" class="mt-2 w-full">
                                        <CalendarCell v-for="weekDate in weekDates" :key="weekDate.toString()" :date="weekDate">
                                            <CalendarCellTrigger :day="weekDate" :month="month.value" />
                                        </CalendarCell>
                                    </CalendarGridRow>
                                </CalendarGridBody>
                            </CalendarGrid>
                        </div>
                    </CalendarRoot>
                </PopoverContent>
            </Popover>
        </div>
        <span :id="hintId" class="sr-only">{{ $t('ui.date_input.format_hint') }}</span>
        <p v-if="showProblem && problem" :id="problemId" class="text-sm text-destructive">{{ problem }}</p>
    </div>
</template>
