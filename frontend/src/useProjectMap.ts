import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { applyDrafts } from './applyDrafts';
import { arrangeCards, placeNewCards } from './arrangeCards';
import { buildMap } from './buildMap';
import { createId } from './createId';
import { createEmptyDrafts } from './draftTypes';
import type { ProjectDrafts } from './draftTypes';
import { groupColorNames } from './mapTypes';
import type { GroupColorName, MapLayout, MapPosition, RelationshipLine, SavedHighlight, TableCard, TableGroup } from './mapTypes';
import type { ScanProblem, ScanResult } from './scanTypes';
import { requestSavedLayout, requestScan, sendLayout } from './serverRequests';

const waitBeforeSavingInMilliseconds = 400;

function describeError(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
}

/** Holds everything the page shows, and saves the layout when it changes. */
export function useProjectMap() {
    const cards = ref<TableCard[]>([]);
    const lines = ref<RelationshipLine[]>([]);
    const problems = ref<ScanProblem[]>([]);
    const drafts = ref<ProjectDrafts>(createEmptyDrafts());
    const lastScanResult = shallowRef<ScanResult | null>(null);
    const defaultConnectionName = computed(() => lastScanResult.value?.defaultConnectionName ?? '');
    const layout = ref<MapLayout>({ cardPositions: {}, groups: [], highlights: [], showsOnlyKeyColumns: false });
    const highlightedCardIds = ref<ReadonlySet<string>>(new Set());
    const openedCardId = ref<string | null>(null);
    const isScanning = ref(true);
    const scanError = ref<string | null>(null);
    const layoutError = ref<string | null>(null);
    const saveStatus = ref<'saved' | 'saving' | 'failed'>('saved');

    const cardsById = computed(() => new Map(cards.value.map((card) => [card.id, card])));
    const openedCard = computed(() => cardsById.value.get(openedCardId.value ?? '') ?? null);

    let isSavingAllowed = false;
    let saveTimer: ReturnType<typeof setTimeout> | undefined;
    let lastSave: Promise<void> = Promise.resolve();

    async function saveLayout(): Promise<void> {
        try {
            await sendLayout(layout.value);
            saveStatus.value = 'saved';
            layoutError.value = null;
        } catch (error) {
            saveStatus.value = 'failed';
            layoutError.value = `The last change to the map is not saved. ${describeError(error)}`;
        }
    }

    watch(layout, () => {
        if (!isSavingAllowed) {
            return;
        }

        saveStatus.value = 'saving';
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            // One save at a time, so that an older layout never arrives last.
            lastSave = lastSave.then(saveLayout);
        }, waitBeforeSavingInMilliseconds);
    }, { deep: true });

    async function scan(): Promise<void> {
        isScanning.value = true;
        scanError.value = null;

        try {
            const scanResult = await requestScan();
            const projectMap = buildMap(applyDrafts(scanResult, drafts.value));
            const hasSavedPositions = projectMap.cards.some((card) => layout.value.cardPositions[card.id] !== undefined);

            layout.value.cardPositions = hasSavedPositions
                ? placeNewCards(projectMap.cards, layout.value.cardPositions, layout.value.showsOnlyKeyColumns)
                : await arrangeCards(projectMap.cards, projectMap.lines, layout.value.groups, layout.value.showsOnlyKeyColumns);

            lastScanResult.value = scanResult;
            cards.value = projectMap.cards;
            lines.value = projectMap.lines;
            problems.value = scanResult.problems;
            highlight([...highlightedCardIds.value]);
        } catch (error) {
            scanError.value = `The project could not be scanned. ${describeError(error)}`;
        } finally {
            isScanning.value = false;
        }
    }

    /** Shows the drafts together with what the last scan found. */
    function useDrafts(newDrafts: ProjectDrafts): void {
        drafts.value = newDrafts;

        if (lastScanResult.value === null) {
            return;
        }

        const projectMap = buildMap(applyDrafts(lastScanResult.value, newDrafts));

        layout.value.cardPositions = placeNewCards(projectMap.cards, layout.value.cardPositions, layout.value.showsOnlyKeyColumns);
        cards.value = projectMap.cards;
        lines.value = projectMap.lines;
        highlight([...highlightedCardIds.value]);
    }

    async function start(): Promise<void> {
        let layoutWasRead = false;

        try {
            layout.value = await requestSavedLayout();
            layoutWasRead = true;
        } catch (error) {
            // Saving now would replace a file that the person may want to repair.
            layoutError.value = `Changes to the map are not saved. ${describeError(error)}`;
        }

        await scan();
        await nextTick();
        isSavingAllowed = layoutWasRead;
    }

    async function arrange(): Promise<void> {
        layout.value.cardPositions = {
            ...layout.value.cardPositions,
            ...await arrangeCards(cards.value, lines.value, layout.value.groups, layout.value.showsOnlyKeyColumns),
        };
    }

    function moveCards(cardIds: string[], distance: MapPosition): void {
        for (const cardId of cardIds) {
            const position = layout.value.cardPositions[cardId];

            if (position !== undefined) {
                position.x = Math.round(position.x + distance.x);
                position.y = Math.round(position.y + distance.y);
            }
        }
    }

    function highlight(cardIds: string[]): void {
        highlightedCardIds.value = new Set(cardIds.filter((cardId) => cardsById.value.has(cardId)));
    }

    function toggleHighlight(cardId: string): void {
        const cardIds = new Set(highlightedCardIds.value);

        if (!cardIds.delete(cardId)) {
            cardIds.add(cardId);
        }

        highlightedCardIds.value = cardIds;
    }

    /** Adds every card that has a line to a highlighted card. */
    function highlightConnectedCards(): void {
        const connectedCardIds = lines.value
            .filter((line) => highlightedCardIds.value.has(line.keyCardId) || highlightedCardIds.value.has(line.referencedCardId))
            .flatMap((line) => [line.keyCardId, line.referencedCardId]);

        highlight([...highlightedCardIds.value, ...connectedCardIds]);
    }

    function saveHighlight(name: string): void {
        layout.value.highlights.push({ id: createId('highlight'), name, cardIds: [...highlightedCardIds.value] });
    }

    function removeSavedHighlight(savedHighlight: SavedHighlight): void {
        layout.value.highlights = layout.value.highlights.filter((otherHighlight) => otherHighlight.id !== savedHighlight.id);
    }

    function leaveGroup(cardIds: string[]): void {
        for (const group of layout.value.groups) {
            group.cardIds = group.cardIds.filter((cardId) => !cardIds.includes(cardId));
        }

        layout.value.groups = layout.value.groups.filter((group) => group.cardIds.length > 0);
    }

    function joinGroup(cardId: string, group: TableGroup): void {
        if (!group.cardIds.includes(cardId)) {
            leaveGroup([cardId]);
            group.cardIds.push(cardId);
        }
    }

    async function createGroup(name: string, cardIds: string[]): Promise<void> {
        leaveGroup(cardIds);

        layout.value.groups.push({
            id: createId('group'),
            name,
            colorName: leastUsedGroupColor(),
            isCollapsed: false,
            cardIds,
        });

        await arrange();
    }

    function leastUsedGroupColor(): GroupColorName {
        const numberOfUses = (colorName: GroupColorName): number => layout.value.groups
            .filter((group) => group.colorName === colorName).length;

        return [...groupColorNames].sort((firstColor, secondColor) => numberOfUses(firstColor) - numberOfUses(secondColor))[0] ?? 'blue';
    }

    function removeGroup(group: TableGroup): void {
        layout.value.groups = layout.value.groups.filter((otherGroup) => otherGroup.id !== group.id);
    }

    return {
        arrange,
        cards,
        cardsById,
        createGroup,
        defaultConnectionName,
        drafts,
        highlight,
        highlightConnectedCards,
        highlightedCardIds,
        isScanning,
        joinGroup,
        layout,
        layoutError,
        leaveGroup,
        lines,
        moveCards,
        openedCard,
        openedCardId,
        problems,
        removeGroup,
        removeSavedHighlight,
        saveHighlight,
        saveStatus,
        scan,
        scanError,
        start,
        toggleHighlight,
        useDrafts,
    };
}

export type ProjectMap = ReturnType<typeof useProjectMap>;
