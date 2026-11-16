import type { BranchHandover } from "./api/types";

export const handoverReminderDays = [1, 3, 5] as const;

export function dueHandoverReminderDays(handover: BranchHandover, now: Date): number[] {
  const decisionStartedAt = handover.status === "PENDING_INCOMING"
    ? handover.outgoingSignedAt
    : handover.status === "PENDING_APPROVAL"
      ? handover.incomingSignedAt
      : null;
  if (!decisionStartedAt) return [];

  const elapsed = now.getTime() - new Date(decisionStartedAt).getTime();
  if (!Number.isFinite(elapsed) || elapsed < 0) return [];
  return handoverReminderDays.filter((day) => elapsed >= day * 24 * 60 * 60 * 1000);
}