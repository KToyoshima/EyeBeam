<script setup lang="ts">
import { BaseEdge, getSmoothStepPath } from '@xyflow/vue';
import type { EdgeProps } from '@xyflow/vue';
import { computed } from 'vue';

defineOptions({ inheritAttrs: false });

const lineProps = defineProps<Pick<
    EdgeProps,
    'sourceX' | 'sourceY' | 'sourcePosition' | 'targetX' | 'targetY' | 'targetPosition' | 'label' | 'markerEnd'
> & {
    data?: { isMoving: boolean; distanceFromCard: number };
}>();

const route = computed(() => {
    const [path, labelX, labelY] = getSmoothStepPath({ ...lineProps, offset: lineProps.data?.distanceFromCard });

    return { path, labelX, labelY };
});
</script>

<template>
    <path v-if="data?.isMoving" class="moving-dots" :d="route.path" />
    <BaseEdge
        :path="route.path"
        :label-x="route.labelX"
        :label-y="route.labelY"
        :label="label"
        label-show-bg
        :marker-end="markerEnd"
    />
</template>
