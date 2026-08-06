<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('visitor_id')
                ->constrained('visitors')
                ->cascadeOnDelete();

            $table->foreignUuid('appointment_id')
                ->nullable()
                ->constrained('appointments')
                ->nullOnDelete();

            $table->foreignUuid('staff_id')
                ->constrained('staff')
                ->cascadeOnDelete();

            $table->foreignUuid('service_id')
                ->constrained('services')
                ->cascadeOnDelete();

            $table->string('visit_source');
            $table->string('visit_status')->default('Created');

            $table->string('institution_name')->nullable();
            $table->string('visitor_position')->nullable();
            $table->string('institution_type')->nullable();
            $table->text('notes')->nullable();

            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('visit_status');
            $table->index('visit_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
