import { describe, expect, it } from "vitest";
import { canCreateCollectionEntry, canReviewCollectionEntry, canViewCollectionBranch, canViewCollectionJournal, reviewCollectionEntryError, validateCollectionEntry, validateCollectionRejection, verifiedCollectionTotals, verifiedRegisterReturns } from "./collection-journal-workflow";
import type { CollectionJournalEntry, User } from "./api/types";

const officer: User = { id: 8, name: "Officer", email: "officer@example.test", roles: ["CREDIT_OFFICER"], branch: { id: 4, name: "Sango", code: "SGO", address: "" } };
const manager: User = { id: 9, name: "Manager", email: "manager@example.test", roles: ["BRANCH_MANAGER"], branch: { id: 4, name: "Sango", code: "SGO", address: "" } };
const entry = (overrides: Partial<CollectionJournalEntry> = {}): CollectionJournalEntry => ({ id: 1, branchId: 4, branchName: "Sango", collectionDate: "2026-11-20", type: "SAVINGS", status: "SUBMITTED", amount: 5000, memberId: 1, memberName: "Grace Adebayo", memberUmid: "LT-24018", reference: "RCPT-1", description: "Daily savings", createdBy: 8, creatorName: "Officer", submittedAt: "2026-11-20T09:00:00Z", auditTrail: [], ...overrides });

describe("collection journal access and validation", () => {
  it("allows a branch Credit Officer to submit entries but not an unassigned officer", () => {
    expect(canCreateCollectionEntry(officer)).toBe(true);
    expect(canCreateCollectionEntry({ ...officer, branch: null })).toBe(false);
  });

  it("keeps journal visibility branch-scoped except for designated cross-branch roles", () => {
    expect(canViewCollectionJournal(officer)).toBe(true);
    expect(canViewCollectionBranch(officer, 5)).toBe(false);
    expect(canViewCollectionBranch({ ...officer, roles: ["AUDITOR"], branch: null }, 5)).toBe(true);
    expect(canViewCollectionJournal({ ...officer, roles: ["AUDITOR"], branch: null })).toBe(true);
  });

  it("allows only a same-branch manager to review branch entries", () => {
    expect(canReviewCollectionEntry(manager, entry())).toBe(true);
    expect(canReviewCollectionEntry({ ...manager, branch: { id: 5, name: "Other", code: "OTH", address: "" } }, entry())).toBe(false);
  });

  it("requires a member for savings and loan repayments, but not monitoring cash", () => {
    expect(validateCollectionEntry({ collectionDate: "2026-11-20", type: "SAVINGS", amount: 100, description: "Daily deposit" })).toContain("Select a member");
    expect(validateCollectionEntry({ collectionDate: "2026-11-20", type: "LOAN_REPAYMENT", amount: 100, memberId: 1, description: "Weekly repayment" })).toBeNull();
    expect(validateCollectionEntry({ collectionDate: "2026-11-20", type: "MONITORING_CASH", amount: 100, description: "Cash held in monitoring" })).toBeNull();
  });

  it("requires a detailed rejection reason", () => {
    expect(validateCollectionRejection("too short")).toContain("15 to 1,000");
    expect(validateCollectionRejection("The member receipt does not match the amount." )).toBeNull();
  });

  it("prevents maker-checker self-review", () => {
    expect(reviewCollectionEntryError({ ...manager, id: 8 }, entry())).toContain("cannot verify or reject");
  });
});

describe("verified register aggregation", () => {
  it("feeds only verified savings and repayment to collections and monitoring to its own total", () => {
    const records = [
      entry({ id: 1, type: "SAVINGS", status: "VERIFIED", amount: 30_000 }),
      entry({ id: 2, type: "LOAN_REPAYMENT", status: "VERIFIED", amount: 20_000 }),
      entry({ id: 3, type: "MONITORING_CASH", status: "VERIFIED", amount: 7_000 }),
      entry({ id: 4, type: "ADJUSTMENT", status: "VERIFIED", amount: 5_000 }),
      entry({ id: 5, type: "SAVINGS", status: "SUBMITTED", amount: 2_000 }),
      entry({ id: 6, type: "SAVINGS", status: "VERIFIED", branchId: 5, amount: 8_000 }),
    ];
    expect(verifiedRegisterReturns(records, 4, "2026-11-20")).toEqual({ collections: 50_000, monitoringCash: 7_000 });
    expect(verifiedCollectionTotals(records)).toEqual({ collections: 58_000, monitoringCash: 7_000 });
  });

  it("rejects collection dates after today", () => {
    const tomorrow = new Date(Date.now() + 86_400_000).toISOString().slice(0, 10);
    expect(validateCollectionEntry({ collectionDate: tomorrow, type: "SAVINGS", amount: 100, memberId: 1, description: "Daily deposit" })).toContain("cannot be in the future");
  });
});