<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The client website and its CMS now live in a separate project. This drops the six website_* tables, the site_* settings and
 * the website.manage permission. Columns of shared tables (doctors, branches, ...) are left alone. Safe to run on a database that
 * is already clean.
 */
return new class extends Migration
{
    private const TABLES = ['website_visits', 'website_events', 'website_photos', 'website_treatments', 'website_articles', 'website_cases'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasTable('settings')) {
            // LIKE treats "_" as a wildcard and the escape syntax differs between MySQL and SQLite, so the exact prefix is checked in PHP.
            $ids = DB::table('settings')->where('key', 'like', 'site%')->pluck('key', 'id')
                ->filter(fn ($key) => str_starts_with((string) $key, 'site_'))->keys()->all();
            foreach (array_chunk($ids, 500) as $chunk) {
                DB::table('settings')->whereIn('id', $chunk)->delete();
            }
        }

        $names = (array) config('permission.table_names');
        $permissions = $names['permissions'] ?? 'permissions';
        $roleHas = $names['role_has_permissions'] ?? 'role_has_permissions';
        $modelHas = $names['model_has_permissions'] ?? 'model_has_permissions';

        if (Schema::hasTable($permissions)) {
            $ids = DB::table($permissions)->where('name', 'website.manage')->pluck('id')->all();
            if ($ids !== []) {
                if (Schema::hasTable($roleHas)) {
                    DB::table($roleHas)->whereIn('permission_id', $ids)->delete();
                }
                if (Schema::hasTable($modelHas)) {
                    DB::table($modelHas)->whereIn('permission_id', $ids)->delete();
                }
                DB::table($permissions)->whereIn('id', $ids)->delete();
            }
        }

        $this->forgetPermissionCache();
    }

    /** Recreates the six tables EMPTY (their data is not restored) and the permission row. */
    public function down(): void
    {
        if (! Schema::hasTable('website_treatments')) {
            Schema::create('website_treatments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('slug', 80);
                $table->string('title', 120);
                $table->string('icon', 40)->default('bi-heart-pulse');
                $table->string('tag', 40)->nullable();
                $table->string('category', 30)->nullable();
                $table->string('summary', 300);
                $table->text('body')->nullable();
                $table->json('benefits')->nullable();
                $table->string('image_path')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->string('seo_title', 80)->nullable();
                $table->string('seo_description', 180)->nullable();
                $table->timestamps();

                $table->unique(['organization_id', 'slug']);
            });
        }

        if (! Schema::hasTable('website_photos')) {
            Schema::create('website_photos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('path');
                $table->string('caption', 160)->nullable();
                $table->string('category', 20)->default('clinic');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('website_articles')) {
            Schema::create('website_articles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('slug', 120);
                $table->string('title', 150);
                $table->string('excerpt', 300)->nullable();
                $table->text('body')->nullable();
                $table->string('image_path')->nullable();
                $table->string('author', 100)->nullable();
                $table->timestamp('published_at')->nullable();
                $table->boolean('is_published')->default(false);
                $table->string('seo_title', 80)->nullable();
                $table->string('seo_description', 180)->nullable();
                $table->timestamps();

                $table->unique(['organization_id', 'slug']);
            });
        }

        if (! Schema::hasTable('website_visits')) {
            Schema::create('website_visits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->timestamp('visited_at')->useCurrent();
                $table->string('path', 300);
                $table->string('referrer_host', 120)->nullable();
                $table->string('source', 30)->default('direct');
                $table->string('utm_source', 80)->nullable();
                $table->string('utm_medium', 80)->nullable();
                $table->string('utm_campaign', 80)->nullable();
                $table->string('device', 10)->default('desktop');
                $table->string('browser', 30)->nullable();
                $table->string('os', 30)->nullable();
                $table->boolean('is_bot')->default(false);
                $table->boolean('is_staff')->default(false);
                $table->string('bot_name', 40)->nullable();
                $table->string('ip_masked', 45)->nullable();
                $table->string('visitor_hash', 40)->nullable();
                $table->string('user_agent', 300)->nullable();

                $table->index(['organization_id', 'visited_at']);
                $table->index(['organization_id', 'is_bot', 'visited_at']);
                $table->index('visitor_hash');
            });
        }

        if (! Schema::hasTable('website_events')) {
            Schema::create('website_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->timestamp('occurred_at')->useCurrent();
                $table->string('type', 20);
                $table->string('label', 120)->nullable();
                $table->string('path', 300)->nullable();
                $table->string('device', 10)->nullable();
                $table->string('visitor_hash', 40)->nullable();

                $table->index(['organization_id', 'occurred_at']);
            });
        }

        if (! Schema::hasTable('website_cases')) {
            Schema::create('website_cases', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('title', 120);
                $table->string('treatment', 120)->nullable();
                $table->string('before_path');
                $table->string('after_path');
                $table->string('note', 200)->nullable();
                $table->boolean('consent_given')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        $names = (array) config('permission.table_names');
        $permissions = $names['permissions'] ?? 'permissions';
        if (Schema::hasTable($permissions) && DB::table($permissions)->where('name', 'website.manage')->doesntExist()) {
            DB::table($permissions)->insert(['name' => 'website.manage', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->forgetPermissionCache();
    }

    private function forgetPermissionCache(): void
    {
        try {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (\Throwable) {
            // the cache store may be unavailable while migrating: the next permission check rebuilds it
        }
    }
};
