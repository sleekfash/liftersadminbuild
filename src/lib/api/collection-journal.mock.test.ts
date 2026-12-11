import { describe, expect, it } from "vitest";
import { mockGetDailyRegisters, mockListCollectionJournal, mockLogin, mockRejectCollectionJournalEntry, mockSubmitCollectionJournalEntry, mockVerifyCollectionJournalEntry } from "./mock";

const today = () => new Date().toISOString().slice(0, 10);

describe("collection journal mock integration", () => {
  it("keeps submitted and rejected returns out of the register until verified", async () => {
    const officer = (await mockLogin("officer.sango@example.com", "password")).user;
    const manager = (await mockLogin("manager.sango@example.com", "password")).user;
    const [before] = await mockGetDailyRegisters(officer, 4, today());
    if (!before) throw new Error("Expected the Sango sample register.");

    const pending = await mockSubmitCollectionJournalEntry(officer, { collectionDate: today(), type: "SAVINGS", amount: 5_000, memberId: 7, reference: "TEST-SAV-1", description: "Mock integration savings" });
    const [afterSubmit] = await mockGetDailyRegisters(officer, 4, today());
    expect(pending.status).toBe("SUBMITTED");
    expect(afterSubmit?.totalCollections).toBe(before.totalCollections);

    await mockVerifyCollectionJournalEntry(manager, pending.id, "Receipt and amount checked.");
    const [afterVerify] = await mockGetDailyRegisters(officer, 4, today());
    expect(afterVerify?.totalCollections).toBe(before.totalCollections + 5_000);

    const rejected = await mockSubmitCollectionJournalEntry(officer, { collectionDate: today(), type: "LOAN_REPAYMENT", amount: 3_000, memberId: 7, reference: "TEST-LOAN-1", description: "Mock integration loan" });
    await mockRejectCollectionJournalEntry(manager, rejected.id, "The repayment receipt does not match the recorded amount.");
    const [afterReject] = await mockGetDailyRegisters(officer, 4, today());
    expect(afterReject?.totalCollections).toBe(before.totalCollections + 5_000);
  });

  it("keeps monitoring cash separate, excludes adjustments, and enforces branch filters", async () => {
    const officer = (await mockLogin("officer.sango@example.com", "password")).user;
    const manager = (await mockLogin("manager.sango@example.com", "password")).user;
    const [before] = await mockGetDailyRegisters(officer, 4, today());
    if (!before) throw new Error("Expected the Sango sample register.");

    const adjustment = await mockSubmitCollectionJournalEntry(officer, { collectionDate: today(), type: "ADJUSTMENT", amount: 4_000, description: "Audit-only cash adjustment" });
    await mockVerifyCollectionJournalEntry(manager, adjustment.id);
    const monitoring = await mockSubmitCollectionJournalEntry(officer, { collectionDate: today(), type: "MONITORING_CASH", amount: 1_200, description: "Monitoring cash held separately" });
    await mockVerifyCollectionJournalEntry(manager, monitoring.id);
    const [after] = await mockGetDailyRegisters(officer, 4, today());
    expect(after?.totalCollections).toBe(before.totalCollections);
    expect(after?.monitoringCash).toBe(before.monitoringCash + 1_200);
    await expect(mockListCollectionJournal(manager, { branchId: 5 })).rejects.toThrow("own branch");
  });
});