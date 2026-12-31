import { computed, ref } from 'vue';
import { describeRelationshipType, shortClassName } from './buildMap';
import { createId } from './createId';
import type { DraftProblem, DraftedField, DraftedRelationship, DraftedRelationshipType, EditedDraft, ProjectDrafts } from './draftTypes';
import type { TableCard } from './mapTypes';
import { ChangedSomewhereElse, requestSavedDrafts, sendDrafts } from './serverRequests';
import { suggestRelationshipNames } from './suggestNames';
import type { ProjectMap } from './useProjectMap';

function describeError(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
}

/** Copies plain data, so that changes in a form do not reach the map before they are saved. */
function copy<Content>(content: Content): Content {
    return JSON.parse(JSON.stringify(content)) as Content;
}

export function createField(): DraftedField {
    return { id: createId('field'), name: '', type: 'string', canBeEmpty: false, isUnique: false, defaultValue: null };
}

/** Holds the drafts of the project, and the one that is being edited. */
export function useDrafts(projectMap: ProjectMap, whenDraftIsSaved: () => Promise<void>) {
    const { cards, drafts } = projectMap;
    const problems = ref<DraftProblem[]>([]);
    const editedDraft = ref<EditedDraft | null>(null);
    const isSaving = ref(false);
    const loadError = ref<string | null>(null);
    const saveError = ref<string | null>(null);

    let knownFingerprint = '';

    const models = computed(() => cards.value.flatMap((card) => card.models)
        .sort((firstModel, secondModel) => shortClassName(firstModel.modelClass).localeCompare(shortClassName(secondModel.modelClass))));

    const allDrafts = computed<EditedDraft[]>(() => [
        ...drafts.value.models.map((draft): EditedDraft => ({ kind: 'model', draft })),
        ...drafts.value.tableChanges.map((draft): EditedDraft => ({ kind: 'table-change', draft })),
        ...drafts.value.relationships.map((draft): EditedDraft => ({ kind: 'relationship', draft })),
    ]);

    const problemsOfEditedDraft = computed(() => problems.value.filter((problem) => problem.draftId === editedDraft.value?.draft.id));
    const isEditedDraftSaved = computed(() => allDrafts.value.some(({ draft }) => draft.id === editedDraft.value?.draft.id));

    async function load(): Promise<void> {
        try {
            const savedDrafts = await requestSavedDrafts();
            problems.value = savedDrafts.problems;
            knownFingerprint = savedDrafts.fingerprint;
            loadError.value = null;
            projectMap.useDrafts(savedDrafts.drafts);
        } catch (error) {
            loadError.value = `Your drafts could not be read, so they cannot be changed. ${describeError(error)}`;
        }
    }

    /** Runs when the page hears about the saved drafts. */
    async function loadWhenChanged(savedFingerprint: string): Promise<void> {
        if (isSaving.value || savedFingerprint === knownFingerprint) {
            return;
        }

        const findSavedVersion = (): string => JSON.stringify(allDrafts.value.find(({ draft }) => draft.id === editedDraft.value?.draft.id)?.draft);
        const previousVersion = findSavedVersion();
        await load();

        if (editedDraft.value !== null && findSavedVersion() !== previousVersion) {
            saveError.value = 'This draft was changed somewhere else while you had it open. Close it to see the new version. Saving replaces that version with yours.';
        }
    }

    function edit(draftToEdit: EditedDraft): void {
        saveError.value = null;
        editedDraft.value = copy(draftToEdit);
    }

    function stopEditing(): void {
        editedDraft.value = null;
    }

    /** New models go where most models of the project are. */
    function findUsualNamespace(): string {
        const numberOfModelsByNamespace = new Map<string, number>();

        for (const { modelClass } of models.value) {
            const namespace = modelClass.split('\\').slice(0, -1).join('\\');
            numberOfModelsByNamespace.set(namespace, (numberOfModelsByNamespace.get(namespace) ?? 0) + 1);
        }

        return [...numberOfModelsByNamespace].sort(([, firstCount], [, secondCount]) => secondCount - firstCount)[0]?.[0] || 'App\\Models';
    }

    function startModel(): void {
        edit({
            kind: 'model',
            draft: {
                id: createId('model'),
                modelClass: `${findUsualNamespace()}\\`,
                connectionName: projectMap.defaultConnectionName.value,
                tableName: '',
                fields: [{ ...createField(), name: 'name' }],
            },
        });
    }

    /** Opens the draft that already adds fields to this table, if there is one. */
    function startFields(card: TableCard): void {
        const draftedModel = drafts.value.models.find((model) => model.connectionName === card.connectionName && model.tableName === card.title);

        if (draftedModel !== undefined) {
            edit({ kind: 'model', draft: { ...draftedModel, fields: [...draftedModel.fields, createField()] } });

            return;
        }

        const tableChange = drafts.value.tableChanges.find((change) => change.connectionName === card.connectionName && change.tableName === card.title)
            ?? { id: createId('fields'), connectionName: card.connectionName, tableName: card.title, fields: [] };

        edit({ kind: 'table-change', draft: { ...tableChange, fields: [...tableChange.fields, createField()] } });
    }

    function suggestRelationship(type: DraftedRelationshipType, modelClass: string, relatedModelClass: string): Omit<DraftedRelationship, 'id'> {
        const modelClassWithKey = type === 'BelongsTo' ? modelClass : relatedModelClass;
        const keyTableIsNew = drafts.value.models.some((model) => model.modelClass === modelClassWithKey);
        const usesPivotTable = type === 'BelongsToMany';

        return {
            type,
            modelClass,
            relatedModelClass,
            ...suggestRelationshipNames(type, modelClass, relatedModelClass),
            // Rows that a table already has cannot have a key yet.
            keyCanBeEmpty: !usesPivotTable && (!keyTableIsNew || modelClass === relatedModelClass),
            whenDeleted: usesPivotTable ? 'cascade' : 'restrict',
        };
    }

    function startRelationship(modelClass: string, relatedModelClass: string | undefined = undefined): void {
        const chosenRelatedModelClass = relatedModelClass
            ?? models.value.find((model) => model.modelClass !== modelClass)?.modelClass
            ?? modelClass;

        edit({
            kind: 'relationship',
            draft: { id: createId('relationship'), ...suggestRelationship('HasMany', modelClass, chosenRelatedModelClass) },
        });
    }

    function editDraftWithId(draftId: string): void {
        const draftToEdit = allDrafts.value.find(({ draft }) => draft.id === draftId);

        if (draftToEdit !== undefined) {
            edit(draftToEdit);
        }
    }

    async function save(newDrafts: ProjectDrafts): Promise<boolean> {
        if (loadError.value !== null || isSaving.value) {
            return false;
        }

        isSaving.value = true;
        saveError.value = null;

        try {
            const savedDrafts = await sendDrafts(newDrafts, knownFingerprint);
            problems.value = savedDrafts.problems;
            knownFingerprint = savedDrafts.fingerprint;
            projectMap.useDrafts(newDrafts);

            return true;
        } catch (error) {
            saveError.value = describeError(error);

            if (error instanceof ChangedSomewhereElse) {
                await load();
            }

            return false;
        } finally {
            isSaving.value = false;
        }
    }

    function putInList<Draft extends { id: string }>(list: Draft[], changedDraft: Draft): Draft[] {
        return list.some((draft) => draft.id === changedDraft.id)
            ? list.map((draft) => draft.id === changedDraft.id ? changedDraft : draft)
            : [...list, changedDraft];
    }

    /** Closes the form, unless there is something about the draft to look at. */
    async function saveEditedDraft(): Promise<void> {
        if (editedDraft.value === null) {
            return;
        }

        const { kind, draft } = copy(editedDraft.value);
        const newDrafts = copy(drafts.value);

        if (kind === 'model') {
            const previousModelClass = drafts.value.models.find((model) => model.id === draft.id)?.modelClass;
            newDrafts.models = putInList(newDrafts.models, draft);

            // Relationships follow a drafted model when it gets another name.
            for (const relationship of previousModelClass === undefined ? [] : newDrafts.relationships) {
                relationship.modelClass = relationship.modelClass === previousModelClass ? draft.modelClass : relationship.modelClass;
                relationship.relatedModelClass = relationship.relatedModelClass === previousModelClass ? draft.modelClass : relationship.relatedModelClass;
            }
        } else if (kind === 'table-change') {
            newDrafts.tableChanges = putInList(newDrafts.tableChanges, draft).filter((tableChange) => tableChange.fields.length > 0);
        } else {
            newDrafts.relationships = putInList(newDrafts.relationships, draft);
        }

        if (await save(newDrafts) && problemsOfEditedDraft.value.length === 0) {
            stopEditing();
            await whenDraftIsSaved();
        }
    }

    async function discardEditedDraft(): Promise<void> {
        if (editedDraft.value === null) {
            return;
        }

        const { kind, draft } = editedDraft.value;
        const isAnotherDraft = (otherDraft: { id: string }): boolean => otherDraft.id !== draft.id;
        const wasSaved = await save(copy({
            models: drafts.value.models.filter(isAnotherDraft),
            tableChanges: drafts.value.tableChanges.filter(isAnotherDraft),
            // A relationship cannot exist without its models.
            relationships: drafts.value.relationships.filter((relationship) => isAnotherDraft(relationship)
                && !(kind === 'model' && [relationship.modelClass, relationship.relatedModelClass].includes(draft.modelClass))),
        }));

        if (wasSaved) {
            stopEditing();
        }
    }

    function describeDraft(draftToDescribe: EditedDraft): string {
        switch (draftToDescribe.kind) {
            case 'model':
                return `${shortClassName(draftToDescribe.draft.modelClass)} model`;
            case 'table-change': {
                const { fields, tableName } = draftToDescribe.draft;

                return `${tableName}: ${fields.map((field) => field.name).join(', ')}`;
            }
            case 'relationship': {
                const { modelClass, relatedModelClass, type } = draftToDescribe.draft;

                return `${shortClassName(modelClass)} ${describeRelationshipType(type)} ${shortClassName(relatedModelClass)}`;
            }
        }
    }

    return {
        allDrafts,
        describeDraft,
        discardEditedDraft,
        edit,
        editDraftWithId,
        editedDraft,
        isEditedDraftSaved,
        isSaving,
        load,
        loadError,
        loadWhenChanged,
        models,
        problems,
        problemsOfEditedDraft,
        saveEditedDraft,
        saveError,
        startFields,
        startModel,
        startRelationship,
        stopEditing,
        suggestRelationship,
    };
}

export type Drafts = ReturnType<typeof useDrafts>;
