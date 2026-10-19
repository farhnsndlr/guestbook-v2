<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->foreignUuid('owner_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // ponytail: preserve approved ownership during application rollback; remove only through a separately reviewed data migration.
    }
};
