import { useSuspenseQuery } from "@tanstack/react-query";
import { Link } from "@tanstack/react-router";
import { ArrowLeft } from "lucide-react";
import { useMemo, useState } from "react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { useAuth } from "@/lib/auth";
import { listBranches, listHandovers } from "@/lib/api/client";
import { handoverStatusLabels, handoverStatusStyle } from "@/lib/handover-workflow";
import type { BranchHandover, User } from "@/lib/api/types";

const dateLabel = (value?: string | null) => value ? new Date(value).toLocaleString() : "—";

function HandoverTimeline({ item }: { item: BranchHandover }) {
  const stamps = [
    { label: "Claim opened", at: item.createdAt, actor: item.outgoingUserName ?? "—" },
    { label: "Outgoing claims signed", at: item.outgoingSignedAt, actor: item.outgoingUserName ?? "—" },
    { label: "Incoming decision", at: item.incomingSignedAt, actor: item.incomingUserName ?? "—" },
    { label: item.status === "DISPUTED" ? "Disputed" : "Administrator approval", at: item.status === "DISPUTED" ? item.auditTrail?.find((entry) => entry.summary.toLowerCase().includes("disput"))?.at : item.approvedAt, actor: item.status === "DISPUTED" ? item.auditTrail?.find((entry) => entry.summary.toLowerCase().includes("disput"))?.actorName ?? "Participant" : item.approvedByName ?? "—" },
  ].filter((stamp) => stamp.at);
  return <ol className="mt-3 space-y-3 border-l border-border pl-4">{stamps.map((stamp) => <li key={`${stamp.label}-${stamp.at}`} className="relative"><span className="absolute -left-[21px] top-1 size-2 rounded-full bg-primary" /><p className="text-sm font-medium">{stamp.label}</p><p className="text-xs text-muted-foreground">{stamp.actor} · {dateLabel(stamp.at)}</p></li>)}{item.auditTrail?.map((entry) => <li key={`audit-${entry.id}`} className="relative"><span className="absolute -left-[21px] top-1 size-2 rounded-full bg-muted-foreground" /><p className="text-sm font-medium">{entry.summary}</p><p className="text-xs text-muted-foreground">{entry.actorName ?? "System"} · {dateLabel(entry.at)}</p></li>)}</ol>;
}

export function HandoverHistoryPage() {
  const { user } = useAuth();
  const currentUser = user as User;
  const [branchFilter, setBranchFilter] = useState("");
  const branchId = branchFilter ? Number(branchFilter) : undefined;
  const { data: branches } = useSuspenseQuery({ queryKey: ["branches"], queryFn: listBranches });
  const { data: handovers } = useSuspenseQuery({ queryKey: ["handovers", currentUser.id, branchId ?? null], queryFn: () => listHandovers(currentUser, branchId) });
  const history = useMemo(() => [...handovers].sort((a, b) => (b.createdAt ?? "").localeCompare(a.createdAt ?? "")), [handovers]);

  return <div className="mx-auto max-w-[1200px] space-y-7">
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><p className="text-xs font-bold uppercase tracking-[0.18em] text-primary">Branch records</p><h1 className="mt-2 font-serif text-4xl font-semibold">Handover history</h1><p className="mt-2 max-w-2xl text-sm text-muted-foreground">Transfer decisions and audit timelines remain attached to each branch.</p></div><Button variant="outline" asChild><Link to="/handovers"><ArrowLeft />Back to handovers</Link></Button></div>
    <div className="flex flex-col gap-2 sm:max-w-xs"><Label htmlFor="history-branch">Branch</Label><select id="history-branch" value={branchFilter} onChange={(event) => setBranchFilter(event.target.value)} disabled={Boolean(currentUser.branch)} className="h-10 rounded-md border border-input bg-background px-3 text-sm"><option value="">{currentUser.branch?.name ?? "All branches"}</option>{!currentUser.branch && branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></div>
    <section className="divide-y divide-border border-y border-border" aria-label="Handover history">
      {history.map((item) => <article key={item.id} className="grid gap-5 py-6 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
        <div><div className="flex flex-wrap items-center gap-3"><h2 className="text-lg font-semibold">{item.branchName ?? `Branch ${item.branchId}`}</h2><Badge variant="outline" className={handoverStatusStyle(item.status)}>{handoverStatusLabels[item.status]}</Badge></div><p className="mt-2 text-sm text-muted-foreground">{item.branchCode} · Opened {dateLabel(item.createdAt)}</p><dl className="mt-4 grid gap-2 text-sm sm:grid-cols-2"><div><dt className="text-xs text-muted-foreground">Outgoing manager</dt><dd>{item.outgoingUserName ?? "—"}</dd></div><div><dt className="text-xs text-muted-foreground">Incoming manager</dt><dd>{item.incomingUserName ?? "—"}</dd></div><div><dt className="text-xs text-muted-foreground">Accepted</dt><dd>{dateLabel(item.incomingSignedAt)}</dd></div><div><dt className="text-xs text-muted-foreground">Approved by</dt><dd>{item.approvedByName ?? "—"}</dd></div></dl>{item.disputeReason && <p className="mt-4 border-l-2 border-destructive pl-3 text-sm text-destructive">Dispute: {item.disputeReason}</p>}</div>
        <div><h3 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Decision timeline</h3><HandoverTimeline item={item} /></div>
      </article>)}
      {history.length === 0 && <p className="py-12 text-center text-sm text-muted-foreground">No handover history is available for this branch.</p>}
    </section>
  </div>;
}