import { useMutation, useQueryClient, useSuspenseQuery } from "@tanstack/react-query";
import { Check, ClipboardList, Clock3, FilePlus2, History, ShieldAlert, X } from "lucide-react";
import { FormEvent, type ReactNode, useMemo, useState } from "react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { useAuth } from "@/lib/auth";
import { createCollectionJournalEntry, listBranches, listCollectionJournal, listMembers, rejectCollectionJournalEntry, verifyCollectionJournalEntry } from "@/lib/api/client";
import { canCreateCollectionEntry, canReviewCollectionEntry, canViewAllCollectionBranches, canViewCollectionJournal, collectionEntryLabels, reviewCollectionEntryError, validateCollectionEntry, validateCollectionRejection, verifiedCollectionTotals } from "@/lib/collection-journal-workflow";
import type { CollectionEntryStatus, CollectionEntryType, CollectionJournalEntry, CreateCollectionJournalInput, User } from "@/lib/api/types";

const money = new Intl.NumberFormat("en-NG", { style: "currency", currency: "NGN", maximumFractionDigits: 0 });
const today = () => new Date().toISOString().slice(0, 10);
const title = (value: string) => value.replaceAll("_", " ").toLowerCase().replace(/(^|\s)\S/g, (letter) => letter.toUpperCase());
const statusClass: Record<CollectionEntryStatus, string> = {
  SUBMITTED: "border-chart-4/30 bg-chart-4/10 text-chart-4",
  VERIFIED: "border-primary/25 bg-primary/5 text-primary",
  REJECTED: "border-destructive/25 bg-destructive/5 text-destructive",
};

function PageHeader({ action }: { action?: ReactNode }) {
  return <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><p className="text-xs font-bold uppercase tracking-[0.18em] text-primary">Branch cash returns</p><h1 className="mt-2 font-serif text-4xl font-semibold">Officer daily collection journal</h1><p className="mt-2 max-w-2xl text-sm text-muted-foreground">Record savings, loan repayments, adjustments, and monitoring cash. Only verified returns update the daily register.</p></div>{action}</div>;
}

function TableShell({ children }: { children: ReactNode }) {
  return <div className="overflow-hidden border border-border bg-card"><div className="overflow-x-auto">{children}</div></div>;
}

function EntryStatus({ status }: { status: CollectionEntryStatus }) {
  return <Badge variant="outline" className={statusClass[status]}>{title(status)}</Badge>;
}

function dateTime(value?: string) {
  if (!value) return "—";
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime()) ? value : parsed.toLocaleString();
}

export function CollectionJournalPage() {
  const { user } = useAuth();
  const me = user as User;
  const queryClient = useQueryClient();
  const canView = canViewCollectionJournal(me);
  const canChooseBranch = canViewAllCollectionBranches(me);
  const [date, setDate] = useState(today);
  const [branchId, setBranchId] = useState<number | undefined>(me.branch?.id);
  const [statusFilter, setStatusFilter] = useState<CollectionEntryStatus | "ALL">("ALL");
  const [typeFilter, setTypeFilter] = useState<CollectionEntryType | "ALL">("ALL");
  const [showForm, setShowForm] = useState(false);
  const [notice, setNotice] = useState("");
  const [reviewTarget, setReviewTarget] = useState<{ entry: CollectionJournalEntry; action: "verify" | "reject" } | null>(null);
  const [historyEntry, setHistoryEntry] = useState<CollectionJournalEntry | null>(null);

  const { data: branches } = useSuspenseQuery({ queryKey: ["branches", "collection-journal", me.id], queryFn: () => canChooseBranch ? listBranches() : Promise.resolve(me.branch ? [me.branch] : []) });
  const { data: members } = useSuspenseQuery({ queryKey: ["members", "collection-journal", me.id], queryFn: () => canCreateCollectionEntry(me) ? listMembers(me) : Promise.resolve([]) });
  const { data: entries } = useSuspenseQuery({
    queryKey: ["collection-journal", me.id, branchId ?? null, date],
    queryFn: () => canView ? listCollectionJournal(me, { date, ...(branchId === undefined ? {} : { branchId }) }) : Promise.resolve([]),
  });

  const filteredEntries = useMemo(() => entries.filter((entry) => (statusFilter === "ALL" || entry.status === statusFilter) && (typeFilter === "ALL" || entry.type === typeFilter)), [entries, statusFilter, typeFilter]);
  const verifiedTotals = verifiedCollectionTotals(entries);
  const pendingCount = entries.filter((entry) => entry.status === "SUBMITTED").length;
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ["collection-journal"] });
    void queryClient.invalidateQueries({ queryKey: ["daily-registers"] });
  };

  const create = useMutation({
    mutationFn: (input: CreateCollectionJournalInput) => createCollectionJournalEntry(me, input),
    onSuccess: (entry) => { refresh(); setShowForm(false); setNotice(`${collectionEntryLabels[entry.type]} of ${money.format(entry.amount)} submitted for verification.`); },
  });
  const verify = useMutation({
    mutationFn: ({ entry, remarks }: { entry: CollectionJournalEntry; remarks?: string }) => verifyCollectionJournalEntry(me, entry, { remarks }),
    onSuccess: (entry) => { refresh(); setReviewTarget(null); setNotice(`${collectionEntryLabels[entry.type]} verified. Eligible returns are now reflected in the daily register.`); },
  });
  const reject = useMutation({
    mutationFn: ({ entry, reason }: { entry: CollectionJournalEntry; reason: string }) => rejectCollectionJournalEntry(me, entry, reason),
    onSuccess: () => { refresh(); setReviewTarget(null); setNotice("Collection entry rejected. It will not change daily register totals."); },
  });

  const submitEntry = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const memberValue = String(form.get("memberId") ?? "");
    const input: CreateCollectionJournalInput = {
      collectionDate: String(form.get("collectionDate") ?? ""),
      type: String(form.get("type") ?? "SAVINGS") as CollectionEntryType,
      amount: Number(form.get("amount")),
      memberId: memberValue ? Number(memberValue) : null,
      reference: String(form.get("reference") ?? ""),
      description: String(form.get("description") ?? ""),
    };
    const error = validateCollectionEntry(input);
    if (error) { create.reset(); setNotice(error); return; }
    setNotice("");
    create.mutate(input);
  };

  const submitDecision = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!reviewTarget) return;
    const form = new FormData(event.currentTarget);
    if (reviewTarget.action === "verify") {
      verify.mutate({ entry: reviewTarget.entry, remarks: String(form.get("remarks") ?? "") });
      return;
    }
    const reason = String(form.get("reason") ?? "");
    const error = validateCollectionRejection(reason);
    if (error) return;
    reject.mutate({ entry: reviewTarget.entry, reason });
  };

  if (!canView) return <div className="mx-auto max-w-[1440px] border border-destructive/25 bg-destructive/5 p-6 text-sm text-destructive">Your role does not have access to the collection journal.</div>;

  const canSubmit = canCreateCollectionEntry(me);
  const hasDecisionError = verify.error?.message ?? reject.error?.message;

  return <div className="mx-auto max-w-[1440px] space-y-8">
    <PageHeader action={canSubmit ? <Button onClick={() => { setShowForm((open) => !open); create.reset(); setNotice(""); }}><FilePlus2 />{showForm ? "Close entry form" : "New collection entry"}</Button> : undefined} />
    {notice && <p role="status" className="border border-primary/25 bg-primary/5 px-4 py-3 text-sm text-primary">{notice}</p>}
    <div className="grid gap-4 sm:grid-cols-3">
      <div className="border border-border bg-card p-5"><p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Verified collections</p><p className="mt-2 text-2xl font-semibold">{money.format(verifiedTotals.collections)}</p><p className="mt-1 text-xs text-muted-foreground">Savings and loan repayments</p></div>
      <div className="border border-border bg-card p-5"><p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Monitoring cash</p><p className="mt-2 text-2xl font-semibold">{money.format(verifiedTotals.monitoringCash)}</p><p className="mt-1 text-xs text-muted-foreground">Reported separately from collections</p></div>
      <div className="border border-border bg-card p-5"><p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Awaiting review</p><p className="mt-2 text-2xl font-semibold">{pendingCount}</p><p className="mt-1 text-xs text-muted-foreground">Submitted entries for this date</p></div>
    </div>

    {showForm && <form onSubmit={submitEntry} className="space-y-5 border border-border bg-card p-6">
      <div className="flex items-center gap-2"><ClipboardList className="size-5 text-primary" /><h2 className="font-semibold">Record branch return</h2></div>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div className="space-y-2"><Label htmlFor="journal-date">Collection date</Label><Input id="journal-date" name="collectionDate" type="date" max={today()} defaultValue={date} required /></div>
        <div className="space-y-2"><Label htmlFor="journal-type">Entry type</Label><select id="journal-type" name="type" required className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm">{(Object.keys(collectionEntryLabels) as CollectionEntryType[]).map((type) => <option key={type} value={type}>{collectionEntryLabels[type]}</option>)}</select></div>
        <div className="space-y-2"><Label htmlFor="journal-amount">Amount (NGN)</Label><Input id="journal-amount" name="amount" type="number" min="0.01" step="0.01" inputMode="decimal" required placeholder="5000" /></div>
        <div className="space-y-2"><Label htmlFor="journal-reference">Receipt / reference</Label><Input id="journal-reference" name="reference" maxLength={120} placeholder="Receipt number" /></div>
        <div className="space-y-2 sm:col-span-2"><Label htmlFor="journal-member">Member</Label><select id="journal-member" name="memberId" defaultValue="" className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">Not applicable</option>{members.map((member) => <option key={member.id} value={member.id}>{member.name} · {member.memberNumber}</option>)}</select><p className="text-xs text-muted-foreground">Required for savings and loan repayment entries.</p></div>
        <div className="space-y-2 sm:col-span-2"><Label htmlFor="journal-description">Description</Label><Input id="journal-description" name="description" minLength={5} maxLength={1000} required placeholder="Daily savings collected at field meeting" /></div>
      </div>
      {create.error && <p role="alert" className="text-sm text-destructive">{create.error.message}</p>}
      <div className="flex gap-3"><Button type="submit" disabled={create.isPending}>{create.isPending ? "Submitting…" : "Submit for verification"}</Button><Button type="button" variant="ghost" onClick={() => setShowForm(false)}>Cancel</Button></div>
    </form>}

    <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
      <div className="space-y-2"><Label htmlFor="journal-filter-date">Collection date</Label><Input id="journal-filter-date" type="date" value={date} onChange={(event) => setDate(event.target.value)} className="w-48" /></div>
      {canChooseBranch && <div className="space-y-2"><Label htmlFor="journal-filter-branch">Branch</Label><select id="journal-filter-branch" value={branchId ?? ""} onChange={(event) => setBranchId(event.target.value ? Number(event.target.value) : undefined)} className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm sm:w-56"><option value="">All branches</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></div>}
      <div className="space-y-2"><Label htmlFor="journal-filter-status">Status</Label><select id="journal-filter-status" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value as CollectionEntryStatus | "ALL")} className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm sm:w-44"><option value="ALL">All statuses</option><option value="SUBMITTED">Submitted</option><option value="VERIFIED">Verified</option><option value="REJECTED">Rejected</option></select></div>
      <div className="space-y-2"><Label htmlFor="journal-filter-type">Entry type</Label><select id="journal-filter-type" value={typeFilter} onChange={(event) => setTypeFilter(event.target.value as CollectionEntryType | "ALL")} className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm sm:w-56"><option value="ALL">All entry types</option>{(Object.keys(collectionEntryLabels) as CollectionEntryType[]).map((type) => <option key={type} value={type}>{collectionEntryLabels[type]}</option>)}</select></div>
      <Badge variant="outline" className="h-9 w-fit px-3">{filteredEntries.length} entries</Badge>
    </div>

    <TableShell><table className="w-full min-w-[980px] text-left text-sm">
      <thead className="bg-muted/40 text-[10px] uppercase tracking-wider text-muted-foreground"><tr><th className="px-5 py-3">Branch / date</th><th className="px-5 py-3">Entry</th><th className="px-5 py-3">Member / reference</th><th className="px-5 py-3">Amount</th><th className="px-5 py-3">Submitted by</th><th className="px-5 py-3">Status</th><th className="px-5 py-3 text-right">Actions</th></tr></thead>
      <tbody className="divide-y divide-border">{filteredEntries.map((entry) => {
        const reviewError = reviewCollectionEntryError(me, entry);
        const canReview = entry.status === "SUBMITTED" && canReviewCollectionEntry(me, entry);
        return <tr key={entry.id}>
          <td className="px-5 py-4"><p className="font-semibold">{entry.branchName}</p><p className="mt-1 font-mono text-xs text-muted-foreground">{entry.collectionDate}</p></td>
          <td className="px-5 py-4"><p className="font-medium">{collectionEntryLabels[entry.type]}</p><p className="mt-1 max-w-xs truncate text-xs text-muted-foreground" title={entry.description}>{entry.description}</p></td>
          <td className="px-5 py-4"><p>{entry.memberName ?? "—"}</p><p className="mt-1 font-mono text-xs text-muted-foreground">{entry.memberUmid ?? entry.reference ?? "No reference"}</p></td>
          <td className="px-5 py-4 font-semibold">{money.format(entry.amount)}</td>
          <td className="px-5 py-4"><p>{entry.creatorName}</p><p className="mt-1 text-xs text-muted-foreground">{dateTime(entry.submittedAt)}</p></td>
          <td className="px-5 py-4"><EntryStatus status={entry.status} />{entry.verifierName && <p className="mt-1 text-xs text-muted-foreground">By {entry.verifierName}</p>}</td>
          <td className="px-5 py-4"><div className="flex justify-end gap-1">
            <Button size="icon" variant="ghost" aria-label={`View history for ${entry.reference ?? `entry ${entry.id}`}`} title="View audit history" onClick={() => setHistoryEntry(entry)}><History className="size-4" /></Button>
            {canReview && <><Button size="sm" variant="outline" onClick={() => setReviewTarget({ entry, action: "verify" })}><Check className="size-4" />Verify</Button><Button size="sm" variant="ghost" className="text-destructive" onClick={() => setReviewTarget({ entry, action: "reject" })}><X className="size-4" />Reject</Button></>}
            {entry.status === "SUBMITTED" && entry.createdBy === me.id && <span className="flex items-center gap-1 px-2 text-xs text-muted-foreground" title="Makers cannot review their own entries"><ShieldAlert className="size-3" />Self-review blocked</span>}
            {entry.status === "SUBMITTED" && !canReview && entry.createdBy !== me.id && reviewError && <span className="px-2 text-xs text-muted-foreground">Awaiting branch manager</span>}
          </div></td>
        </tr>;
      })}</tbody>
    </table>{filteredEntries.length === 0 && <div className="px-6 py-12 text-center text-sm text-muted-foreground">No journal entries match these filters.</div>}</TableShell>

    <Dialog open={Boolean(reviewTarget)} onOpenChange={(open) => { if (!open) setReviewTarget(null); }}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader><DialogTitle className="font-serif text-2xl">{reviewTarget?.action === "verify" ? "Verify collection entry" : "Reject collection entry"}</DialogTitle><DialogDescription>{reviewTarget ? `${collectionEntryLabels[reviewTarget.entry.type]} · ${money.format(reviewTarget.entry.amount)} · ${reviewTarget.entry.branchName} · ${reviewTarget.entry.collectionDate}` : "Review entry"}</DialogDescription></DialogHeader>
        {reviewTarget && <form onSubmit={submitDecision} className="space-y-5">
          {reviewTarget.action === "verify" ? <div className="space-y-2"><Label htmlFor="journal-remarks">Optional remarks</Label><Textarea id="journal-remarks" name="remarks" rows={3} maxLength={1000} placeholder="Add a review note" /></div> : <RejectReasonField key={reviewTarget.entry.id} />}
          {hasDecisionError && <p role="alert" className="text-sm text-destructive">{hasDecisionError}</p>}
          <div className="flex gap-3"><Button type="submit" variant={reviewTarget.action === "reject" ? "destructive" : "default"} disabled={verify.isPending || reject.isPending}>{verify.isPending || reject.isPending ? "Saving…" : reviewTarget.action === "verify" ? "Verify entry" : "Reject entry"}</Button><Button type="button" variant="ghost" onClick={() => setReviewTarget(null)}>Cancel</Button></div>
        </form>}
      </DialogContent>
    </Dialog>

    <Dialog open={Boolean(historyEntry)} onOpenChange={(open) => { if (!open) setHistoryEntry(null); }}>
      <DialogContent className="sm:max-w-xl">
        <DialogHeader><DialogTitle className="font-serif text-2xl">Entry history</DialogTitle><DialogDescription>{historyEntry ? `${historyEntry.branchName} · ${historyEntry.reference ?? `Entry ${historyEntry.id}`}` : "Journal audit history"}</DialogDescription></DialogHeader>
        {historyEntry && <div className="max-h-[55vh] space-y-4 overflow-y-auto">
          <div className="grid gap-3 border-b border-border pb-4 text-sm sm:grid-cols-2"><div><p className="text-xs uppercase text-muted-foreground">Entry type</p><p className="mt-1 font-medium">{collectionEntryLabels[historyEntry.type]}</p></div><div><p className="text-xs uppercase text-muted-foreground">Amount</p><p className="mt-1 font-medium">{money.format(historyEntry.amount)}</p></div><div><p className="text-xs uppercase text-muted-foreground">Description</p><p className="mt-1">{historyEntry.description}</p></div><div><p className="text-xs uppercase text-muted-foreground">Decision note</p><p className="mt-1">{historyEntry.decisionReason || "—"}</p></div></div>
          <ol className="space-y-4">{historyEntry.auditTrail.map((event) => <li key={event.id} className="flex gap-3"><span className="mt-0.5 flex size-8 shrink-0 items-center justify-center bg-primary/10 text-primary"><Clock3 className="size-4" /></span><div><p className="text-sm font-medium">{event.summary}</p><p className="mt-1 text-xs text-muted-foreground">{event.actorName ?? "System"} · {dateTime(event.at)}</p></div></li>)}</ol>
        </div>}
      </DialogContent>
    </Dialog>
  </div>;
}

function RejectReasonField() {
  const [reason, setReason] = useState("");
  const length = Array.from(reason.trim()).length;
  return <div className="space-y-2"><div className="flex items-center justify-between"><Label htmlFor="journal-rejection-reason">Rejection reason</Label><span className="text-xs text-muted-foreground">{length}/1,000 (min 15)</span></div><Textarea id="journal-rejection-reason" name="reason" required rows={4} maxLength={1000} value={reason} onChange={(event) => setReason(event.target.value)} placeholder="Explain what must be corrected before this return can be accepted." /><p className="text-xs text-muted-foreground">Rejected entries do not change Daily Register totals.</p></div>;
}