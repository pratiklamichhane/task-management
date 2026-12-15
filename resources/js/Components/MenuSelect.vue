<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Avatar from './Avatar.vue';

const props = defineProps({
    modelValue: { default: '' },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Select' },
    disabled: Boolean,
    plain: Boolean,
});

const emit = defineEmits(['update:modelValue']);
const open = ref(false);
const root = ref(null);
const place = ref({});

const current = computed(() => props.options.find((option) => String(option.value) === String(props.modelValue ?? '')));

function letters(option) {
    if (!option?.person) return null;
    const name = option.label || '';
    const initials = option.initials || name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('') || '?';
    return { name, initials };
}

function toggle() {
    if (props.disabled) return;
    if (open.value) {
        open.value = false;
        return;
    }
    const rect = root.value.getBoundingClientRect();
    const below = window.innerHeight - rect.bottom;
    const upward = below < 200 && rect.top > below;
    place.value = {
        top: upward ? 'auto' : `${rect.bottom + 4}px`,
        bottom: upward ? `${window.innerHeight - rect.top + 4}px` : 'auto',
        left: `${Math.max(8, Math.min(rect.left, window.innerWidth - 220))}px`,
        minWidth: `${Math.max(rect.width, 188)}px`,
    };
    open.value = true;
}

function choose(value) {
    emit('update:modelValue', value);
    open.value = false;
}

function onPointer(event) {
    if (!root.value?.contains(event.target)) open.value = false;
}

function onScroll() {
    open.value = false;
}

onMounted(() => {
    document.addEventListener('pointerdown', onPointer);
    document.addEventListener('scroll', onScroll, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onPointer);
    document.removeEventListener('scroll', onScroll, true);
});
</script>

<template>
    <div ref="root" class="menu-select" :class="{ plain, open }">
        <button type="button" class="menu-trigger" :disabled="disabled" @click="toggle">
            <Avatar v-if="letters(current)" :user="letters(current)" :size="18" />
            <span v-else-if="current?.color" class="dot" :style="{ '--c': current.color }" />
            <span class="min-w-0 truncate">{{ current?.label || placeholder }}</span>
            <span class="menu-caret" />
        </button>
        <div v-if="open" class="menu-pop" :style="place">
            <button
                v-for="option in options"
                :key="String(option.value)"
                type="button"
                class="menu-option"
                :class="{ on: String(option.value) === String(modelValue ?? '') }"
                @click="choose(option.value)"
            >
                <Avatar v-if="letters(option)" :user="letters(option)" :size="18" />
                <span v-else-if="option.color" class="dot" :style="{ '--c': option.color }" />
                <span class="min-w-0 truncate">{{ option.label }}</span>
            </button>
        </div>
    </div>
</template>
