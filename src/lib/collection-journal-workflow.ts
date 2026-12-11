import type { CollectionEntryStatus, CollectionEntryType, CollectionJournalEntry, CreateCollectionJournalInput, RoleCode, User } from "./api/types";

const crossBranchRoles: RoleCode[] = ["SUPER_ADMIN", "SUB_ADMIN", "AUDITOR"];
const branchJournalRoles: RoleCode[] = ["CREDIT_OFFICER", "BRANCH_MANAGER", "FINANCE_OFFICER"];
const hasRole = (user: User, ...roles: RoleCode[]) => user.roles.some((role) => roles.includes(role));

export const collectionEntryLabels: Record<CollectionEntryType, string> = {
  SAVINGS: "Savings collection",
  LOAN_REPAYMENT: "Loan repayment",
  ADJUSTMENT: "Adjustment",
  MONITORING_CASH: "Monitoring cash",
};

export function canCreateCollectionEntry(user: User): boolean {
  return hasRole(user, "CREDIT_OFFICER") && Boolean(user.branch?.id);
}

export function canReviewCollectionEntry(user: User, entry: CollectionJournalEntry): boolean {
  if (!hasRole(user, "BRANCH_MANAGER", "SUPER_ADMIN", "SUB_ADMIN")) return false;
  if (hasRole(user, "SUPER_ADMIN", "SUB_ADMIN")) return true;
  return user.branch?.id === entry.branchId;
}

export function canViewAllCollectionBranches(user: User): boolean {
  return user.roles.some((role) => crossBranchRoles.includes(role));
}

export function canViewCollectionJournal(user: User): boolean {
  return canViewAllCollectionBranches(user) || (hasRole(user, ...branchJournalRoles) && Boolean(user.branch?.id));
}

export function canViewCollectionBranch(user: User, branchId: number): boolean {
  if (canViewAllCollectionBranches(user)) return true;
  return hasRole(user, ...branchJournalRoles) && user.branch?.id === branchId;
}

export function validateCollectionEntry(input: Partial<CreateCollectionJournalInput>): string | null {
  if (!input.collectionDate || !/^\d{4}-\d{2}-\d{2}$/.test(input.collectionDate)) return "Choose a valid collection date.";
  const parsedDate = new Date(`${input.collectionDate}T00:00:00.000Z`);
  if (Number.isNaN(parsedDate.getTime()) || parsedDate.toISOString().slice(0, 10) !== input.collectionDate) return "Choose a valid collection date.";
  if (input.collectionDate > new Date().toISOString().slice(0, 10)) return "Collection date cannot be in the future.";
  if (!input.type || !Object.hasOwn(collectionEntryLabels, input.type)) return "Choose a journal entry type.";
  if (!Number.isFinite(input.amount) || Number(input.amount) <= 0) return "Amount must be greater than ₦0.";
  if ((input.type === "SAVINGS" || input.type === "LOAN_REPAYMENT") && !input.memberId) return "Select a member for savings and loan repayment entries.";
  if (Array.from((input.description ?? "").trim()).length < 5 || Array.from((input.description ?? "").trim()).length > 1000) return "Description must contain 5 to 1,000 characters.";
  if (Array.from((input.reference ?? "").trim()).length > 120) return "Reference must be 120 characters or fewer.";
  return null;
}

export function reviewCollectionEntryError(user: User, entry: CollectionJournalEntry): string | null {
  if (entry.status !== "SUBMITTED") return "Only submitted entries can be reviewed.";
  if (!canReviewCollectionEntry(user, entry)) return "A branch manager or administrator must review this entry.";
  if (entry.createdBy === user.id) return "You cannot verify or reject an entry you submitted.";
  return null;
}

export function validateCollectionRejection(reason?: string): string | null {
  const length = Array.from((reason ?? "").trim()).length;
  return length < 15 || length > 1000 ? "Rejection reason must contain 15 to 1,000 characters." : null;
}

export function verifiedCollectionTotals(entries: CollectionJournalEntry[]): { collections: number; monitoringCash: number } {
  return entries.filter((entry) => entry.status === "VERIFIED").reduce((totals, entry) => {
    if (entry.type === "SAVINGS" || entry.type === "LOAN_REPAYMENT") totals.collections += entry.amount;
    if (entry.type === "MONITORING_CASH") totals.monitoringCash += entry.amount;
    return totals;
  }, { collections: 0, monitoringCash: 0 });
}

export function verifiedRegisterReturns(entries: CollectionJournalEntry[], branchId: number, date: string): { collections: number; monitoringCash: number } {
  return verifiedCollectionTotals(entries.filter((entry) => entry.branchId === branchId && entry.collectionDate === date));
}

export function entryCanContribute(status: CollectionEntryStatus, type: CollectionEntryType): boolean {
  return status === "VERIFIED" && (type === "SAVINGS" || type === "LOAN_REPAYMENT" || type === "MONITORING_CASH");
}