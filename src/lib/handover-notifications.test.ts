import { describe, expect, it } from "vitest";
import { dueHandoverReminderDays } from "./handover-notifications";
import type { BranchHandover } from "./api/types";

const makeHandover = (overrides: Partial<BranchHandover> = {}): BranchHandover => ({
  id: 1,
  branchId: 10,
  outgoingUserId: 2,
  incomingUserId: 3,
  status: "PENDING_INCOMING",
  outgoingSignedAt: "2026-11-10T09:00:00.000Z",
  ...overrides,
});

describe("handover reminder timing", () => {
  const start = new Date("2026-11-10T09:00:00.000Z");

  it("becomes due after one full day", () => {
    expect(dueHandoverReminderDays(makeHandover(), new Date(start.getTime() + 24 * 60 * 60 * 1000))).toEqual([1]);
  });

  it("keeps the day-one reminder due and adds day three at three days", () => {
    expect(dueHandoverReminderDays(makeHandover(), new Date(start.getTime() + 3 * 24 * 60 * 60 * 1000))).toEqual([1, 3]);
  });

  it("escalates at five days", () => {
    expect(dueHandoverReminderDays(makeHandover(), new Date(start.getTime() + 5 * 24 * 60 * 60 * 1000))).toEqual([1, 3, 5]);
  });

  it("does not remind after acceptance, completion, or dispute", () => {
    for (const status of ["PENDING_APPROVAL", "COMPLETED", "DISPUTED"] as const) {
      expect(dueHandoverReminderDays(makeHandover({ status }), new Date(start.getTime() + 10 * 24 * 60 * 60 * 1000))).toEqual([]);
    }
  });
});