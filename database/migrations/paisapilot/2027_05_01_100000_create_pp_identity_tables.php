<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paisa Pilot accounts. New tables only; no foreign key to, or change of, any clinic table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pp_users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('username', 30)->unique();          // stored lower case
            $t->string('password');
            $t->boolean('findable')->default(true);
            $t->string('plan', 20)->default('free');
            $t->unsignedBigInteger('head_rev')->default(0);
            $t->unsignedInteger('data_epoch')->default(1);  // raised when the online copy is deleted
            $t->unsignedBigInteger('storage_bytes')->default(0);
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
        });

        Schema::create('pp_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('device_uuid', 64);
            $t->string('name', 80);
            $t->string('platform', 10);
            $t->string('app_version', 20);
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unique(['user_id', 'device_uuid']);
        });

        Schema::create('pp_tokens', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('device_id')->index();
            $t->char('token_hash', 64)->unique();
            $t->dateTime('expires_at');
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
        });

        Schema::create('pp_recovery_codes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->char('code_hash', 64);
            $t->timestamp('used_at')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['user_id', 'code_hash']);
        });

        Schema::create('pp_security_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type', 30);
            $t->char('ip_hash', 64);
            $t->timestamp('created_at')->nullable();
            $t->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['pp_security_events', 'pp_recovery_codes', 'pp_tokens', 'pp_devices', 'pp_users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
