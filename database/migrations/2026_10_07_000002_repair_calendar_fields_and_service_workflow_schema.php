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
        // 1. Perbaiki integritas kolom workflow_type pada tabel services jika belum ada
        if (! Schema::hasColumn('services', 'workflow_type')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->string('workflow_type')->default('general')->index();
            });
        }

        // 2. Tambahkan default_duration_minutes pada services jika belum ada
        if (! Schema::hasColumn('services', 'default_duration_minutes')) {
            Schema::table('services', function (Blueprint $table): void {
                if (Schema::hasColumn('services', 'workflow_type')) {
                    $table->unsignedSmallInteger('default_duration_minutes')->nullable()->after('workflow_type');
                } else {
                    $table->unsignedSmallInteger('default_duration_minutes')->nullable();
                }
            });
        }

        // 3. Tambahkan kolom calendar_* pada appointments jika belum ada
        Schema::table('appointments', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointments', 'calendar_duration_minutes')) {
                $table->unsignedSmallInteger('calendar_duration_minutes')->nullable()->after('scheduled_at');
            }
            if (! Schema::hasColumn('appointments', 'calendar_ends_at')) {
                $table->dateTime('calendar_ends_at')->nullable()->after('calendar_duration_minutes');
            }
            if (! Schema::hasColumn('appointments', 'calendar_location')) {
                $table->string('calendar_location')->nullable()->after('calendar_ends_at');
            }
            if (! Schema::hasColumn('appointments', 'calendar_attendee_email')) {
                $table->string('calendar_attendee_email')->nullable()->after('calendar_location');
            }
            if (! Schema::hasColumn('appointments', 'calendar_snapshotted_at')) {
                $table->dateTime('calendar_snapshotted_at')->nullable()->after('calendar_attendee_email');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $columnsToDrop = array_filter([
                'calendar_duration_minutes',
                'calendar_ends_at',
                'calendar_location',
                'calendar_attendee_email',
                'calendar_snapshotted_at',
            ], fn (string $col): bool => Schema::hasColumn('appointments', $col));

            if (! empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });

        if (Schema::hasColumn('services', 'default_duration_minutes')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->dropColumn('default_duration_minutes');
            });
        }
    }
};
