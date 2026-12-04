<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionJournalEntryResource;
use App\Models\CollectionJournalEntry;
use App\Services\CollectionJournalService;
use App\Support\ScopesQueryByBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollectionJournalController extends Controller
{
    use ScopesQueryByBranch;

    public function __construct(private CollectionJournalService $service) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CollectionJournalEntry::class);
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(['SAVINGS', 'LOAN_REPAYMENT', 'ADJUSTMENT', 'MONITORING_CASH'])],
            'status' => ['nullable', Rule::in(['SUBMITTED', 'VERIFIED', 'REJECTED'])],
        ]);

        $query = $this->scopeToBranch(CollectionJournalEntry::query(), $request->user())
            ->with(['branch', 'member', 'creator', 'verifier', 'auditTrail.actor']);
        if (!empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);
        if (!empty($filters['date'])) $query->whereDate('collection_date', $filters['date']);
        if (!empty($filters['type'])) $query->where('type', $filters['type']);
        if (!empty($filters['status'])) $query->where('status', $filters['status']);

        return response()->json(['data' => CollectionJournalEntryResource::collection($query->orderByDesc('collection_date')->orderByDesc('created_at')->limit(500)->get())]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CollectionJournalEntry::class);
        $data = $request->validate([
            'collection_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'type' => ['required', Rule::in(['SAVINGS', 'LOAN_REPAYMENT', 'ADJUSTMENT', 'MONITORING_CASH'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        if (in_array($data['type'], ['SAVINGS', 'LOAN_REPAYMENT'], true) && empty($data['member_id'])) {
            return response()->json(['message' => 'A member is required for savings and loan repayment entries.', 'errors' => ['member_id' => ['Choose a member from your branch.']]], 422);
        }

        $entry = $this->service->submit($data, $request->user());
        return response()->json(['message' => 'Entry submitted for verification.', 'data' => new CollectionJournalEntryResource($entry)], 201);
    }

    public function verify(Request $request, CollectionJournalEntry $entry): JsonResponse
    {
        $this->authorize('verify', $entry);
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:1000']]);
        return response()->json(['message' => 'Entry verified.', 'data' => new CollectionJournalEntryResource($this->service->verify($entry, $request->user(), $data['remarks'] ?? null))]);
    }

    public function reject(Request $request, CollectionJournalEntry $entry): JsonResponse
    {
        $this->authorize('reject', $entry);
        $data = $request->validate(['reason' => ['required', 'string', 'min:15', 'max:1000']]);
        return response()->json(['message' => 'Entry rejected.', 'data' => new CollectionJournalEntryResource($this->service->reject($entry, $request->user(), $data['reason']))]);
    }
}