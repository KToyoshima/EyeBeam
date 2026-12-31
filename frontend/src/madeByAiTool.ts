import type { EditedDraft } from './draftTypes';

/** The MCP server gives everything that an AI tool drafts an id that starts like this. */
const startOfAiId = 'ai-';

export function hasAiId({ id }: { id: string }): boolean {
    return id.startsWith(startOfAiId);
}

/** An AI tool can add fields to a draft of the person. */
export function isMadeByAiTool({ kind, draft }: EditedDraft): boolean {
    return hasAiId(draft) || (kind !== 'relationship' && draft.fields.some(hasAiId));
}
