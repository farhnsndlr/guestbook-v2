<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->string('director_email', 255)->nullable()->after('internal_response');
        });
    }

    public function down(): void
    {
        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->dropColumn('director_email');
        });
    }
};
