<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollectionJournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name, 'code' => $this->branch->code]),
            'collection_date' => $this->collection_date?->format('Y-m-d'),
            'type' => $this->type,
            'status' => $this->status,
            'amount' => (float) $this->amount,
            'member_id' => $this->member_id,
            'member' => $this->whenLoaded('member', fn () => $this->member ? ['id' => $this->member->id, 'name' => trim($this->member->first_name . ' ' . $this->member->last_name), 'umid' => $this->member->umid] : null),
            'reference' => $this->reference,
            'description' => $this->description,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'verified_by' => $this->verified_by,
            'verifier' => $this->whenLoaded('verifier', fn () => $this->verifier ? ['id' => $this->verifier->id, 'name' => $this->verifier->name] : null),
            'verified_at' => $this->verified_at?->toISOString(),
            'decision_reason' => $this->decision_reason,
            'audit_trail' => CollectionJournalAuditResource::collection($this->whenLoaded('auditTrail')),
        ];
    }
}