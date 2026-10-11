<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_google_calendar_mappings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->unique()->constrained('appointments')->cascadeOnDelete();
            $table->string('calendar_id')->nullable();
            $table->string('google_event_id')->nullable()->index();
            $table->string('sync_status', 30)->default('pending')->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('google_calendar_outbox_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->string('operation', 30)->index();
            $table->string('status', 30)->default('pending')->index();
            $table->string('idempotency_key', 128)->unique();
            $table->json('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->index();
            $table->timestamp('processed_at')->nullable();
            $table->string('claim_token', 64)->nullable()->index();
            $table->timestamp('lease_expires_at')->nullable()->index();
            $table->unsignedInteger('claim_generation')->default(0);
            $table->string('last_error_code', 100)->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at'], 'gcal_outbox_eligible_claim_idx');
            $table->index(['appointment_id', 'status', 'created_at'], 'gcal_outbox_appointment_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_calendar_outbox_items');
        Schema::dropIfExists('appointment_google_calendar_mappings');
    }
};
