export interface ApprovalRequest {
    id: string;
    kind: 'write-to-code' | 'update-database';
    reason: string;
}

export interface AiActivity {
    draftsFingerprint: string;
    scenariosFingerprint: string;
    approvalRequest: ApprovalRequest | null;
}
