<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Models\CollectionJournalEntry;
use App\Models\DailyRegister;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollectionJournalService
{
    public function __construct(private AuditService $auditService) {}

    public function submit(array $data, User $actor): CollectionJournalEntry
    {
        return DB::transaction(function () use ($data, $actor) {
            $branchId = (int) $actor->branch_id;
            if (!$branchId) throw ValidationException::withMessages(['branch_id' => 'A branch assignment is required.']);

            if (!empty($data['member_id'])) {
                $member = Member::whereKey($data['member_id'])->lockForUpdate()->first();
                if (!$member || (int) $member->branch_id !== $branchId) {
                    throw ValidationException::withMessages(['member_id' => 'Choose a member from your own branch.']);
                }
            }

            $entry = CollectionJournalEntry::create([
                'branch_id' => $branchId,
                'member_id' => $data['member_id'] ?? null,
                'type' => $data['type'],
                'status' => 'SUBMITTED',
                'amount' => $data['amount'],
                'reference' => $data['reference'] ?? null,
                'description' => trim($data['description']),
                'collection_date' => $data['collection_date'],
                'created_by' => $actor->id,
                'submitted_at' => now(),
            ]);

            $this->ensureRegister($branchId, $data['collection_date']);
            $this->auditService->record($actor, AuditEventType::COLLECTION_JOURNAL, 'Collection journal entry submitted', $entry, [
                'type' => $entry->type,
                'amount' => (string) $entry->amount,
                'collection_date' => $entry->collection_date->format('Y-m-d'),
                'branch_id' => $branchId,
            ]);

            return $this->withDetails($entry);
        });
    }

    public function verify(CollectionJournalEntry $entry, User $actor, ?string $remarks = null): CollectionJournalEntry
    {
        return DB::transaction(function () use ($entry, $actor, $remarks) {
            $locked = CollectionJournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $this->assertReviewable($locked, $actor);
            $locked->forceFill([
                'status' => 'VERIFIED',
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'decision_reason' => $remarks ? trim($remarks) : null,
            ])->save();
            $this->auditService->record($actor, AuditEventType::COLLECTION_JOURNAL, 'Collection journal entry verified', $locked, [
                'type' => $locked->type,
                'amount' => (string) $locked->amount,
                'collection_date' => $locked->collection_date->format('Y-m-d'),
                'remarks' => $locked->decision_reason,
            ]);
            return $this->withDetails($locked);
        });
    }

    public function reject(CollectionJournalEntry $entry, User $actor, string $reason): CollectionJournalEntry
    {
        return DB::transaction(function () use ($entry, $actor, $reason) {
            $locked = CollectionJournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $this->assertReviewable($locked, $actor);
            $locked->forceFill([
                'status' => 'REJECTED',
                'rejected_by' => $actor->id,
                'decision_reason' => trim($reason),
            ])->save();
            $this->auditService->record($actor, AuditEventType::COLLECTION_JOURNAL, 'Collection journal entry rejected', $locked, [
                'type' => $locked->type,
                'amount' => (string) $locked->amount,
                'collection_date' => $locked->collection_date->format('Y-m-d'),
                'reason' => $locked->decision_reason,
            ]);
            return $this->withDetails($locked);
        });
    }

    private function assertReviewable(CollectionJournalEntry $entry, User $actor): void
    {
        if ($entry->status !== 'SUBMITTED') throw ValidationException::withMessages(['status' => 'Only submitted entries can be reviewed.']);
        if ((int) $entry->created_by === (int) $actor->id) throw ValidationException::withMessages(['review' => 'You cannot review an entry you submitted.']);
    }

    private function ensureRegister(int $branchId, string $date): void
    {
        if (DailyRegister::where('branch_id', $branchId)->whereDate('register_date', $date)->exists()) return;

        $previous = DailyRegister::where('branch_id', $branchId)
            ->whereDate('register_date', '<', $date)
            ->orderByDesc('register_date')
            ->first();

        $opening = 0.0;
        if ($previous) {
            $previousCollections = CollectionJournalEntry::where('branch_id', $branchId)
                ->whereDate('collection_date', $previous->register_date)
                ->where('status', 'VERIFIED')
                ->whereIn('type', ['SAVINGS', 'LOAN_REPAYMENT'])
                ->sum('amount');
            $opening = (float) $previous->cash_book_opening + (float) $previousCollections - (float) $previous->total_disbursements;
        }

        DailyRegister::firstOrCreate(
            ['branch_id' => $branchId, 'register_date' => $date],
            ['cash_book_opening' => $opening, 'status' => 'OPEN', 'total_disbursements' => 0],
        );
    }

    private function withDetails(CollectionJournalEntry $entry): CollectionJournalEntry
    {
        return $entry->refresh()->load(['branch', 'member', 'creator', 'verifier', 'auditTrail.actor']);
    }
}