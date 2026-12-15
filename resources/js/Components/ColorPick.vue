<script setup>
import { computed } from 'vue';
const props = defineProps({ modelValue: { type: String, default: '#6e7781' } });
const emit = defineEmits(['update:modelValue']);
const swatches = ['#e5484d', '#f76b15', '#f5a524', '#30a46c', '#12a594', '#4ea7fc', '#5e6ad2', '#8e4ec6', '#6e7781'];
const custom = computed(() => !swatches.includes(props.modelValue?.toLowerCase()));
</script>

<template>
    <div class="swatches">
        <button
            v-for="color in swatches"
            :key="color"
            type="button"
            class="swatch"
            :class="{ on: modelValue?.toLowerCase() === color }"
            :style="{ '--c': color }"
            :title="color"
            @click="emit('update:modelValue', color)"
        />
        <label class="swatch custom" :class="{ on: custom }" :style="custom ? { '--c': modelValue } : null" title="Custom color">
            <input type="color" :value="modelValue" @input="emit('update:modelValue', $event.target.value)">
        </label>
    </div>
</template>
