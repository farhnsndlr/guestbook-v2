<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('visitor_id')
                ->constrained('visitors')
                ->cascadeOnDelete();

            $table->foreignUuid('staff_id')
                ->constrained('staff')
                ->cascadeOnDelete();

            $table->foreignUuid('service_id')
                ->constrained('services')
                ->cascadeOnDelete();

            $table->dateTime('scheduled_at');
            $table->text('purpose')->nullable();
            $table->text('description')->nullable();

            $table->string('status')->default('Pending');
            $table->text('rejection_reason')->nullable();
            $table->dateTime('rescheduled_to')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('scheduled_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
