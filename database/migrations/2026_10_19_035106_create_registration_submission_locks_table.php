<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_submission_locks', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
        });
    }

    public function down(): void
    {
        // ponytail: retain submission identities across rollback; reviewed cleanup only.
    }
};
