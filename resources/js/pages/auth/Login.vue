<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Eye, EyeOff, IdCard, LoaderCircle, Lock, UserRound } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const form = useForm({
    // Prefilled after sign-up (/login?username=...).
    username: typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('username') ?? '') : '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthBase title="Welcome back" description="Log in to file tickets and follow IT requests for your office.">
        <Head title="Log in" />

        <div
            v-if="status"
            class="flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-[13px] text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
            {{ status }}
        </div>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <div>
                <label for="username" class="auth-label">Username</label>
                <div class="relative mt-1.5">
                    <UserRound class="auth-icon" />
                    <Input
                        id="username"
                        v-model="form.username"
                        type="text"
                        required
                        autofocus
                        tabindex="1"
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck="false"
                        placeholder="e.g. jdelacruz"
                        class="h-11 pl-9"
                    />
                </div>
                <InputError :message="form.errors.username" class="mt-1.5" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="auth-label">Password</label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-[12px] font-semibold text-primary no-underline hover:underline"
                        tabindex="5"
                    >
                        Forgot password?
                    </TextLink>
                </div>
                <div class="relative mt-1.5">
                    <Lock class="auth-icon" />
                    <Input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        tabindex="2"
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="h-11 pl-9 pr-10"
                    />
                    <button
                        type="button"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                        @click="showPassword = !showPassword"
                    >
                        <EyeOff v-if="showPassword" class="size-4" />
                        <Eye v-else class="size-4" />
                    </button>
                </div>
                <InputError :message="form.errors.password" class="mt-1.5" />
            </div>

            <label for="remember" class="flex w-fit cursor-pointer items-center gap-2 text-[13px] font-medium">
                <Checkbox id="remember" v-model:checked="form.remember" tabindex="3" />
                Keep me signed in
            </label>

            <Button type="submit" class="mt-1 h-11 w-full text-[13.5px]" tabindex="4" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" />
                Log in
                <ArrowRight v-if="!form.processing" />
            </Button>
        </form>

        <div class="flex items-center gap-3">
            <span class="h-px flex-1 bg-border" />
            <span class="text-[11.5px] font-medium text-muted-foreground">New here?</span>
            <span class="h-px flex-1 bg-border" />
        </div>

        <TextLink
            :href="route('register')"
            :tabindex="6"
            class="flex h-11 items-center justify-center gap-2 rounded-md border border-input bg-card text-[13.5px] font-semibold text-foreground no-underline shadow-xs transition-colors hover:bg-muted"
        >
            <IdCard class="size-4 text-primary" />
            Sign up with your Employee ID
        </TextLink>
    </AuthBase>
</template>
