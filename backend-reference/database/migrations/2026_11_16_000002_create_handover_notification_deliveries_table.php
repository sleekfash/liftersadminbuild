<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('handover_notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_handover_id')->constrained('branch_handovers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 80);
            $table->timestamps();
            $table->unique(['branch_handover_id', 'event_key', 'user_id'], 'handover_notice_delivery_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_notification_deliveries');
    }
};