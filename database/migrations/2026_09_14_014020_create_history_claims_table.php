<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('history_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('visit_date');
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->string('queue_reference', 32)->nullable();
            $table->string('status', 20)->default('Pending');
            $table->foreignUuid('visit_id')->nullable()->constrained('visits')->restrictOnDelete();
            $table->foreignUuid('appointment_id')->nullable()->constrained('appointments')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'visit_date', 'service_id', 'queue_reference'], 'history_claim_deduplication');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('history_claims');
    }
};
