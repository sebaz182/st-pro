<script setup lang="ts">
import { TransitionRoot } from '@headlessui/vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type AuthUser, type BreadcrumbItem } from '@/types';

defineProps<{
    status?: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: trans('ui.settings.profile.head'),
        href: route('profile.edit'),
    },
];

const page = usePage();
const user = page.props.auth.user as AuthUser;

// Only the name can be changed here: the email is changed by an administrator.
const form = useForm({
    name: user.name,
});

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="$t('ui.settings.profile.head')" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall :title="$t('ui.settings.profile.title')" :description="$t('ui.settings.profile.description')" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="name">{{ $t('ui.settings.profile.name') }}</Label>
                        <Input
                            id="name"
                            class="mt-1 block w-full"
                            v-model="form.name"
                            required
                            maxlength="255"
                            autocomplete="name"
                            :placeholder="$t('ui.settings.profile.name_placeholder')"
                            aria-describedby="name-error"
                        />
                        <InputError id="name-error" class="mt-2" :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">{{ $t('ui.settings.profile.email') }}</Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full bg-muted"
                            :model-value="user.email"
                            readonly
                            autocomplete="username"
                            aria-describedby="email-help"
                        />
                        <p id="email-help" class="text-sm text-muted-foreground">{{ $t('ui.settings.profile.email_help') }}</p>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button type="submit" :disabled="form.processing">{{ $t('ui.common.save') }}</Button>

                        <TransitionRoot
                            :show="form.recentlySuccessful"
                            enter="transition ease-in-out"
                            enter-from="opacity-0"
                            leave="transition ease-in-out"
                            leave-to="opacity-0"
                        >
                            <p class="text-sm text-muted-foreground" role="status">{{ $t('ui.common.saved') }}</p>
                        </TransitionRoot>
                    </div>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
