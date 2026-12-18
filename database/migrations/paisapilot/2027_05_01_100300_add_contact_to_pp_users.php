<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email and mobile number to sign in with. Nullable: accounts made before this keep signing in with their username. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pp_users', function (Blueprint $t) {
            $t->string('email', 190)->nullable()->unique();   // stored lower case
            $t->string('phone', 16)->nullable()->unique();    // stored as +<country><number>
        });
    }

    public function down(): void
    {
        Schema::table('pp_users', function (Blueprint $t) {
            $t->dropUnique(['email']);
            $t->dropUnique(['phone']);
            $t->dropColumn(['email', 'phone']);
        });
    }
};
