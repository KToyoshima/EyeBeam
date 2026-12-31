import { tableCardId } from './buildMap';
import type { RelationshipLine, TableCard } from './mapTypes';
import type { StepResult } from './scenarioTypes';

export type EffectKind = 'added' | 'changed' | 'removed' | 'loaded' | 'left-behind';

/** How many records of a table a step touched, and how. */
export type CardEffects = Partial<Record<EffectKind, number>>;

export interface LineEffect {
    kind: EffectKind;
    numberOfRecords: number;
}

/** What the map shows for one step of a scenario. */
export interface PlaybackFrame {
    id: string;
    effectsByCardId: Map<string, CardEffects>;
    effectsByLineId: Map<string, LineEffect>;
}

export function buildPlaybackFrame(frameId: string, stepResult: StepResult, cards: TableCard[], lines: RelationshipLine[]): PlaybackFrame {
    const effectsByCardId = new Map<string, CardEffects>();
    const effectsByLineId = new Map<string, LineEffect>();

    const addEffect = (cardId: string | undefined, kind: EffectKind, numberOfRecords: number): void => {
        if (cardId === undefined || numberOfRecords === 0) {
            return;
        }

        const effects = effectsByCardId.get(cardId) ?? {};
        effects[kind] = Math.max(effects[kind] ?? 0, numberOfRecords);
        effectsByCardId.set(cardId, effects);
    };

    for (const change of stepResult.tableChanges) {
        const cardId = tableCardId(change.connectionName, change.tableName);

        addEffect(cardId, 'added', change.numberOfRowsAdded);
        addEffect(cardId, 'changed', change.numberOfRowsChanged);
        addEffect(cardId, 'removed', change.numberOfRowsRemoved);
    }

    for (const loadedRecords of stepResult.loadedRecords) {
        const card = cards.find(({ models }) => models.some((model) => model.modelClass === loadedRecords.modelClass));

        addEffect(card?.id, 'loaded', loadedRecords.numberOfRecords);
    }

    for (const leftBehind of stepResult.recordsLeftBehind) {
        const cardId = tableCardId(leftBehind.connectionName, leftBehind.tableName);
        const referencedCardId = tableCardId(leftBehind.connectionName, leftBehind.referencedTableName);
        const line = lines.find((otherLine) => otherLine.keyCardId === cardId
            && otherLine.keyColumnName === leftBehind.keyColumnName
            && otherLine.referencedCardId === referencedCardId);

        addEffect(cardId, 'left-behind', leftBehind.numberOfRows);

        if (line !== undefined) {
            effectsByLineId.set(line.id, { kind: 'left-behind', numberOfRecords: leftBehind.numberOfRows });
        }
    }

    for (const line of lines) {
        const effectsOnKeyCard = effectsByCardId.get(line.keyCardId);

        if (effectsOnKeyCard === undefined || !effectsByCardId.has(line.referencedCardId) || effectsByLineId.has(line.id)) {
            continue;
        }

        const kind = (['removed', 'added', 'loaded', 'changed'] as const).find((otherKind) => effectsOnKeyCard[otherKind] !== undefined);

        if (kind !== undefined) {
            effectsByLineId.set(line.id, { kind, numberOfRecords: effectsOnKeyCard[kind] ?? 0 });
        }
    }

    return { id: frameId, effectsByCardId, effectsByLineId };
}

export function describeEffect(kind: EffectKind, numberOfRecords: number): string {
    return {
        'added': `+${numberOfRecords}`,
        'changed': `${numberOfRecords} changed`,
        'removed': `−${numberOfRecords}`,
        'loaded': `${numberOfRecords} loaded`,
        'left-behind': `${numberOfRecords} left behind`,
    }[kind];
}
