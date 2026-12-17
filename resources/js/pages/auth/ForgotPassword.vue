<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Info, LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
}>();

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <AuthLayout :title="$t('ui.auth.forgot.title')" :description="$t('ui.auth.forgot.description')">
        <Head :title="$t('ui.auth.forgot.head')" />

        <Alert v-if="status" role="status">
            <Info aria-hidden="true" />
            <AlertDescription>{{ status }}</AlertDescription>
        </Alert>

        <div class="space-y-6">
            <form @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="email">{{ $t('ui.auth.email') }}</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        autocomplete="email"
                        v-model="form.email"
                        autofocus
                        :placeholder="$t('ui.auth.email_placeholder')"
                        aria-describedby="email-error"
                    />
                    <InputError id="email-error" :message="form.errors.email" />
                </div>

                <div class="my-6 flex items-center justify-start">
                    <Button type="submit" class="w-full" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        {{ $t('ui.auth.forgot.submit') }}
                    </Button>
                </div>
            </form>

            <div class="space-x-1 text-center text-sm text-muted-foreground">
                <span>{{ $t('ui.auth.forgot.back') }}</span>
                <TextLink :href="route('login')">{{ $t('ui.auth.forgot.back_link') }}</TextLink>
            </div>
        </div>
    </AuthLayout>
</template>
