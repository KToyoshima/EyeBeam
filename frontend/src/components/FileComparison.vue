<script setup lang="ts">
import { computed } from 'vue';
import type { FileChange } from '../codeChangeTypes';
import { compareLines } from '../compareLines';

const { file } = defineProps<{ file: FileChange }>();

const signs = { same: ' ', added: '+', removed: '-', skipped: ' ' } as const;
const lines = computed(() => compareLines(file.contentBefore, file.contentAfter));
</script>

<template>
    <details class="file-comparison" open>
        <summary>
            <span>{{ file.path }}</span>
            <small>{{ file.contentBefore === null ? 'New file' : 'Changed' }}</small>
        </summary>
        <pre tabindex="0"><code><span v-for="(line, position) in lines" :key="position" :class="`is-${line.kind}`">{{ signs[line.kind] }} {{ line.text }}
</span></code></pre>
    </details>
</template>
