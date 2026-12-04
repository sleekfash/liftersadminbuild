<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('collection_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('member_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->string('status', 20)->default('SUBMITTED')->index();
            $table->decimal('amount', 15, 2);
            $table->string('reference', 120)->nullable();
            $table->text('description');
            $table->date('collection_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'collection_date', 'type', 'status'], 'journal_branch_date_type_status_idx');
        });

        Schema::create('daily_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->date('register_date');
            $table->decimal('cash_book_opening', 15, 2)->default(0);
            $table->decimal('total_disbursements', 15, 2)->default(0);
            $table->string('status', 24)->default('OPEN')->index();
            $table->decimal('physical_cash_counted', 15, 2)->default(0);
            $table->decimal('variance', 15, 2)->default(0);
            $table->json('denominations')->nullable();
            $table->string('variance_category', 40)->nullable();
            $table->text('variance_reason')->nullable();
            $table->foreignId('variance_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'register_date'], 'daily_register_branch_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_registers');
        Schema::dropIfExists('collection_journal_entries');
    }
};