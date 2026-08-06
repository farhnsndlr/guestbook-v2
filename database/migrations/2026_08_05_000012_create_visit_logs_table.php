<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('visit_id')
                ->constrained('visits')
                ->cascadeOnDelete();

            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->text('remarks')->nullable();

            $table->nullableMorphs('actor');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_logs');
    }
};
