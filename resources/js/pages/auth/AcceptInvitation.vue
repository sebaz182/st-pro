<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleAlert, LoaderCircle } from 'lucide-vue-next';

const props = defineProps<{
    token: string;
    email: string;
    valid: boolean;
}>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('invitation.accept'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <AuthLayout :title="$t('invitations.page.title')" :description="valid ? $t('invitations.page.description') : undefined">
        <Head :title="$t('invitations.page.head')" />

        <div v-if="!valid" class="flex flex-col gap-6">
            <Alert variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>{{ $t('invitations.page.invalid_title') }}</AlertTitle>
                <AlertDescription>{{ $t('invitations.invalid') }}</AlertDescription>
            </Alert>
            <Button variant="outline" as-child>
                <Link :href="route('login')">{{ $t('invitations.page.go_to_login') }}</Link>
            </Button>
        </div>

        <form v-else class="flex flex-col gap-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">{{ $t('ui.auth.email') }}</Label>
                <Input id="email" v-model="form.email" type="email" autocomplete="username" readonly aria-describedby="email-error" />
                <InputError id="email-error" :message="form.errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">{{ $t('ui.auth.new_password') }}</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    required
                    autofocus
                    autocomplete="new-password"
                    aria-describedby="password-error"
                />
                <InputError id="password-error" :message="form.errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">{{ $t('ui.auth.password_confirmation') }}</Label>
                <Input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                    aria-describedby="password-confirmation-error"
                />
                <InputError id="password-confirmation-error" :message="form.errors.password_confirmation" />
            </div>

            <InputError :message="form.errors.token" />

            <Button type="submit" class="w-full" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ $t('invitations.page.submit') }}
            </Button>
        </form>
    </AuthLayout>
</template>
