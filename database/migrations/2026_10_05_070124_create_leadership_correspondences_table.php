<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leadership_correspondences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('visit_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('appointment_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('status')->default('submitted')->index();
            $table->text('decision_reason')->nullable();
            $table->text('public_notes')->nullable();
            $table->text('response')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leadership_correspondences');
    }
};
