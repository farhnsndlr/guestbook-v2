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
        Schema::create('assignment_letters', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuidMorphs('assignable');

            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assignment_letters');
    }
};
