<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRegister extends Model
{
    protected $fillable = [
        'branch_id', 'register_date', 'cash_book_opening', 'total_disbursements', 'status',
        'physical_cash_counted', 'variance', 'denominations', 'variance_category',
        'variance_reason', 'variance_approved_by', 'closed_by', 'closed_at', 'locked_at',
    ];

    protected $casts = [
        'register_date' => 'date:Y-m-d',
        'cash_book_opening' => 'decimal:2',
        'total_disbursements' => 'decimal:2',
        'physical_cash_counted' => 'decimal:2',
        'variance' => 'decimal:2',
        'denominations' => 'array',
        'closed_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function journalEntries(): HasMany { return $this->hasMany(CollectionJournalEntry::class, 'branch_id', 'branch_id')->whereDate('collection_date', $this->register_date); }
}