import { shortClassName } from './buildMap';
import type { DraftedRelationship, DraftedRelationshipType } from './draftTypes';

/** "OrderLine" becomes "order_line". */
export function toDatabaseName(codeName: string): string {
    return codeName.replace(/([a-z\d])([A-Z])/g, '$1_$2').toLowerCase();
}

function startWithSmallLetter(codeName: string): string {
    return codeName.charAt(0).toLowerCase() + codeName.slice(1);
}

/** Covers the regular English plurals. The person can change every suggestion. */
export function toPlural(word: string): string {
    if (/[^aeiou]y$/i.test(word)) {
        return `${word.slice(0, -1)}ies`;
    }

    return /(s|x|z|ch|sh)$/i.test(word) ? `${word}es` : `${word}s`;
}

export function suggestTableName(modelName: string): string {
    return modelName === '' ? '' : toPlural(toDatabaseName(modelName));
}

type RelationshipNames = Pick<
    DraftedRelationship,
    'relationshipName' | 'inverseName' | 'keyColumnName' | 'pivotTableName' | 'relatedKeyColumnName'
>;

/** Follows the names that Laravel expects by itself. */
export function suggestRelationshipNames(type: DraftedRelationshipType, modelClass: string, relatedModelClass: string): RelationshipNames {
    const modelName = shortClassName(modelClass);
    const relatedModelName = shortClassName(relatedModelClass);
    const one = startWithSmallLetter;
    const many = (name: string): string => toPlural(startWithSmallLetter(name));
    const keyFor = (name: string): string => `${toDatabaseName(name)}_id`;
    const pointsAtItself = modelClass === relatedModelClass;

    if (type === 'BelongsToMany') {
        return {
            relationshipName: pointsAtItself ? `related${toPlural(relatedModelName)}` : many(relatedModelName),
            inverseName: pointsAtItself ? null : many(modelName),
            keyColumnName: keyFor(modelName),
            pivotTableName: [modelName, relatedModelName].map(toDatabaseName).sort().join('_'),
            relatedKeyColumnName: pointsAtItself ? `related_${keyFor(relatedModelName)}` : keyFor(relatedModelName),
        };
    }

    const withoutPivotTable = { pivotTableName: null, relatedKeyColumnName: null };

    if (pointsAtItself) {
        const childName = type === 'HasOne' ? 'child' : 'children';

        return {
            ...withoutPivotTable,
            relationshipName: type === 'BelongsTo' ? 'parent' : childName,
            inverseName: type === 'BelongsTo' ? childName : 'parent',
            keyColumnName: 'parent_id',
        };
    }

    return type === 'BelongsTo'
        ? { ...withoutPivotTable, relationshipName: one(relatedModelName), inverseName: many(modelName), keyColumnName: keyFor(relatedModelName) }
        : {
            ...withoutPivotTable,
            relationshipName: type === 'HasOne' ? one(relatedModelName) : many(relatedModelName),
            inverseName: one(modelName),
            keyColumnName: keyFor(modelName),
        };
}
