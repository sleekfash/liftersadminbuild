<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CollectionJournalEntry extends Model
{
    protected $fillable = [
        'branch_id', 'member_id', 'type', 'status', 'amount', 'reference', 'description',
        'collection_date', 'created_by', 'submitted_at', 'verified_by', 'verified_at',
        'rejected_by', 'decision_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'collection_date' => 'date:Y-m-d',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function member(): BelongsTo { return $this->belongsTo(Member::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function auditTrail(): MorphMany { return $this->morphMany(AuditLog::class, 'auditable')->latest(); }
}