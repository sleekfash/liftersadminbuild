import { createFileRoute } from "@tanstack/react-router";
import { HandoverHistoryPage } from "@/components/HandoverHistory";

export const Route = createFileRoute("/_authenticated/handovers_/history")({
  head: () => ({ meta: [
    { title: "Handover history — Lifter's Touch" },
    { name: "description", content: "Branch-level manager transfer history, decisions, participants, and audit timelines." },
    { property: "og:title", content: "Handover history — Lifter's Touch" },
    { property: "og:description", content: "Branch-level manager transfer history, decisions, participants, and audit timelines." },
    { property: "og:type", content: "website" },
    { name: "twitter:card", content: "summary" },
  ] }),
  component: HandoverHistoryPage,
});