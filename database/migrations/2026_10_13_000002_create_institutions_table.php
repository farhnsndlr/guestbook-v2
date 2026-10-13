<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('normalized_name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        $now = now();
        $names = collect();

        if (Schema::hasTable('visitors') && Schema::hasColumn('visitors', 'institution_name')) {
            $names = $names->merge(
                DB::table('visitors')
                    ->whereNotNull('institution_name')
                    ->where('institution_name', '!=', '')
                    ->pluck('institution_name')
            );
        }

        if (Schema::hasTable('visits') && Schema::hasColumn('visits', 'institution_name')) {
            $names = $names->merge(
                DB::table('visits')
                    ->whereNotNull('institution_name')
                    ->where('institution_name', '!=', '')
                    ->pluck('institution_name')
            );
        }

        $records = [];
        $seen = [];
        foreach ($names as $rawName) {
            $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $rawName));
            if ($clean === '') {
                continue;
            }
            $norm = mb_strtolower($clean, 'UTF-8');
            if (isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $records[] = [
                'id' => (string) Str::uuid(),
                'name' => $clean,
                'normalized_name' => $norm,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($records)) {
            foreach (array_chunk($records, 100) as $chunk) {
                DB::table('institutions')->insert($chunk);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
