<?php
namespace App\Services;

use App\Enums\AuditEventType;
use App\Enums\HandoverStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\BranchHandover;
use App\Models\DisbursementRequest;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Models\MonthlyPeriod;
use App\Models\ReconciliationItem;
use App\Models\User;
use App\Notifications\BranchHandoverNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchHandoverService
{
    public function __construct(private AuditService $auditService) {}

    public function create(Branch $branch, array $data, User $actor): BranchHandover
    {
        return DB::transaction(function () use ($branch, $data, $actor) {
            $branch = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            $incoming = User::query()->whereKey($data['incoming_user_id'])->lockForUpdate()->firstOrFail();
            if (!$incoming->is_active || !$incoming->hasRole(RoleCode::BRANCH_MANAGER->value)) {
                throw ValidationException::withMessages(['incoming_user_id' => 'Choose an active branch manager.']);
            }
            $outgoingId = (int) ($branch->current_manager_id ?? 0);
            if (!$outgoingId || $outgoingId === (int) $incoming->id) {
                throw ValidationException::withMessages(['incoming_user_id' => 'A handover requires a different incoming manager and an assigned outgoing manager.']);
            }
            if (isset($data['outgoing_user_id']) && (int) $data['outgoing_user_id'] !== $outgoingId) {
                throw ValidationException::withMessages(['outgoing_user_id' => 'The outgoing officer must be the branch\'s current manager.']);
            }
            $open = $branch->handovers()
                ->whereNotIn('status', [HandoverStatus::COMPLETED->value, HandoverStatus::DISPUTED->value])
                ->exists();
            if ($open) {
                throw ValidationException::withMessages(['branch_id' => 'An open handover already exists for this branch.']);
            }

            $handover = BranchHandover::create([
                'branch_id' => $branch->id,
                'outgoing_user_id' => $outgoingId,
                'incoming_user_id' => $data['incoming_user_id'],
                'status' => HandoverStatus::DRAFT->value,
                'snapshot' => $this->snapshot($branch),
                'created_by' => $actor->id,
            ]);

            $this->auditService->record($actor, AuditEventType::HANDOVER, 'Branch handover opened', $handover, [
                'branch_id' => $branch->id,
            ]);

            if ($outgoingId !== (int) $actor->id) {
                $this->notifyUsers($handover, [$outgoingId], 'claim_opened', 'Handover claim opened', 'A manager handover claim is ready for your outgoing sign-off.');
            }

            return $handover->fresh(['branch', 'outgoing', 'incoming', 'approver', 'auditLogs.actor']);
        });
    }

    /** Outgoing officer signs off the frozen report. */
    public function signOutgoing(BranchHandover $handover, ?string $notes, User $actor): BranchHandover
    {
        return DB::transaction(function () use ($handover, $notes, $actor) {
            $handover = BranchHandover::query()->whereKey($handover->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($handover, [HandoverStatus::DRAFT->value]);
            if ((int) $handover->outgoing_user_id !== (int) $actor->id) {
                throw ValidationException::withMessages(['actor' => 'Only the named outgoing officer may sign this handover.']);
            }
            $handover->forceFill(['outgoing_signed_at' => now(), 'outgoing_notes' => $notes, 'status' => HandoverStatus::PENDING_INCOMING->value])->save();
            $this->auditService->record($actor, AuditEventType::HANDOVER, 'Outgoing officer signed handover', $handover, ['from_status' => HandoverStatus::DRAFT->value, 'to_status' => HandoverStatus::PENDING_INCOMING->value]);
            $this->notifyUsers($handover, [(int) $handover->incoming_user_id], 'claim_submitted', 'Handover claims submitted', 'The outgoing manager submitted the branch claims for your review.');
            return $handover->fresh(['branch', 'outgoing', 'incoming', 'approver', 'auditLogs.actor']);
        });
    }

    /** Incoming officer consents to the report. */
    public function acknowledgeIncoming(BranchHandover $handover, ?string $notes, User $actor): BranchHandover
    {
        return DB::transaction(function () use ($handover, $notes, $actor) {
            $handover = BranchHandover::query()->whereKey($handover->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($handover, [HandoverStatus::PENDING_INCOMING->value]);
            if ((int) $handover->incoming_user_id !== (int) $actor->id) {
                throw ValidationException::withMessages(['actor' => 'Only the named incoming officer may accept this handover.']);
            }
            $handover->forceFill(['incoming_signed_at' => now(), 'incoming_notes' => $notes, 'status' => HandoverStatus::PENDING_APPROVAL->value])->save();
            $this->auditService->record($actor, AuditEventType::HANDOVER, 'Incoming officer acknowledged handover', $handover, ['from_status' => HandoverStatus::PENDING_INCOMING->value, 'to_status' => HandoverStatus::PENDING_APPROVAL->value]);
            $this->notifyUsers($handover, $this->partyIds($handover, (int) $actor->id), 'incoming_accepted', 'Handover accepted', 'The incoming manager accepted the branch claims. Administrator approval is now required.');
            $this->notifyAdministrators($handover, 'incoming_accepted', 'Handover awaiting approval', 'The incoming manager accepted the branch claims. Administrator approval is required.');
            return $handover->fresh(['branch', 'outgoing', 'incoming', 'approver', 'auditLogs.actor']);
        });
    }

    public function dispute(BranchHandover $handover, string $reason, User $actor): BranchHandover
    {
        return DB::transaction(function () use ($handover, $reason, $actor) {
            $handover = BranchHandover::query()->whereKey($handover->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($handover, [HandoverStatus::DRAFT->value, HandoverStatus::PENDING_INCOMING->value, HandoverStatus::PENDING_APPROVAL->value]);
            if (!in_array((int) $actor->id, [(int) $handover->outgoing_user_id, (int) $handover->incoming_user_id], true)
                && !$actor->hasAnyRole([RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value])) {
                throw ValidationException::withMessages(['actor' => 'Only a handover party or administrator may dispute this handover.']);
            }
            $from = $handover->status;
            $handover->forceFill(['status' => HandoverStatus::DISPUTED->value, 'dispute_reason' => $reason])->save();
            $this->auditService->record($actor, AuditEventType::HANDOVER, 'Branch handover disputed', $handover, ['reason' => $reason, 'from_status' => $from, 'to_status' => HandoverStatus::DISPUTED->value]);
            $this->notifyUsers($handover, $this->partyIds($handover, (int) $actor->id), 'disputed', 'Handover disputed', 'A handover participant disputed the branch claims. Review the recorded reason.');
            $this->notifyAdministrators($handover, 'disputed', 'Handover disputed', 'A branch handover was disputed and requires administrative attention.');
            return $handover->fresh(['branch', 'outgoing', 'incoming', 'approver', 'auditLogs.actor']);
        });
    }

    public function approve(BranchHandover $handover, User $actor): BranchHandover
    {
        return DB::transaction(function () use ($handover, $actor) {
            $handover = BranchHandover::query()->whereKey($handover->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($handover, [HandoverStatus::PENDING_APPROVAL->value]);
            if (!$actor->hasAnyRole([RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value])
                || in_array((int) $actor->id, [(int) $handover->outgoing_user_id, (int) $handover->incoming_user_id], true)) {
                throw ValidationException::withMessages(['actor' => 'An administrator who is not part of the handover must approve it.']);
            }
            $handover->forceFill(['status' => HandoverStatus::COMPLETED->value, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            $this->auditService->record($actor, AuditEventType::HANDOVER, 'Branch handover approved and completed', $handover, ['from_status' => HandoverStatus::PENDING_APPROVAL->value, 'to_status' => HandoverStatus::COMPLETED->value]);
            $this->notifyUsers($handover, $this->partyIds($handover), 'approved', 'Handover approved', 'The administrator approved the handover. The manager posting may now be completed.');
            return $handover->fresh(['branch', 'outgoing', 'incoming', 'approver', 'auditLogs.actor']);
        });
    }

    /** Printable/exportable signed report payload. */
    public function report(BranchHandover $handover): array
    {
        $handover->loadMissing(['branch', 'outgoing', 'incoming', 'approver']);

        return [
            'handover_id' => $handover->id,
            'status' => $handover->status,
            'branch' => ['id' => $handover->branch?->id, 'name' => $handover->branch?->name, 'code' => $handover->branch?->code],
            'outgoing_officer' => $handover->outgoing?->only(['id', 'name', 'email']),
            'incoming_officer' => $handover->incoming?->only(['id', 'name', 'email']),
            'snapshot' => $handover->snapshot,
            'signatures' => [
                'outgoing' => ['signed_at' => $handover->outgoing_signed_at, 'notes' => $handover->outgoing_notes],
                'incoming' => ['signed_at' => $handover->incoming_signed_at, 'notes' => $handover->incoming_notes],
                'approved' => ['by' => $handover->approver?->only(['id', 'name']), 'at' => $handover->approved_at],
            ],
            'dispute_reason' => $handover->dispute_reason,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Freeze the position of the branch portfolio at handover time. This is the
     * document both officers sign against; it is never recomputed afterwards.
     */
    public function snapshot(Branch $branch): array
    {
        return [
            'captured_at' => now()->toIso8601String(),
            'members_by_status' => Member::query()->where('branch_id', $branch->id)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'members_total' => Member::query()->where('branch_id', $branch->id)->count(),
            'disbursements_by_stage' => DisbursementRequest::query()->where('branch_id', $branch->id)
                ->selectRaw('stage, count(*) as total')->groupBy('stage')->pluck('total', 'stage')->all(),
            'open_disbursement_value' => (float) DisbursementRequest::query()->where('branch_id', $branch->id)
                ->whereNull('paid_at')->sum('amount'),
            'unposted_import_batches' => ImportBatch::query()->where('branch_id', $branch->id)
                ->where('status', '!=', 'POSTED')->count(),
            'open_reconciliation_items' => ReconciliationItem::query()
                ->whereNull('resolved_at')
                ->whereHas('relatedDisbursementRequest', fn ($q) => $q->where('branch_id', $branch->id))
                ->count(),
            'latest_closed_period' => MonthlyPeriod::query()->whereNotNull('closed_at')
                ->latest('closed_at')->value('id'),
        ];
    }

    /** Send each due milestone once, even when a scheduled run is retried or delayed. */
    public function sendDueReminders(): int
    {
        $now = now();
        $sent = 0;
        BranchHandover::query()
            ->with(['branch', 'outgoing', 'incoming'])
            ->where(function ($query) use ($now) {
                $query->where(function ($pendingIncoming) use ($now) {
                    $pendingIncoming->where('status', HandoverStatus::PENDING_INCOMING->value)->where('outgoing_signed_at', '<=', $now->copy()->subDay());
                })->orWhere(function ($pendingApproval) use ($now) {
                    $pendingApproval->where('status', HandoverStatus::PENDING_APPROVAL->value)->where('incoming_signed_at', '<=', $now->copy()->subDay());
                });
            })->orderBy('id')->chunkById(100, function ($handovers) use ($now, &$sent) {
                foreach ($handovers as $handover) {
                    $decisionAt = $handover->status === HandoverStatus::PENDING_INCOMING->value ? $handover->outgoing_signed_at : $handover->incoming_signed_at;
                    if (!$decisionAt) continue;
                    $elapsedDays = $decisionAt->diffInDays($now);
                    $decisionOwnerIds = $handover->status === HandoverStatus::PENDING_INCOMING->value
                        ? [(int) $handover->incoming_user_id]
                        : User::query()->where('is_active', true)->whereHas('roles', fn ($query) => $query->whereIn('code', [RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value]))->pluck('id')->map(fn ($id) => (int) $id)->all();

                    foreach ([1, 3] as $day) {
                        if ($elapsedDays < $day) continue;
                        $eventKey = "reminder_day_{$day}";
                        $sent += $this->notifyUsers($handover, $decisionOwnerIds, $eventKey, 'Handover decision reminder', "A branch handover has awaited your decision for {$day} day(s). Please review it.");
                        $this->auditReminderOnce($handover, $eventKey, "Handover decision reminder sent after {$day} day(s) without a decision.");
                    }

                    if ($elapsedDays >= 5) {
                        $adminIds = User::query()->where('is_active', true)->whereHas('roles', fn ($query) => $query->whereIn('code', [RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value]))->pluck('id')->map(fn ($id) => (int) $id)->all();
                        $sent += $this->notifyUsers($handover, array_values(array_unique([...$decisionOwnerIds, ...$adminIds])), 'reminder_day_5_escalation', 'Handover escalated', 'This handover has awaited a decision for five days and has been escalated to administrators.');
                        $this->auditReminderOnce($handover, 'reminder_day_5_escalation', 'Handover escalated after five days without a decision.');
                    }
                }
            });

        return $sent;
    }

    private function auditReminderOnce(BranchHandover $handover, string $eventKey, string $summary): void
    {
        $auditMarkerUserId = (int) ($handover->outgoing_user_id ?? $handover->incoming_user_id ?? 0);
        if ($auditMarkerUserId <= 0) return;
        $inserted = DB::table('handover_notification_deliveries')->insertOrIgnore([
            'branch_handover_id' => $handover->id,
            'user_id' => $auditMarkerUserId,
            'event_key' => "audit_{$eventKey}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($inserted === 1) {
            $this->auditService->record(null, AuditEventType::HANDOVER, $summary, $handover, ['event_key' => $eventKey]);
        }
    }

    private function notifyAdministrators(BranchHandover $handover, string $eventKey, string $title, string $message): int
    {
        $ids = User::query()->where('is_active', true)->whereHas('roles', fn ($query) => $query->whereIn('code', [RoleCode::SUPER_ADMIN->value, RoleCode::SUB_ADMIN->value]))->pluck('id')->map(fn ($id) => (int) $id)->all();
        return $this->notifyUsers($handover, $ids, $eventKey, $title, $message);
    }

    private function partyIds(BranchHandover $handover, ?int $except = null): array
    {
        return array_values(array_filter([(int) $handover->outgoing_user_id, (int) $handover->incoming_user_id], fn ($id) => $id > 0 && $id !== $except));
    }

    /** Persist the deduplication marker and the user-scoped in-app notice atomically. */
    private function notifyUsers(BranchHandover $handover, array $userIds, string $eventKey, string $title, string $message): int
    {
        $sent = 0;
        $branchName = $handover->branch?->name ?? 'Branch';
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            if ($userId <= 0) continue;
            $recipient = User::query()->find($userId);
            if (!$recipient || !$recipient->is_active) continue;
            DB::transaction(function () use ($handover, $userId, $eventKey, $title, $message, $branchName, $recipient, &$sent) {
                $inserted = DB::table('handover_notification_deliveries')->insertOrIgnore([
                    'branch_handover_id' => $handover->id,
                    'user_id' => $userId,
                    'event_key' => $eventKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($inserted !== 1) return;

                $recipient->notify(new BranchHandoverNotice($eventKey, $title, $message, (int) $handover->id, (int) $handover->branch_id, $branchName, '/handovers'));
                $sent++;
            });
        }

        return $sent;
    }

    private function assertStatus(BranchHandover $handover, array $allowed): void
    {
        if (!in_array($handover->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Action not allowed while the handover is {$handover->status}.",
            ]);
        }
    }
}
