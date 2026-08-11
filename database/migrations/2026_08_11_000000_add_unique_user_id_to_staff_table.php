<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add a unique constraint on staff.user_id so a Staff profile can be
     * linked to at most one User. The column stays nullable (unlinked Staff
     * profiles are valid); the unique index enforces "at most one" at the
     * database boundary, closing the concurrent-enrollment race that a
     * service-level check alone could miss.
     */
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }
};
