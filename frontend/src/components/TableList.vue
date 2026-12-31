<script setup lang="ts">
import { computed, ref } from 'vue';
import { shortClassName } from '../buildMap';
import { isMadeByAiTool } from '../madeByAiTool';
import type { TableCard } from '../mapTypes';
import type { ScanProblem } from '../scanTypes';
import { searchCards } from '../searchCards';
import type { CodeChanges } from '../useCodeChanges';
import type { Drafts } from '../useDrafts';
import type { ProjectMap } from '../useProjectMap';

const { codeChanges, drafts, projectMap } = defineProps<{ codeChanges: CodeChanges; drafts: Drafts; projectMap: ProjectMap }>();
const emit = defineEmits<{ show: [card: TableCard] }>();
const { cards, highlightedCardIds, layout, problems } = projectMap;

const { canWriteDrafts } = codeChanges;
const { allDrafts, loadError: draftError, problems: draftProblems } = drafts;

const searchText = ref('');
const matches = computed(() => searchCards(cards.value, searchText.value));

function highlightMatches(): void {
    if (searchText.value.trim() !== '') {
        projectMap.highlight(matches.value.map(({ card }) => card.id));
    }
}

function findCardOfProblem(problem: ScanProblem): TableCard | undefined {
    return cards.value.find((card) => card.problems.includes(problem));
}
</script>

<template>
    <aside class="table-list" aria-label="Tables">
        <form class="search" role="search" @submit.prevent="highlightMatches">
            <input v-model="searchText" type="search" placeholder="Find a table, model or column" aria-label="Find a table, model or column">
            <button v-if="searchText.trim() !== '' && matches.length > 0" type="submit">Highlight {{ matches.length }}</button>
        </form>

        <div class="list-content">
            <p v-if="matches.length === 0 && cards.length > 0" class="quiet-text">Nothing matches "{{ searchText }}".</p>
            <ul class="table-rows">
                <li v-for="{ card, matchingColumnNames } in matches" :key="card.id">
                    <input
                        type="checkbox"
                        :checked="highlightedCardIds.has(card.id)"
                        :aria-label="`Highlight ${card.title}`"
                        @change="projectMap.toggleHighlight(card.id)"
                    >
                    <button type="button" @click="emit('show', card)">
                        <span>{{ card.title }}</span>
                        <small v-if="matchingColumnNames.length > 0">{{ matchingColumnNames.join(', ') }}</small>
                        <small v-else>{{ card.models.map((model) => shortClassName(model.modelClass)).join(', ') }}</small>
                    </button>
                </li>
            </ul>

            <section v-if="allDrafts.length > 0 || draftError" class="draft-list">
                <h2>Drafts</h2>
                <p v-if="draftError" class="is-not-met" role="alert">{{ draftError }}</p>
                <ul>
                    <li v-for="listedDraft in allDrafts" :key="listedDraft.draft.id">
                        <button type="button" @click="drafts.edit(listedDraft)">
                            {{ drafts.describeDraft(listedDraft) }}
                            <small v-if="isMadeByAiTool(listedDraft)" class="ai-tag" title="Drafted by an AI tool">AI</small>
                            <small v-if="draftProblems.some((problem) => problem.isBlocking && problem.draftId === listedDraft.draft.id)" class="is-not-met">Fix first</small>
                        </button>
                    </li>
                </ul>
                <button v-if="allDrafts.length > 0" type="button" class="main-button" :disabled="!canWriteDrafts" @click="codeChanges.openCode()">Write to code</button>
            </section>

            <section v-if="layout.highlights.length > 0">
                <h2>Saved highlights</h2>
                <ul class="saved-highlights">
                    <li v-for="savedHighlight in layout.highlights" :key="savedHighlight.id">
                        <button type="button" @click="projectMap.highlight(savedHighlight.cardIds)">{{ savedHighlight.name }}</button>
                        <button
                            type="button"
                            class="remove-button"
                            :aria-label="`Delete the highlight ${savedHighlight.name}`"
                            title="Delete"
                            @click="projectMap.removeSavedHighlight(savedHighlight)"
                        >
                            &times;
                        </button>
                    </li>
                </ul>
            </section>

            <details v-if="problems.length > 0" class="problem-list">
                <summary>{{ problems.length }} {{ problems.length === 1 ? 'thing' : 'things' }} to look at</summary>
                <ul>
                    <li v-for="problem in problems" :key="problem.explanation">
                        <button v-if="findCardOfProblem(problem)" type="button" @click="emit('show', findCardOfProblem(problem)!)">{{ problem.explanation }}</button>
                        <span v-else>{{ problem.explanation }}</span>
                    </li>
                </ul>
            </details>
        </div>
    </aside>
</template>
