<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Info, LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthBase :title="$t('ui.auth.login.title')" :description="$t('ui.auth.login.description')">
        <Head :title="$t('ui.auth.login.head')" />

        <Alert v-if="status" role="status">
            <Info aria-hidden="true" />
            <AlertDescription>{{ status }}</AlertDescription>
        </Alert>

        <form @submit.prevent="submit" class="flex flex-col gap-6">
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="email">{{ $t('ui.auth.email') }}</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autofocus
                        autocomplete="email"
                        v-model="form.email"
                        :placeholder="$t('ui.auth.email_placeholder')"
                        aria-describedby="email-error"
                    />
                    <InputError id="email-error" :message="form.errors.email" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <Label for="password">{{ $t('ui.auth.password') }}</Label>
                        <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-sm">
                            {{ $t('ui.auth.login.forgot') }}
                        </TextLink>
                    </div>
                    <Input
                        id="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        v-model="form.password"
                        aria-describedby="password-error"
                    />
                    <InputError id="password-error" :message="form.errors.password" />
                </div>

                <div class="flex items-center gap-3">
                    <Checkbox id="remember" v-model:checked="form.remember" />
                    <Label for="remember">{{ $t('ui.auth.remember') }}</Label>
                </div>

                <Button type="submit" class="mt-4 w-full" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                    {{ $t('ui.auth.login.submit') }}
                </Button>
            </div>
        </form>

        <p class="text-center text-sm text-muted-foreground">{{ $t('ui.auth.login.help') }}</p>
    </AuthBase>
</template>
