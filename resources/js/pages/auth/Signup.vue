<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AuthBase from '@/layouts/AuthLayout.vue';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    AtSign,
    Building2,
    Check,
    CheckCircle2,
    IdCard,
    KeyRound,
    LoaderCircle,
    Lock,
    MessageSquareText,
    Smartphone,
    UserRound,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

type Step = 'id' | 'otp' | 'account';

const props = defineProps<{
    step: Step;
    employee: {
        employee_id: string;
        name: string;
        designation: string | null;
        office: string | null;
        phone: string;
        email: string | null;
        username: string | null;
    } | null;
    otp: { resend_at: string | null; expires_at: string | null; length: number } | null;
    otpPreview: string | null;
}>();

const page = usePage<SharedData>();

const steps: { key: Step; label: string; icon: typeof IdCard }[] = [
    { key: 'id', label: 'Employee ID', icon: IdCard },
    { key: 'otp', label: 'Verify phone', icon: MessageSquareText },
    { key: 'account', label: 'Create login', icon: KeyRound },
];
const stepIndex = computed(() => steps.findIndex((s) => s.key === props.step));

const titles: Record<Step, [string, string]> = {
    id: ['Create your account', 'Sign up with your Employee ID. Your name and office come from the payroll record.'],
    otp: ['Verify your phone', 'Enter the code we sent to the mobile number on your employee record.'],
    account: ['Create your login', 'Choose the username and password you will use to log in.'],
};

// ---- Step 1: Employee ID ---------------------------------------------------------
const idForm = useForm({ employee_id: '' });
const lookup = () => idForm.post(route('register.lookup'), { preserveScroll: true });

// ---- Step 2: code ------------------------------------------------------------------
const codeForm = useForm({ code: '' });
const verify = () => codeForm.post(route('register.verify'), { preserveScroll: true, onError: () => codeForm.reset('code') });
const resending = ref(false);
const resend = () => {
    resending.value = true;
    router.post(route('register.resend'), {}, { preserveScroll: true, onFinish: () => (resending.value = false) });
};
const restart = () => router.post(route('register.restart'));

const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 1000)));
onBeforeUnmount(() => clearInterval(timer));
const secondsUntil = (iso: string | null | undefined) => (iso ? Math.max(0, Math.ceil((new Date(iso).getTime() - now.value) / 1000)) : 0);
const resendIn = computed(() => secondsUntil(props.otp?.resend_at));
const expiresIn = computed(() => secondsUntil(props.otp?.expires_at));
const mmss = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

// Temporary (no SMS yet): show the code in an alert right after it is "sent".
watch(
    () => props.otpPreview,
    (code) => {
        if (code) setTimeout(() => window.alert(`Your IT Helpdesk verification code is ${code}\n\n(Test mode: SMS is not connected yet.)`), 50);
    },
    { immediate: true },
);

// ---- Step 3: account ----------------------------------------------------------------
const accountForm = useForm({
    username: props.employee?.username ?? '',
    email: props.employee?.email ?? '',
    password: '',
    password_confirmation: '',
});
watch(
    () => props.employee?.username,
    (u) => {
        if (u && !accountForm.username) accountForm.username = u;
        if (props.employee?.email && !accountForm.email) accountForm.email = props.employee.email;
    },
);
const createAccount = () =>
    accountForm.post(route('register.store'), {
        preserveScroll: true,
        onFinish: () => accountForm.reset('password', 'password_confirmation'),
    });

const errors = computed(() => page.props.errors ?? {});
</script>

<template>
    <AuthBase :title="titles[step][0]" :description="titles[step][1]">
        <Head title="Sign up" />

        <!-- Progress -->
        <ol class="mb-2 flex items-center gap-2">
            <li v-for="(s, i) in steps" :key="s.key" class="flex flex-1 items-center gap-2">
                <span
                    :class="[
                        'flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold transition-colors',
                        i < stepIndex
                            ? 'bg-primary text-primary-foreground'
                            : i === stepIndex
                              ? 'bg-primary text-primary-foreground ring-4 ring-primary/15'
                              : 'bg-muted text-muted-foreground',
                    ]"
                >
                    <Check v-if="i < stepIndex" class="size-4" />
                    <template v-else>{{ i + 1 }}</template>
                </span>
                <span :class="['hidden text-xs font-medium sm:block', i === stepIndex ? 'text-foreground' : 'text-muted-foreground']">{{
                    s.label
                }}</span>
                <span v-if="i < steps.length - 1" :class="['h-px flex-1', i < stepIndex ? 'bg-primary' : 'bg-border']" />
            </li>
        </ol>

        <p
            v-if="page.props.flash?.success && step !== 'id'"
            class="flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-[13px] text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
            {{ page.props.flash.success }}
        </p>

        <!-- Test mode notice -->
        <div
            v-if="otpPreview && step === 'otp'"
            class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2.5 text-[13px] text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <strong>Test mode:</strong> SMS is not connected yet. Your code is
            <span class="font-mono text-base font-bold tracking-widest">{{ otpPreview }}</span>
        </div>

        <!-- Employee card (steps 2 and 3) -->
        <div v-if="employee && step !== 'id'" class="space-y-2 rounded-md border bg-muted/50 p-4 text-[13px]">
            <div class="flex items-center gap-2 font-medium">
                <UserRound class="size-4 text-muted-foreground" />
                {{ employee.name }}
                <span class="ml-auto font-mono text-xs text-muted-foreground">ID {{ employee.employee_id }}</span>
            </div>
            <p v-if="employee.designation" class="pl-6 text-xs text-muted-foreground">{{ employee.designation }}</p>
            <div class="flex items-center gap-2"><Building2 class="size-4 text-muted-foreground" /> {{ employee.office ?? '—' }}</div>
            <div class="flex items-center gap-2"><Smartphone class="size-4 text-muted-foreground" /> {{ employee.phone }}</div>
            <p v-if="step === 'account'" class="flex items-center gap-1.5 pt-1 text-xs text-muted-foreground">
                <Lock class="size-3" /> From the payroll record. Ask HR if something is wrong.
            </p>
        </div>

        <!-- Step 1 -->
        <form v-if="step === 'id'" class="flex flex-col gap-6" @submit.prevent="lookup">
            <div>
                <label for="employee_id" class="auth-label">Employee ID</label>
                <div class="relative mt-1.5">
                    <IdCard class="auth-icon" />
                    <Input
                        id="employee_id"
                        v-model="idForm.employee_id"
                        required
                        autofocus
                        maxlength="8"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="e.g. 1234"
                        class="h-11 pl-9 font-mono text-base tracking-widest"
                    />
                </div>
                <p class="mt-1.5 text-[12px] text-muted-foreground">
                    The number on your employee ID. We'll text a code to the mobile number HR has on file.
                </p>
                <InputError :message="idForm.errors.employee_id" class="mt-1.5" />
            </div>
            <Button type="submit" class="h-11 w-full text-[13.5px]" :disabled="idForm.processing">
                <LoaderCircle v-if="idForm.processing" class="animate-spin" />
                Send code
                <ArrowRight v-if="!idForm.processing" />
            </Button>
        </form>

        <!-- Step 2 -->
        <form v-else-if="step === 'otp'" class="flex flex-col gap-5" @submit.prevent="verify">
            <div class="grid gap-1.5">
                <label for="code" class="auth-label">Verification code</label>
                <Input
                    id="code"
                    v-model="codeForm.code"
                    required
                    autofocus
                    :maxlength="otp?.length ?? 6"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    :placeholder="'•'.repeat(otp?.length ?? 6)"
                    class="h-14 text-center font-mono text-2xl font-semibold tracking-[0.5em]"
                    @input="codeForm.code = codeForm.code.replace(/\D/g, '')"
                />
                <p v-if="expiresIn > 0" class="text-xs text-muted-foreground">Code expires in {{ mmss(expiresIn) }}.</p>
                <p v-else-if="otp?.expires_at" class="text-xs text-red-600">This code has expired. Request a new one.</p>
                <InputError :message="codeForm.errors.code || errors.code" />
                <InputError :message="errors.employee_id" />
            </div>
            <Button type="submit" class="h-11 w-full text-[13.5px]" :disabled="codeForm.processing || codeForm.code.length < (otp?.length ?? 6)">
                <LoaderCircle v-if="codeForm.processing" class="animate-spin" />
                Verify
            </Button>
            <div class="flex items-center justify-between text-[13px]">
                <button type="button" class="text-muted-foreground underline-offset-4 hover:underline" @click="restart">Not you? Start over</button>
                <button
                    type="button"
                    class="font-semibold text-primary underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline"
                    :disabled="resendIn > 0 || resending"
                    @click="resend"
                >
                    {{ resendIn > 0 ? `Resend code in ${resendIn}s` : 'Resend code' }}
                </button>
            </div>
        </form>

        <!-- Step 3 -->
        <form v-else class="flex flex-col gap-5" @submit.prevent="createAccount">
            <div>
                <label for="username" class="auth-label">Username</label>
                <div class="relative mt-1.5">
                    <UserRound class="auth-icon" />
                    <Input
                        id="username"
                        v-model="accountForm.username"
                        required
                        autofocus
                        minlength="3"
                        maxlength="30"
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck="false"
                        class="h-11 pl-9"
                        @input="accountForm.username = accountForm.username.toLowerCase().replace(/\s/g, '')"
                    />
                </div>
                <p class="mt-1.5 text-[12px] text-muted-foreground">You'll use this to log in. Letters, numbers, dot, dash or underscore.</p>
                <InputError :message="accountForm.errors.username" class="mt-1.5" />
            </div>

            <div>
                <label for="email" class="auth-label">Email address <span class="font-normal normal-case">(optional)</span></label>
                <div class="relative mt-1.5">
                    <AtSign class="auth-icon" />
                    <Input
                        id="email"
                        v-model="accountForm.email"
                        type="email"
                        autocomplete="email"
                        placeholder="For ticket updates and password reset"
                        class="h-11 pl-9"
                    />
                </div>
                <InputError :message="accountForm.errors.email" class="mt-1.5" />
            </div>

            <div>
                <label for="password" class="auth-label">Password</label>
                <div class="relative mt-1.5">
                    <Lock class="auth-icon" />
                    <Input
                        id="password"
                        v-model="accountForm.password"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="••••••••"
                        class="h-11 pl-9"
                    />
                </div>
                <InputError :message="accountForm.errors.password" class="mt-1.5" />
            </div>

            <div>
                <label for="password_confirmation" class="auth-label">Confirm password</label>
                <div class="relative mt-1.5">
                    <KeyRound class="auth-icon" />
                    <Input
                        id="password_confirmation"
                        v-model="accountForm.password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="••••••••"
                        class="h-11 pl-9"
                    />
                </div>
                <InputError :message="accountForm.errors.password_confirmation || errors.code" class="mt-1.5" />
            </div>

            <Button type="submit" class="h-11 w-full text-[13.5px]" :disabled="accountForm.processing">
                <LoaderCircle v-if="accountForm.processing" class="animate-spin" />
                Create account
                <ArrowRight v-if="!accountForm.processing" />
            </Button>
            <button type="button" class="text-[13px] text-muted-foreground underline-offset-4 hover:underline" @click="restart">Start over</button>
        </form>

        <p class="text-center text-[13px] text-muted-foreground">
            Already have an account?
            <TextLink :href="route('login')" class="font-semibold text-primary no-underline hover:underline">Log in</TextLink>
        </p>
    </AuthBase>
</template>
