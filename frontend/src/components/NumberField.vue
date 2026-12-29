<script setup lang="ts">
const { smallest = 1, largest = 50 } = defineProps<{ label: string; smallest?: number; largest?: number }>();
const enteredNumber = defineModel<number>({ required: true });

function useNumber(event: Event): void {
    const input = event.target as HTMLInputElement;
    const numberInRange = Math.min(largest, Math.max(smallest, Math.round(Number(input.value) || 0)));

    enteredNumber.value = numberInRange;
    input.value = String(numberInRange);
}
</script>

<template>
    <input type="number" :aria-label="label" :min="smallest" :max="largest" :value="enteredNumber" @change="useNumber">
</template>
