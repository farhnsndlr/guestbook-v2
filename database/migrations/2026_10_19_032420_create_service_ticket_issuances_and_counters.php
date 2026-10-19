<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_queue_counters', function (Blueprint $table): void {
            $table->date('queue_date');
            $table->string('queue_type', 20);
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['queue_date', 'queue_type', 'service_id']);
        });
        Schema::create('service_ticket_issuances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuidMorphs('source');
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignUuid('issued_team_id')->constrained('teams')->restrictOnDelete();
            $table->date('queue_date');
            $table->string('queue_type', 20);
            $table->unsignedInteger('queue_number');
            $table->string('ticket_number', 50);
            $table->timestamp('ticket_issued_at');
            $table->unique(['source_type', 'source_id']);
            $table->unique(['queue_date', 'queue_type', 'service_id', 'queue_number'], 'service_ticket_namespace_unique');
            $table->unique(['queue_date', 'ticket_number']);
        });
        foreach (['visits', 'appointments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignUuid('ticket_issuance_id')->nullable()->index()->constrained('service_ticket_issuances')->restrictOnDelete();
                $table->foreignUuid('issued_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
                $table->timestamp('ticket_issued_at')->nullable();
            });
        }
        Schema::table('appointments', function (Blueprint $table): void {
            $table->date('queue_date')->nullable();
            $table->unsignedInteger('queue_number')->nullable();
        });
    }

    public function down(): void
    {
        // ponytail: preserve issued numbers and snapshots on rollback; retire schema only through a separately reviewed data migration.
    }
};
