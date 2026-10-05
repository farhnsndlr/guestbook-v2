<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->unsignedSmallInteger('default_duration_minutes')->nullable()->after('workflow_type');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('calendar_duration_minutes')->nullable()->after('scheduled_at');
            $table->dateTime('calendar_ends_at')->nullable()->after('calendar_duration_minutes');
            $table->string('calendar_location')->nullable()->after('calendar_ends_at');
            $table->string('calendar_attendee_email')->nullable()->after('calendar_location');
            $table->dateTime('calendar_snapshotted_at')->nullable()->after('calendar_attendee_email');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn([
                'calendar_duration_minutes',
                'calendar_ends_at',
                'calendar_location',
                'calendar_attendee_email',
                'calendar_snapshotted_at',
            ]);
        });

        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('default_duration_minutes');
        });
    }
};
