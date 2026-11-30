<?php

use App\Marketing\PageSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website management: editable pages (draft and published copies, SEO fields), a media library, and two enquiry fields the demo form
 * now asks for. Additive and idempotent; platform-level data (no organization_id). Existing wording stored in marketing_settings
 * (about vision and mission, the legal texts) is copied into the page rows and left in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketing_media')) {
            Schema::create('marketing_media', function (Blueprint $t) {
                $t->id();
                $t->string('title', 150);
                $t->string('alt', 255)->nullable();
                $t->string('path', 255);
                $t->string('mime', 60);
                $t->unsignedInteger('size');
                $t->unsignedSmallInteger('width')->nullable();
                $t->unsignedSmallInteger('height')->nullable();
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('marketing_pages')) {
            Schema::create('marketing_pages', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('title', 150);
                $t->string('kind', 10)->default('system');         // system (built-in layout) | custom (headings and paragraphs)
                $t->string('status', 12)->default('published');     // draft | published
                $t->string('nav_label', 40)->nullable();
                $t->boolean('show_in_nav')->default(false);
                $t->unsignedSmallInteger('sort')->default(0);
                $t->string('meta_title', 120)->nullable();
                $t->string('meta_description', 300)->nullable();
                $t->string('og_title', 120)->nullable();
                $t->string('og_description', 300)->nullable();
                $t->unsignedBigInteger('og_image_id')->nullable();
                $t->string('canonical_url', 255)->nullable();
                $t->boolean('noindex')->default(false);
                $t->json('content')->nullable();                    // what visitors see
                $t->json('draft')->nullable();                      // unpublished edits; null when there are none
                $t->timestamp('published_at')->nullable();
                $t->unsignedBigInteger('published_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('marketing_enquiries')) {
            Schema::table('marketing_enquiries', function (Blueprint $t) {
                if (! Schema::hasColumn('marketing_enquiries', 'clinic_type')) {
                    $t->string('clinic_type', 60)->nullable()->after('organization');
                }
                if (! Schema::hasColumn('marketing_enquiries', 'doctors')) {
                    $t->unsignedSmallInteger('doctors')->nullable()->after('branches');
                }
            });
        }

        if (Schema::hasTable('marketing_plans')) {
            Schema::table('marketing_plans', function (Blueprint $t) {
                foreach (['branch_limit' => 80, 'user_limit' => 80, 'support' => 120] as $col => $len) {
                    if (! Schema::hasColumn('marketing_plans', $col)) {
                        $t->string($col, $len)->nullable();
                    }
                }
            });
        }

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $setting = fn (string $key) => DB::table('marketing_settings')->where('key', $key)->value('value');

        foreach (PageSchema::systemPages() as $i => $page) {
            if (DB::table('marketing_pages')->where('slug', $page['slug'])->exists()) {
                continue;
            }
            $content = [];
            // Wording that used to live in settings moves across so nothing already edited is lost.
            foreach (['about.vision' => 'vision', 'about.mission' => 'mission'] as $from => $to) {
                if ($page['slug'] === 'about' && ($v = $setting($from)) !== null && $v !== '') {
                    $content[$to] = $v;
                }
            }
            // (A stored text that mentions the removed demonstration checkout is not carried over; the new default replaces it.)
            if (in_array($page['slug'], ['privacy', 'terms'], true) && ($v = $setting('legal.'.($page['slug'] === 'privacy' ? 'privacy' : 'terms'))) !== null && $v !== '' && ! str_contains(strtolower($v), 'checkout')) {
                $content['body'] = $v;
            }
            DB::table('marketing_pages')->insert([
                'slug' => $page['slug'], 'title' => $page['title'], 'kind' => 'system', 'status' => 'published',
                'nav_label' => $page['nav'] ?? null, 'show_in_nav' => (bool) ($page['nav'] ?? false), 'sort' => ($i + 1) * 10,
                'content' => $content ? json_encode($content) : null, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if (DB::table('marketing_plans')->count() === 0) {
            foreach (PageSchema::starterPlans() as $i => $plan) {
                DB::table('marketing_plans')->insert($plan + ['sort' => $i + 1, 'published' => true, 'demo_amount' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        // Left in place on purpose: removing these tables would delete edited website content.
    }
};
