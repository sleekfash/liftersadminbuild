import { Bell, CheckCheck } from "lucide-react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useAuth } from "@/lib/auth";
import { listNotifications, markNotificationRead } from "@/lib/api/client";
import type { User } from "@/lib/api/types";

export function NotificationCenter() {
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const currentUser = user as User | null;
  const { data = [] } = useQuery({
    queryKey: ["notifications", currentUser?.id],
    queryFn: () => listNotifications(currentUser as User),
    enabled: Boolean(currentUser),
    refetchInterval: 60_000,
  });
  const unread = data.filter((notice) => !notice.readAt).length;

  const markRead = async (id: string) => {
    if (!currentUser) return;
    await markNotificationRead(currentUser, id);
    await queryClient.invalidateQueries({ queryKey: ["notifications", currentUser.id] });
  };

  return <>
    <Button variant="ghost" size="icon" aria-label={`Notifications${unread ? `, ${unread} unread` : ""}`} onClick={() => setOpen(true)} className="relative">
      <Bell />
      {unread > 0 && <span className="absolute right-1 top-1 flex min-h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-bold text-destructive-foreground">{unread > 9 ? "9+" : unread}</span>}
    </Button>
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogContent className="max-h-[80vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader><DialogTitle className="font-serif text-2xl">Notifications</DialogTitle><DialogDescription>Handover decisions, reminders, and administrator updates.</DialogDescription></DialogHeader>
        <div className="divide-y divide-border">
          {data.map((notice) => <article key={notice.id} className={`py-4 ${notice.readAt ? "" : "bg-primary/5 px-3"}`}>
            <div className="flex items-start justify-between gap-3"><div><p className="font-semibold">{notice.title}</p><p className="mt-1 text-sm text-muted-foreground">{notice.message}</p><p className="mt-2 text-xs text-muted-foreground">{notice.branchName ?? "Branch"} · {new Date(notice.createdAt).toLocaleString()}</p></div>{!notice.readAt && <Button variant="ghost" size="icon" aria-label="Mark notification as read" onClick={() => void markRead(notice.id)}><CheckCheck /></Button>}</div>
          </article>)}
          {data.length === 0 && <p className="py-10 text-center text-sm text-muted-foreground">You have no notifications.</p>}
        </div>
      </DialogContent>
    </Dialog>
  </>;
}