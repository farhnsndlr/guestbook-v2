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
        Schema::create('appointment_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('appointment_id')
                ->constrained('appointments')
                ->cascadeOnDelete();

            $table->string('previous_status');
            $table->string('new_status');
            $table->text('remarks')->nullable();

            $table->nullableMorphs('actor');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointment_logs');
    }
};
