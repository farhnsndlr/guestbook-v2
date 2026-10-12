<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leadership_service_availabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('service_date')->unique();
            $table->string('status')->default('inactive');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['service_date', 'status']);
        });

        if (class_exists(Permission::class) && Schema::hasTable('permissions')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $perm = Permission::findOrCreate(PermissionName::LeadershipCorrespondenceManage->value, 'web');

            foreach ([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value] as $roleName) {
                $role = Role::where('name', $roleName)->first();
                $role?->givePermissionTo($perm);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leadership_service_availabilities');
    }
};
