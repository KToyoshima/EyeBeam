<script setup lang="ts">
import { BaseEdge, getSmoothStepPath } from '@xyflow/vue';
import type { EdgeProps } from '@xyflow/vue';
import { computed } from 'vue';
import type { LineEffect } from '../playback';

const mostTravellingRecords = 6;

defineOptions({ inheritAttrs: false });

const lineProps = defineProps<Pick<
    EdgeProps,
    'sourceX' | 'sourceY' | 'sourcePosition' | 'targetX' | 'targetY' | 'targetPosition' | 'label' | 'markerEnd'
> & {
    data?: { isMoving: boolean; distanceFromCard: number; effect?: LineEffect; frameId?: string };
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
    <!-- The records travel from the record they belong to, against the direction of the line. -->
    <g v-if="data?.effect" :key="data.frameId" :class="`effect-${data.effect.kind}`">
        <rect
            v-for="recordNumber in Math.min(data.effect.numberOfRecords, mostTravellingRecords)"
            :key="recordNumber"
            class="travelling-record"
            x="-13"
            y="-8"
            width="26"
            height="16"
            rx="4"
            :style="{ offsetPath: `path('${route.path}')`, animationDelay: `${recordNumber * 160}ms` }"
        />
    </g>
</template>
