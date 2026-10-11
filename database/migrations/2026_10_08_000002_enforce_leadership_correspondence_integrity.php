<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Standardize default status to enum value 'Submitted'
        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->string('status')->default('Submitted')->change();
        });

        // 2. Normalize existing lowercase 'submitted' status if any exists
        DB::table('leadership_correspondences')
            ->where('status', 'submitted')
            ->update(['status' => 'Submitted']);

        // 3. Add database check constraint for exact-one-parent invariant
        $driver = Schema::getConnection()->getDriverName();
        $constraintName = 'chk_leadership_correspondences_exact_one_parent';
        $condition = '((visit_id IS NOT NULL AND appointment_id IS NULL) OR (visit_id IS NULL AND appointment_id IS NOT NULL))';

        match ($driver) {
            'mysql', 'mariadb', 'pgsql', 'sqlite', 'sqlsrv' => DB::statement(
                "ALTER TABLE leadership_correspondences ADD CONSTRAINT {$constraintName} CHECK ({$condition})"
            ),
            default => null,
        };
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $constraintName = 'chk_leadership_correspondences_exact_one_parent';

        match ($driver) {
            'mysql', 'mariadb', 'pgsql', 'sqlite' => DB::statement(
                "ALTER TABLE leadership_correspondences DROP CONSTRAINT {$constraintName}"
            ),
            'sqlsrv' => DB::statement(
                "ALTER TABLE leadership_correspondences DROP CONSTRAINT {$constraintName}"
            ),
            default => null,
        };

        Schema::table('leadership_correspondences', function (Blueprint $table): void {
            $table->string('status')->default('submitted')->change();
        });
    }
};
