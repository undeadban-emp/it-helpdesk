<script setup lang="ts" generic="T extends string | number">
import { fieldClass } from '@/lib/helpdesk';
import { Check, ChevronDown, Search } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

/**
 * A select with a search box: click it, type to filter, pick with mouse or arrows + Enter.
 * Searches the label and the hint (e.g. a category's description).
 */
export interface SearchOption<V> {
    value: V;
    label: string;
    hint?: string | null;
}

const props = withDefaults(
    defineProps<{
        id: string;
        options: SearchOption<T>[];
        placeholder?: string;
        searchPlaceholder?: string;
        emptyText?: string;
        invalid?: boolean;
    }>(),
    { placeholder: 'Select…', searchPlaceholder: 'Search…', emptyText: 'Nothing matches your search.', invalid: false },
);

const model = defineModel<T | ''>({ required: true });

const open = ref(false);
const query = ref('');
const active = ref(0);
const root = ref<HTMLElement>();
const searchInput = ref<HTMLInputElement>();
const list = ref<HTMLElement>();

const selected = computed(() => props.options.find((o) => o.value === model.value));

const normalize = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
const filtered = computed(() => {
    const words = normalize(query.value).split(/\s+/).filter(Boolean);
    if (!words.length) return props.options;
    return props.options.filter((o) => {
        const text = normalize(`${o.label} ${o.hint ?? ''}`);
        return words.every((w) => text.includes(w));
    });
});

watch(query, () => (active.value = 0));

async function show() {
    open.value = true;
    query.value = '';
    active.value = Math.max(0, props.options.findIndex((o) => o.value === model.value));
    await nextTick();
    searchInput.value?.focus();
    scrollActive();
}

function close(focusButton = true) {
    open.value = false;
    if (focusButton) document.getElementById(props.id)?.focus();
}

function pick(o: SearchOption<T>) {
    model.value = o.value;
    close();
}

function scrollActive() {
    list.value?.querySelector<HTMLElement>(`[data-index="${active.value}"]`)?.scrollIntoView({ block: 'nearest' });
}

function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        active.value = Math.min(active.value + 1, filtered.value.length - 1);
        scrollActive();
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        active.value = Math.max(active.value - 1, 0);
        scrollActive();
    } else if (e.key === 'Enter') {
        e.preventDefault();
        const o = filtered.value[active.value];
        if (o) pick(o);
    } else if (e.key === 'Escape') {
        e.preventDefault();
        close();
    } else if (e.key === 'Tab') {
        close(false);
    }
}

// Close when clicking outside.
const onDocClick = (e: MouseEvent) => {
    if (open.value && root.value && !root.value.contains(e.target as Node)) close(false);
};
watch(open, (o) => (o ? document.addEventListener('mousedown', onDocClick) : document.removeEventListener('mousedown', onDocClick)));
onBeforeUnmount(() => document.removeEventListener('mousedown', onDocClick));
</script>

<template>
    <div ref="root" class="relative">
        <button
            :id="id"
            type="button"
            role="combobox"
            :aria-expanded="open"
            :aria-controls="`${id}-list`"
            :aria-invalid="invalid || undefined"
            :class="[fieldClass, 'h-10 items-center justify-between gap-2 text-left', invalid ? 'border-destructive' : '']"
            @click="open ? close() : show()"
            @keydown.down.prevent="show"
        >
            <span :class="['truncate', selected ? '' : 'text-muted-foreground/80']">{{ selected?.label ?? placeholder }}</span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
        </button>

        <div v-if="open" class="absolute z-50 mt-1 w-full overflow-hidden rounded-lg border border-border bg-card shadow-lg">
            <div class="flex items-center gap-2 border-b border-border px-3">
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <input
                    ref="searchInput"
                    v-model="query"
                    type="text"
                    :placeholder="searchPlaceholder"
                    :aria-label="searchPlaceholder"
                    :aria-controls="`${id}-list`"
                    :aria-activedescendant="filtered[active] ? `${id}-opt-${active}` : undefined"
                    class="h-10 w-full bg-transparent text-[13px] outline-none placeholder:text-muted-foreground/80"
                    autocomplete="off"
                    @keydown="onKey"
                />
            </div>
            <ul :id="`${id}-list`" ref="list" role="listbox" class="max-h-72 overflow-y-auto py-1">
                <li
                    v-for="(o, i) in filtered"
                    :id="`${id}-opt-${i}`"
                    :key="String(o.value)"
                    :data-index="i"
                    role="option"
                    :aria-selected="o.value === model"
                    :class="['flex cursor-pointer items-start gap-2 px-3 py-2 text-[13px]', i === active ? 'bg-primary/10' : '']"
                    @mouseenter="active = i"
                    @mousedown.prevent="pick(o)"
                >
                    <Check :class="['mt-0.5 size-4 shrink-0 text-primary', o.value === model ? '' : 'invisible']" />
                    <span class="min-w-0">
                        <span class="block font-medium">{{ o.label }}</span>
                        <span v-if="o.hint" class="line-clamp-1 block text-xs text-muted-foreground">{{ o.hint }}</span>
                    </span>
                </li>
                <li v-if="!filtered.length" class="px-3 py-6 text-center text-[13px] text-muted-foreground">{{ emptyText }}</li>
            </ul>
        </div>
    </div>
</template>
