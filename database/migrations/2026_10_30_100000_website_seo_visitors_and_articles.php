<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Each branch gets its own page ("Dentist in Kundrathur"), with its own title and description for search engines.
        Schema::table('branches', function (Blueprint $table) {
            $table->string('slug', 120)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('seo_title', 80)->nullable();
            $table->string('seo_description', 180)->nullable();
            $table->text('about')->nullable();
            $table->string('areas', 300)->nullable();                       // "Manancherry, Pallavaram, Porur"
        });

        $taken = [];
        foreach (DB::table('branches')->orderBy('id')->get(['id', 'name', 'organization_id']) as $b) {
            $base = Str::slug($b->name) ?: 'branch';
            $slug = $base;
            for ($i = 2; in_array([$b->organization_id, $slug], $taken, false); $i++) {
                $slug = $base.'-'.$i;
            }
            $taken[] = [$b->organization_id, $slug];
            DB::table('branches')->where('id', $b->id)->update(['slug' => $slug]);
        }
        Schema::table('branches', fn (Blueprint $table) => $table->unique(['organization_id', 'slug']));

        Schema::table('website_treatments', function (Blueprint $table) {
            $table->string('seo_title', 80)->nullable();
            $table->string('seo_description', 180)->nullable();
        });

        // Dental health articles: they bring in people searching for answers.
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

        // Who looks at the website, and when. No cookies: a visitor is a daily-changing fingerprint of address and browser.
        Schema::create('website_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('visited_at')->useCurrent();
            $table->string('path', 300);
            $table->string('referrer_host', 120)->nullable();
            $table->string('source', 30)->default('direct');                // google, bing, facebook, instagram, whatsapp, youtube, other, direct
            $table->string('utm_source', 80)->nullable();
            $table->string('utm_medium', 80)->nullable();
            $table->string('utm_campaign', 80)->nullable();
            $table->string('device', 10)->default('desktop');               // mobile, tablet, desktop
            $table->string('browser', 30)->nullable();
            $table->string('os', 30)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->string('bot_name', 40)->nullable();
            $table->string('ip_masked', 45)->nullable();                    // 49.37.12.0: the last part is never stored
            $table->string('visitor_hash', 40)->nullable();
            $table->string('user_agent', 300)->nullable();

            $table->index(['organization_id', 'visited_at']);
            $table->index(['organization_id', 'is_bot', 'visited_at']);
            $table->index('visitor_hash');
        });

        // The things a visitor does that matter: tap to call, open WhatsApp, ask for directions.
        Schema::create('website_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('occurred_at')->useCurrent();
            $table->string('type', 20);                                     // call, whatsapp, directions, email
            $table->string('label', 120)->nullable();
            $table->string('path', 300)->nullable();
            $table->string('device', 10)->nullable();
            $table->string('visitor_hash', 40)->nullable();

            $table->index(['organization_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_events');
        Schema::dropIfExists('website_visits');
        Schema::dropIfExists('website_articles');
        Schema::table('website_treatments', fn (Blueprint $table) => $table->dropColumn(['seo_title', 'seo_description']));
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'slug']);
            $table->dropColumn(['slug', 'latitude', 'longitude', 'seo_title', 'seo_description', 'about', 'areas']);
        });
    }
};
