<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CollectionJournalEntry;
use App\Models\DailyRegister;
use App\Services\AuditService;
use App\Support\ScopesQueryByBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyRegisterController extends Controller
{
    use ScopesQueryByBranch;

    public function __construct(private AuditService $auditService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DailyRegister::class);
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $query = $this->scopeToBranch(DailyRegister::query(), $request->user())->with('branch');
        if (!empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);
        if (!empty($filters['date'])) $query->whereDate('register_date', $filters['date']);
        $registers = $query->orderByDesc('register_date')->orderBy('branch_id')->limit(500)->get();
        return response()->json(['data' => $registers->map(fn (DailyRegister $register) => $this->present($register))->values()]);
    }

    public function show(DailyRegister $register): JsonResponse
    {
        $this->authorize('view', $register);
        return response()->json(['data' => $this->present($register->load('branch'))]);
    }

    public function count(Request $request, DailyRegister $register): JsonResponse
    {
        $this->authorize('count', $register);
        $data = $request->validate([
            'denominations.n1000' => ['required', 'integer', 'min:0'],
            'denominations.n500' => ['required', 'integer', 'min:0'],
            'denominations.n200' => ['required', 'integer', 'min:0'],
            'denominations.n100' => ['required', 'integer', 'min:0'],
            'denominations.n50' => ['required', 'integer', 'min:0'],
            'denominations.n20' => ['required', 'integer', 'min:0'],
            'denominations.n10' => ['required', 'integer', 'min:0'],
        ]);
        $saved = DB::transaction(function () use ($register, $request, $data) {
            $locked = DailyRegister::whereKey($register->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'LOCKED') throw ValidationException::withMessages(['status' => 'This register is locked.']);
            $denominations = $data['denominations'];
            $counted = $denominations['n1000'] * 1000 + $denominations['n500'] * 500 + $denominations['n200'] * 200 + $denominations['n100'] * 100 + $denominations['n50'] * 50 + $denominations['n20'] * 20 + $denominations['n10'] * 10;
            $totals = $this->verifiedTotals($locked);
            $expected = (float) $locked->cash_book_opening + $totals['collections'] - (float) $locked->total_disbursements - $totals['monitoring_cash'];
            $variance = $expected - $counted;
            $locked->forceFill(['denominations' => $denominations, 'physical_cash_counted' => $counted, 'variance' => $variance, 'status' => $variance === 0.0 ? 'BALANCED' : 'VARIANCE_FLAGGED'])->save();
            $this->auditService->record($request->user(), 'DAILY_REGISTER_COUNT', 'Physical till count recorded', $locked, ['counted' => $counted, 'variance' => $variance]);
            return $locked->fresh('branch');
        });
        return response()->json(['message' => 'Till count saved.', 'data' => $this->present($saved)]);
    }

    public function resolveVariance(Request $request, DailyRegister $register): JsonResponse
    {
        $this->authorize('resolveVariance', $register);
        $data = $request->validate([
            'category' => ['required', Rule::in(['FIELD_COLLECTION_SHORTAGE', 'UNRECORDED_DISBURSEMENT', 'PHYSICAL_CASH_OVERAGE', 'TRANSIT_TIMING_DELAY', 'OTHER'])],
            'reason' => ['required', 'string', 'min:15', 'max:1000'],
        ]);
        $saved = DB::transaction(function () use ($register, $request, $data) {
            $locked = DailyRegister::whereKey($register->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'VARIANCE_FLAGGED') throw ValidationException::withMessages(['status' => 'Only a flagged variance can be resolved.']);
            $locked->forceFill(['status' => 'VARIANCE_APPROVED', 'variance_category' => $data['category'], 'variance_reason' => trim($data['reason']), 'variance_approved_by' => $request->user()->id])->save();
            $this->auditService->record($request->user(), 'DAILY_REGISTER_VARIANCE', 'Daily register variance authorised', $locked, ['category' => $data['category'], 'reason' => trim($data['reason'])]);
            return $locked->fresh('branch');
        });
        return response()->json(['message' => 'Variance authorised.', 'data' => $this->present($saved)]);
    }

    public function lock(Request $request, DailyRegister $register): JsonResponse
    {
        $this->authorize('lock', $register);
        $saved = DB::transaction(function () use ($register, $request) {
            $locked = DailyRegister::whereKey($register->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'VARIANCE_FLAGGED') throw ValidationException::withMessages(['status' => 'Resolve variance before locking.']);
            if ($locked->status === 'LOCKED') throw ValidationException::withMessages(['status' => 'This register is already locked.']);
            $locked->forceFill(['status' => 'LOCKED', 'closed_by' => $request->user()->id, 'closed_at' => now(), 'locked_at' => now()])->save();
            $this->auditService->record($request->user(), 'DAILY_REGISTER_LOCK', 'Daily register locked', $locked);
            return $locked->fresh('branch');
        });
        return response()->json(['message' => 'Register locked.', 'data' => $this->present($saved)]);
    }

    private function verifiedTotals(DailyRegister $register): array
    {
        $base = CollectionJournalEntry::query()
            ->where('branch_id', $register->branch_id)
            ->whereDate('collection_date', $register->register_date)
            ->where('status', 'VERIFIED');
        return [
            'collections' => (float) (clone $base)->whereIn('type', ['SAVINGS', 'LOAN_REPAYMENT'])->sum('amount'),
            'monitoring_cash' => (float) (clone $base)->where('type', 'MONITORING_CASH')->sum('amount'),
        ];
    }

    private function present(DailyRegister $register): array
    {
        $totals = $this->verifiedTotals($register);
        $expected = (float) $register->cash_book_opening + $totals['collections'] - (float) $register->total_disbursements - $totals['monitoring_cash'];
        return [
            'id' => $register->id,
            'branch_id' => $register->branch_id,
            'branch_name' => $register->branch?->name,
            'register_date' => $register->register_date?->format('Y-m-d'),
            'status' => $register->status,
            'cash_book_opening' => (float) $register->cash_book_opening,
            'total_collections' => $totals['collections'],
            'total_disbursements' => (float) $register->total_disbursements,
            'monitoring_cash' => $totals['monitoring_cash'],
            'expected_physical_cash' => $expected,
            'physical_cash_counted' => (float) $register->physical_cash_counted,
            'variance' => $expected - (float) $register->physical_cash_counted,
            'denominations' => $register->denominations,
            'variance_category' => $register->variance_category,
            'variance_reason' => $register->variance_reason,
            'variance_approved_by' => $register->variance_approved_by,
            'closed_by' => $register->closed_by,
            'closed_at' => $register->closed_at?->toISOString(),
            'locked_at' => $register->locked_at?->toISOString(),
        ];
    }
}