<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/vue3';
import { ImageIcon, LoaderCircle, Trash2, Upload } from 'lucide-vue-next';
import { ref } from 'vue';

const MAX_BYTES = 1024 * 1024;
const RASTER_SIZE = 512;

defineProps<{
    id: string;
    /** URL of the saved logo, if any. */
    currentUrl: string | null;
    disabled?: boolean;
}>();

const input = ref<HTMLInputElement | null>(null);
const localError = ref<string | null>(null);
const confirmRemove = ref(false);
const removing = ref(false);

const form = useForm<{ logo: File | null; logo_raster: File | null }>({ logo: null, logo_raster: null });

function isSvg(file: File): boolean {
    return file.type === 'image/svg+xml' || file.name.toLowerCase().endsWith('.svg');
}

/** Draws the SVG on a canvas (contained, transparent background) and returns a 512 px PNG. */
function svgToPng(file: File): Promise<File | null> {
    const url = URL.createObjectURL(file);

    return new Promise((resolve) => {
        const image = new Image();
        const done = (value: File | null) => {
            URL.revokeObjectURL(url);
            resolve(value);
        };

        image.onload = () => {
            try {
                const width = image.naturalWidth || RASTER_SIZE;
                const height = image.naturalHeight || RASTER_SIZE;
                const scale = Math.min(RASTER_SIZE / width, RASTER_SIZE / height);
                const canvas = document.createElement('canvas');
                canvas.width = RASTER_SIZE;
                canvas.height = RASTER_SIZE;
                const context = canvas.getContext('2d');

                if (!context) {
                    done(null);

                    return;
                }

                context.drawImage(image, (RASTER_SIZE - width * scale) / 2, (RASTER_SIZE - height * scale) / 2, width * scale, height * scale);
                canvas.toBlob((blob) => done(blob ? new File([blob], 'logo.png', { type: 'image/png' }) : null), 'image/png');
            } catch {
                done(null);
            }
        };
        image.onerror = () => done(null);
        image.src = url;
    });
}

async function onFile(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    const clear = () => {
        if (input.value) {
            input.value.value = '';
        }
    };

    localError.value = null;
    form.clearErrors();

    if (file.size > MAX_BYTES) {
        localError.value = 'settings.logo.too_big';
        clear();

        return;
    }

    if (!['image/png', 'image/jpeg'].includes(file.type) && !isSvg(file)) {
        localError.value = 'settings.logo.wrong_type';
        clear();

        return;
    }

    form.logo = file;
    // An SVG also travels as a PNG made here, because mails and PDFs cannot use SVG.
    form.logo_raster = isSvg(file) ? await svgToPng(file) : null;

    form.post(route('business.logo.store'), {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => form.reset(),
        onFinish: clear,
    });
}

function remove(): void {
    removing.value = true;

    router.delete(route('business.logo.destroy'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (confirmRemove.value = false),
        onFinish: () => (removing.value = false),
    });
}
</script>

<template>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
        <div class="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted/40">
            <img v-if="currentUrl" :src="currentUrl" :alt="$t('settings.logo.alt')" class="size-full object-contain p-1" />
            <div v-else class="flex flex-col items-center gap-1 px-2 text-center text-xs text-muted-foreground">
                <ImageIcon class="size-6" aria-hidden="true" />
                {{ $t('settings.logo.empty') }}
            </div>
        </div>

        <div class="grid gap-2">
            <p class="text-sm text-muted-foreground">{{ $t('settings.logo.description') }}</p>

            <div v-if="!disabled" class="flex flex-wrap gap-2">
                <input
                    :id="id"
                    ref="input"
                    type="file"
                    accept="image/png,image/jpeg,image/svg+xml,.svg"
                    class="sr-only"
                    tabindex="-1"
                    :aria-label="$t('settings.logo.file')"
                    @change="onFile"
                />
                <Button type="button" variant="outline" size="sm" :disabled="form.processing" @click="input?.click()">
                    <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                    <Upload v-else aria-hidden="true" />
                    {{ form.processing ? $t('settings.logo.uploading') : currentUrl ? $t('settings.logo.change') : $t('settings.logo.choose') }}
                </Button>
                <Button v-if="currentUrl" type="button" variant="outline" size="sm" :disabled="form.processing" @click="confirmRemove = true">
                    <Trash2 aria-hidden="true" />
                    {{ $t('settings.logo.remove') }}
                </Button>
            </div>

            <InputError :message="localError ? $t(localError) : (form.errors.logo ?? form.errors.logo_raster)" role="alert" />
        </div>

        <ConfirmDialog
            v-model:open="confirmRemove"
            :title="$t('settings.logo.remove_title')"
            :description="$t('settings.logo.remove_description')"
            :confirm-label="$t('settings.logo.remove')"
            :processing="removing"
            destructive
            @confirm="remove"
        />
    </div>
</template>
