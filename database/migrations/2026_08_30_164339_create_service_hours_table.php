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
        Schema::create('service_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week')->unique(); // 1 = Senin, 7 = Minggu (ISO-8601)
            $table->string('day_name', 20);
            $table->boolean('is_active')->default(false);
            $table->string('open_time', 8)->default('08:00');
            $table->string('close_time', 8)->default('16:00');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        // Seed initial default schedule: Senin-Kamis 08:00 - 16:00
        $defaults = [
            ['day_of_week' => 1, 'day_name' => 'Senin', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
            ['day_of_week' => 2, 'day_name' => 'Selasa', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
            ['day_of_week' => 3, 'day_name' => 'Rabu', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
            ['day_of_week' => 4, 'day_name' => 'Kamis', 'is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Layanan reguler'],
            ['day_of_week' => 5, 'day_name' => 'Jumat', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari nonaktif'],
            ['day_of_week' => 6, 'day_name' => 'Sabtu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari libur'],
            ['day_of_week' => 7, 'day_name' => 'Minggu', 'is_active' => false, 'open_time' => '08:00', 'close_time' => '16:00', 'notes' => 'Hari libur'],
        ];

        $now = now();
        foreach ($defaults as &$record) {
            $record['created_at'] = $now;
            $record['updated_at'] = $now;
        }

        DB::table('service_hours')->insert($defaults);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_hours');
    }
};
