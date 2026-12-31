import { onMounted, onUnmounted, ref, watch } from 'vue';
import type { ApprovalRequest } from './aiActivityTypes';
import { requestAiActivity, sendDeclineOfRequest } from './serverRequests';
import type { CodeChanges } from './useCodeChanges';
import type { Drafts } from './useDrafts';
import type { Simulation } from './useSimulation';

const timeBetweenChecksInMilliseconds = 4000;

/** Shows what an AI tool did while the page was open, and what it asks for. */
export function useAiActivity(drafts: Drafts, simulation: Simulation, codeChanges: CodeChanges) {
    const approvalRequest = ref<ApprovalRequest | null>(null);
    const declineError = ref<string | null>(null);

    let isChecking = false;
    let checkTimer: ReturnType<typeof setInterval> | undefined;

    async function check(): Promise<void> {
        if (isChecking || document.hidden) {
            return;
        }

        isChecking = true;

        try {
            const activity = await requestAiActivity();
            approvalRequest.value = activity.approvalRequest;
            await Promise.all([
                drafts.loadWhenChanged(activity.draftsFingerprint),
                simulation.loadWhenChanged(activity.scenariosFingerprint),
            ]);
        } catch {
            // The next check tries again.
        } finally {
            isChecking = false;
        }
    }

    async function lookAtChanges(): Promise<void> {
        await (approvalRequest.value?.kind === 'write-to-code' ? codeChanges.openCode() : codeChanges.openDatabase());
    }

    async function decline(): Promise<void> {
        const declinedRequest = approvalRequest.value;

        if (declinedRequest === null) {
            return;
        }

        declineError.value = null;

        try {
            await sendDeclineOfRequest(declinedRequest.id);
            approvalRequest.value = null;
            codeChanges.close();
        } catch (error) {
            declineError.value = `The request could not be declined. ${error instanceof Error ? error.message : String(error)}`;
        }
    }

    watch(codeChanges.isBusy, (isBusy) => {
        // An approval answers the request.
        if (!isBusy) {
            void check();
        }
    });

    onMounted(() => {
        checkTimer = setInterval(check, timeBetweenChecksInMilliseconds);
        document.addEventListener('visibilitychange', check);
    });

    onUnmounted(() => {
        clearInterval(checkTimer);
        document.removeEventListener('visibilitychange', check);
    });

    return { approvalRequest, check, decline, declineError, lookAtChanges };
}
