<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['visits', 'appointments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedTinyInteger('ticket_lifecycle_version')->nullable();
            });
        }
        Schema::table('visits', function (Blueprint $table): void {
            $table->string('registration_key', 64)->nullable()->unique();
            $table->string('registration_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        // ponytail: preserve registration identities and legacy boundaries across application rollback.
    }
};
