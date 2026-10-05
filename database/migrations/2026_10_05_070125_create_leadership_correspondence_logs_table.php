<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leadership_correspondence_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('leadership_correspondence_id');
            $table->foreign('leadership_correspondence_id', 'leadership_log_correspondence_fk')->references('id')->on('leadership_correspondences')->cascadeOnDelete();
            $table->string('event');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->text('public_notes')->nullable();
            $table->text('response')->nullable();
            $table->timestamp('created_at');
            $table->index(['leadership_correspondence_id', 'created_at'], 'leadership_log_correspondence_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leadership_correspondence_logs');
    }
};
