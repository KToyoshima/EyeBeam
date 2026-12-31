import { shortClassName } from './buildMap';
import { createId } from './createId';
import type { Expectation, Scenario, ScenarioStep, StepAction } from './scenarioTypes';
import type { ScannedModel, ScannedRelationship } from './scanTypes';

const typesThatOwnRecords = ['HasOne', 'HasMany', 'MorphOne', 'MorphMany'];
const typesWithPivotTable = ['BelongsToMany', 'MorphToMany'];

/** A simulation makes records of the project's own models, and not of models in packages, such as notifications. */
export function leaveOutPackageModels(models: ScannedModel[]): ScannedModel[] {
    const modelClasses = new Set(models.map((model) => model.modelClass));

    return models.map((model) => ({
        ...model,
        relationships: model.relationships.filter(({ relatedModelClass }) => relatedModelClass === null || modelClasses.has(relatedModelClass)),
    }));
}

export function relationshipsToCreateThrough(model: ScannedModel | undefined): ScannedRelationship[] {
    return model?.relationships.filter((relationship) => [...typesThatOwnRecords, ...typesWithPivotTable].includes(relationship.type)) ?? [];
}

export function relationshipsToAttach(model: ScannedModel | undefined): ScannedRelationship[] {
    return model?.relationships.filter((relationship) => typesWithPivotTable.includes(relationship.type)) ?? [];
}

/** Every relationship of a model, and those of its related models, such as "orders" and "orders.products". */
export function relationshipPaths(model: ScannedModel | undefined, models: ScannedModel[]): string[] {
    return model?.relationships.flatMap((relationship) => {
        const relatedModel = models.find((otherModel) => otherModel.modelClass === relationship.relatedModelClass);

        return [
            relationship.methodName,
            ...(relatedModel?.relationships ?? []).map((nextRelationship) => `${relationship.methodName}.${nextRelationship.methodName}`),
        ];
    }) ?? [];
}

export function createStep(action: StepAction, model: ScannedModel): ScenarioStep {
    const stepBase = { id: createId('step'), modelClass: model.modelClass, expectations: [] };

    switch (action) {
        case 'create':
            return { ...stepBase, action, count: 1, relatedRecords: [] };
        case 'attach':
            return { ...stepBase, action, relationshipName: relationshipsToAttach(model)[0]?.methodName ?? '', count: 1 };
        case 'load':
            return { ...stepBase, action, relationshipPaths: model.relationships.slice(0, 1).map((relationship) => relationship.methodName) };
        case 'delete':
            return { ...stepBase, action, howMany: 'first' };
    }
}

/** Turns "orderLines" and "OrderLine" into "order lines" and "order line". */
export function toWords(codeName: string): string {
    return codeName.replace(/([a-z\d])([A-Z])/g, '$1 $2').replaceAll('_', ' ').toLowerCase();
}

export function describeStep(step: ScenarioStep): string {
    const modelName = shortClassName(step.modelClass);

    switch (step.action) {
        case 'create': {
            const relatedRecords = step.relatedRecords.map(({ relationshipName, count }) => `${count} ${toWords(relationshipName)}`);
            const owner = step.count === 1 || relatedRecords.length === 0 ? '' : ', each';

            return `Create ${step.count} ${modelName}${relatedRecords.length === 0 ? '' : `${owner} with ${joinWithAnd(relatedRecords)}`}`;
        }
        case 'attach':
            return `Attach ${step.count} ${toWords(step.relationshipName)} to every ${modelName}`;
        case 'load':
            return `Load every ${modelName}${step.relationshipPaths.length === 0 ? '' : ` with ${joinWithAnd(step.relationshipPaths)}`}`;
        case 'delete':
            return `Delete ${step.howMany === 'first' ? 'the first' : 'every'} ${modelName}`;
    }
}

export function describeExpectation(expectation: Expectation): string {
    switch (expectation.kind) {
        case 'row-count':
            return `${expectation.tableName} has ${expectation.count} ${expectation.count === 1 ? 'row' : 'rows'}`;
        case 'related-count':
            return `Every ${shortClassName(expectation.modelClass)} has ${expectation.count} in ${expectation.relationshipName}`;
        case 'no-records-left-behind':
            return 'No records are left behind';
        case 'is-refused':
            return 'The database refuses this step';
    }
}

function joinWithAnd(texts: string[]): string {
    return texts.length < 2 ? texts.join('') : `${texts.slice(0, -1).join(', ')} and ${texts.at(-1)}`;
}

/**
 * A first scenario that works in any project: it creates a record of the model
 * that owns the most others, uses it, and checks what is left after deleting it.
 */
export function suggestScenario(models: ScannedModel[]): Scenario | null {
    const ownedRelationships = (model: ScannedModel): ScannedRelationship[] => model.relationships
        .filter((relationship) => typesThatOwnRecords.includes(relationship.type) && relationship.relatedModelClass !== model.modelClass)
        .slice(0, 5);

    const mainModel = [...models].sort((firstModel, secondModel) => ownedRelationships(secondModel).length - ownedRelationships(firstModel).length)[0];

    if (mainModel === undefined || ownedRelationships(mainModel).length === 0) {
        return null;
    }

    const relationships = ownedRelationships(mainModel);
    const attachSteps = relationships.flatMap((relationship): ScenarioStep[] => {
        const relatedModel = models.find((model) => model.modelClass === relationship.relatedModelClass);
        const pivotRelationship = relationshipsToAttach(relatedModel)[0];

        return relatedModel === undefined || pivotRelationship === undefined ? [] : [{
            id: createId('step'),
            action: 'attach',
            modelClass: relatedModel.modelClass,
            relationshipName: pivotRelationship.methodName,
            count: 2,
            expectations: [],
        }];
    }).slice(0, 1);

    return {
        id: createId('scenario'),
        name: `Delete one ${toWords(shortClassName(mainModel.modelClass))}`,
        steps: [
            {
                id: createId('step'),
                action: 'create',
                modelClass: mainModel.modelClass,
                count: 1,
                relatedRecords: relationships.map((relationship) => ({
                    relationshipName: relationship.methodName,
                    count: relationship.type.endsWith('One') ? 1 : 3,
                })),
                expectations: [],
            },
            ...attachSteps,
            {
                id: createId('step'),
                action: 'load',
                modelClass: mainModel.modelClass,
                relationshipPaths: relationships.map((relationship) => relationship.methodName),
                expectations: [],
            },
            {
                id: createId('step'),
                action: 'delete',
                modelClass: mainModel.modelClass,
                howMany: 'first',
                expectations: [{ kind: 'no-records-left-behind' }],
            },
        ],
    };
}
