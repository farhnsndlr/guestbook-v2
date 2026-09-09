<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Synchronizes existing discrepancies between linked staff and user records.
     * Where a staff member is linked to a user account, the user record represents
     * the primary account identity. This migration guarantees both tables hold
     * identical names and emails.
     */
    public function up(): void
    {
        // 1. Synchronize staff from users where user_id is set
        $linkedStaff = DB::table('staff')
            ->join('users', 'staff.user_id', '=', 'users.id')
            ->whereNotNull('staff.user_id')
            ->select('staff.id as staff_id', 'users.name as user_name', 'users.email as user_email', 'staff.name as staff_name', 'staff.email as staff_email')
            ->get();

        foreach ($linkedStaff as $row) {
            if ($row->staff_name !== $row->user_name || $row->staff_email !== $row->user_email) {
                DB::table('staff')
                    ->where('id', $row->staff_id)
                    ->update([
                        'name' => $row->user_name,
                        'email' => $row->user_email,
                        'updated_at' => now(),
                    ]);
            }
        }

        // 2. Synchronize visitors from users where user_id is set
        $linkedVisitors = DB::table('visitors')
            ->join('users', 'visitors.user_id', '=', 'users.id')
            ->whereNotNull('visitors.user_id')
            ->select('visitors.id as visitor_id', 'users.name as user_name', 'users.email as user_email', 'visitors.name as visitor_name', 'visitors.email as visitor_email')
            ->get();

        foreach ($linkedVisitors as $row) {
            if ($row->visitor_name !== $row->user_name || ($row->user_email && $row->visitor_email !== $row->user_email)) {
                DB::table('visitors')
                    ->where('id', $row->visitor_id)
                    ->update([
                        'name' => $row->user_name,
                        'email' => $row->user_email ?: $row->visitor_email,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data alignment migration; no rollback needed.
    }
};
