<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_google_calendar_mappings', function (Blueprint $table): void {
            $table->unsignedBigInteger('payload_revision')->default(0);
            $table->string('payload_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        // ponytail: retain payload revisions across application rollback; destructive cleanup requires separate review.
    }
};
