<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-clinic role access, additive only.
 *
 * Roles (receptionist, doctor ...) and their default permissions are shared by every clinic and stay exactly as they are. A clinic's admin may adjust
 * what a role can do FOR THAT CLINIC ONLY: each row is one difference from the shared default (granted = true adds a permission, false takes one away).
 * No row means "the shared default", so existing clinics behave exactly as before until an admin changes something.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('organization_role_permissions')) {
            return;
        }
        Schema::create('organization_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('role', 64);
            $table->string('permission', 100);
            $table->boolean('granted');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'role', 'permission'], 'org_role_permission_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_role_permissions');
    }
};
