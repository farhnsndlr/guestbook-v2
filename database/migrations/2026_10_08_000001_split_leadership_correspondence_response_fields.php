<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->text('public_response')->nullable()->after('response');
            $table->text('internal_response')->nullable()->after('public_response');
        });
        Schema::table('leadership_correspondence_logs', function (Blueprint $table): void {
            $table->text('public_response')->nullable()->after('response');
            $table->text('internal_response')->nullable()->after('public_response');
        });

        DB::table('leadership_correspondences')
            ->whereNotNull('response')
            ->update(['internal_response' => DB::raw('response')]);
        DB::table('leadership_correspondence_logs')
            ->whereNotNull('response')
            ->update(['internal_response' => DB::raw('response')]);
    }

    public function down(): void
    {
        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->dropColumn(['public_response', 'internal_response']);
        });
        Schema::table('leadership_correspondence_logs', function (Blueprint $table): void {
            $table->dropColumn(['public_response', 'internal_response']);
        });
    }
};
