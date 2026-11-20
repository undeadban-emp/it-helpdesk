<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Link } from '@inertiajs/vue3';
import { CalendarDays, CheckCircle2, Clock, Ticket, Wrench } from 'lucide-vue-next';

defineProps<{
    title?: string;
    description?: string;
}>();

const features = [
    { icon: Ticket, text: 'File an IT ticket in under a minute, with photos' },
    { icon: Wrench, text: 'See who took your ticket and follow it until it is fixed' },
    { icon: CalendarDays, text: 'Request IT personnel for seminars, meetings and trainings' },
];

const steps = [
    { label: 'Submitted', hint: 'Your office files the problem', tone: 'bg-sky-400' },
    { label: 'Acknowledged', hint: 'A technician takes it and is coming', tone: 'bg-violet-400' },
    { label: 'Resolved', hint: 'Fixed, with the issue and solution', tone: 'bg-emerald-400' },
];
</script>

<template>
    <div class="grid min-h-dvh bg-card lg:grid-cols-2">
        <!-- Form: right side on large screens (only column on phones) -->
        <div class="flex flex-col px-6 py-8 sm:px-10 lg:order-2 lg:px-16">
            <Link :href="route('home')" class="flex items-center gap-2.5">
                <span class="flex size-9 items-center justify-center rounded-md bg-gradient-to-br from-emerald-500 to-primary text-white shadow-md">
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                <span class="leading-tight">
                    <span class="block text-[15px] font-bold tracking-tight">IT Helpdesk</span>
                    <span class="block text-[11px] font-medium text-muted-foreground">Support &amp; Services</span>
                </span>
            </Link>

            <div class="flex flex-1 items-center py-10">
                <div class="mx-auto w-full max-w-[400px]">
                    <h1 v-if="title" class="text-[22px] font-bold tracking-tight">{{ title }}</h1>
                    <p v-if="description" class="mt-1.5 text-[13px] text-muted-foreground">{{ description }}</p>
                    <div class="mt-7 flex flex-col gap-5">
                        <slot />
                    </div>
                </div>
            </div>

            <p class="text-center text-[11.5px] text-muted-foreground lg:text-left">© {{ new Date().getFullYear() }} IT Helpdesk · Information Technology Unit</p>
        </div>

        <!-- Brand panel: left side on large screens -->
        <div class="relative hidden items-center justify-center overflow-hidden bg-gradient-to-bl from-[#146553] via-[#135144] to-[#082720] p-12 lg:order-1 lg:flex">
            <!-- dotted texture -->
            <div class="pointer-events-none absolute inset-0 opacity-[0.12] [background-image:radial-gradient(circle_at_center,white_1px,transparent_1px)] [background-size:22px_22px]" />
            <div class="pointer-events-none absolute -top-24 -right-24 size-80 rounded-full bg-emerald-400/20 blur-3xl" />
            <div class="pointer-events-none absolute -bottom-32 -left-20 size-96 rounded-full bg-teal-300/10 blur-3xl" />

            <div class="relative w-full max-w-[440px]">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[11.5px] font-medium text-white/90">
                    <span class="size-1.5 rounded-full bg-emerald-300" /> For every office in the province
                </span>
                <h2 class="mt-4 text-[26px] leading-tight font-bold text-white">Everything your office needs from IT, in one place.</h2>
                <p class="mt-2 text-[13.5px] text-white/70">Report problems, track repairs and book IT help for your events.</p>

                <ul class="mt-6 space-y-2.5">
                    <li v-for="f in features" :key="f.text" class="flex items-center gap-2.5 text-[13px] text-white">
                        <CheckCircle2 class="size-4 shrink-0 text-emerald-300" />
                        {{ f.text }}
                    </li>
                </ul>

                <!-- How a ticket moves -->
                <div class="mt-8 rounded-lg border border-white/15 bg-white/10 p-5 backdrop-blur-sm">
                    <p class="flex items-center gap-1.5 text-[11.5px] font-semibold tracking-wide text-white/70 uppercase">
                        <Clock class="size-3.5" /> How a ticket moves
                    </p>
                    <ol class="mt-4 space-y-3.5">
                        <li v-for="(s, i) in steps" :key="s.label" class="relative flex gap-3">
                            <span
                                v-if="i < steps.length - 1"
                                class="absolute top-6 left-[11px] h-[calc(100%-6px)] w-px bg-white/20"
                                aria-hidden="true"
                            />
                            <span class="relative flex size-6 shrink-0 items-center justify-center rounded-full bg-white/15 text-[11px] font-bold text-white">
                                {{ i + 1 }}
                            </span>
                            <span>
                                <span class="flex items-center gap-1.5 text-[13px] font-semibold text-white">
                                    <span :class="['size-1.5 rounded-full', s.tone]" /> {{ s.label }}
                                </span>
                                <span class="block text-[12px] text-white/65">{{ s.hint }}</span>
                            </span>
                        </li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</template>
