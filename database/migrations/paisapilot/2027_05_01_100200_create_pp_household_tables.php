<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paisa Pilot households: only what a person chose to share. No personal transaction id is stored here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pp_households', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 60);
            $t->unsignedBigInteger('owner_user_id');
            $t->unsignedBigInteger('head_rev')->default(0);
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('pp_household_members', function (Blueprint $t) {
            $t->uuid('household_id');
            $t->unsignedBigInteger('user_id')->index();
            $t->string('role', 10);
            $t->unsignedInteger('consent_version');
            $t->timestamp('consented_at')->nullable();
            $t->timestamp('joined_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->unsignedBigInteger('rev');
            $t->primary(['household_id', 'user_id']);
        });

        Schema::create('pp_invitations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('household_id')->index();
            $t->unsignedBigInteger('inviter_id');
            $t->unsignedBigInteger('invitee_id');
            $t->string('role', 10);
            $t->string('status', 10);
            $t->timestamp('created_at')->nullable();
            $t->dateTime('expires_at');
            $t->timestamp('responded_at')->nullable();
            $t->index(['invitee_id', 'status']);
        });

        Schema::create('pp_shared_expenses', function (Blueprint $t) {
            $t->uuid('household_id');
            $t->char('id', 64);
            $t->unsignedBigInteger('payer_user_id');
            $t->bigInteger('amount');
            $t->string('date', 10);
            $t->string('time', 5);
            $t->string('category_key', 80);
            $t->string('category_name', 40);
            $t->string('title', 100);
            $t->string('note', 200);
            $t->string('status', 20);                 // active | removed | removed_by_admin
            $t->unsignedBigInteger('rev');
            $t->dateTime('updated_at', 3);
            $t->primary(['household_id', 'id']);
            $t->index(['household_id', 'date']);
            $t->index(['household_id', 'rev']);
        });

        Schema::create('pp_household_budgets', function (Blueprint $t) {
            $t->uuid('household_id');
            $t->string('id', 80);
            $t->string('month', 7);
            $t->string('category_key', 80);           // '' = total
            $t->string('category_name', 40);
            $t->bigInteger('amount');
            $t->unsignedBigInteger('rev');
            $t->timestamp('deleted_at')->nullable();
            $t->primary(['household_id', 'id']);
            $t->index(['household_id', 'rev']);
        });

        Schema::create('pp_notifications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('type', 40);
            $t->uuid('household_id')->nullable();
            $t->text('data');
            $t->timestamp('created_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['pp_households', 'pp_household_members', 'pp_invitations', 'pp_shared_expenses', 'pp_household_budgets', 'pp_notifications'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
