<?php

use App\Marketing\Defaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company marketing website: editable settings, products, FAQ, pricing plans, and one table of enquiries (with its history).
 * Additive and idempotent. The older demo_requests table is kept as it is; its rows are copied into enquiries once.
 * Platform-level data: none of these tables has an organization_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketing_settings')) {
            Schema::create('marketing_settings', function (Blueprint $t) {
                $t->id();
                $t->string('key', 100)->unique();
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('marketing_products')) {
            Schema::create('marketing_products', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('name', 150);
                $t->string('icon', 30)->default('hex');
                $t->string('status', 20)->default('upcoming');   // live | upcoming
                $t->string('tagline', 255)->nullable();
                $t->text('summary')->nullable();
                $t->text('audience')->nullable();
                $t->json('features')->nullable();
                $t->json('modules')->nullable();
                $t->json('benefits')->nullable();
                $t->json('workflow')->nullable();
                $t->text('multi_branch')->nullable();
                $t->text('security')->nullable();
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('published')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('marketing_faqs')) {
            Schema::create('marketing_faqs', function (Blueprint $t) {
                $t->id();
                $t->string('question', 255);
                $t->text('answer');
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('published')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('marketing_plans')) {
            Schema::create('marketing_plans', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('name', 100);
                $t->string('price', 60);            // text, e.g. "₹999" or "Custom": indicative only
                $t->string('period', 80)->nullable();
                $t->unsignedInteger('demo_amount')->default(0);   // rupees shown in the demonstration checkout (0 = no checkout for this plan)
                $t->string('description', 255)->nullable();
                $t->json('features')->nullable();
                $t->boolean('highlight')->default(false);
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('published')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('marketing_enquiries')) {
            Schema::create('marketing_enquiries', function (Blueprint $t) {
                $t->id();
                $t->string('type', 30);                      // general | contact_sales | demo_request | pricing_enquiry | product_enquiry
                $t->string('status', 20)->default('new');    // new | contacted | qualified | converted | closed
                $t->string('name', 120);
                $t->string('email', 190);
                $t->string('phone', 30)->nullable();
                $t->string('organization', 150)->nullable();
                $t->string('subject', 190)->nullable();
                $t->text('message')->nullable();
                $t->string('product', 120)->nullable();      // product name or slug the person asked about
                $t->string('plan', 100)->nullable();
                $t->unsignedSmallInteger('branches')->nullable();
                $t->string('source', 120)->nullable();       // the page / form the enquiry came from
                $t->string('fingerprint', 40)->index();      // hash used to avoid saving the same submission twice
                $t->date('follow_up_on')->nullable();
                $t->timestamp('notified_at')->nullable();
                $t->unsignedBigInteger('legacy_demo_request_id')->nullable()->unique();
                $t->timestamps();
                $t->index(['status', 'type']);
                $t->index('created_at');
            });
        }

        if (! Schema::hasTable('marketing_enquiry_events')) {
            Schema::create('marketing_enquiry_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('enquiry_id')->constrained('marketing_enquiries')->cascadeOnDelete();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('kind', 20);                      // created | status | note | follow_up
                $t->string('from_status', 20)->nullable();
                $t->string('to_status', 20)->nullable();
                $t->text('note')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        foreach (Defaults::settings() as $key => $value) {
            if (! DB::table('marketing_settings')->where('key', $key)->exists()) {
                DB::table('marketing_settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (DB::table('marketing_products')->count() === 0) {
            foreach (Defaults::products() as $p) {
                foreach (['features', 'modules', 'benefits', 'workflow'] as $k) {
                    $p[$k] = json_encode($p[$k]);
                }
                DB::table('marketing_products')->insert($p + ['published' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (DB::table('marketing_faqs')->count() === 0) {
            foreach (Defaults::faqs() as $i => $f) {
                DB::table('marketing_faqs')->insert(['question' => $f['q'], 'answer' => $f['a'], 'sort' => $i + 1, 'published' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (DB::table('marketing_plans')->count() === 0) {
            foreach (Defaults::plans() as $p) {
                $p['features'] = json_encode($p['features']);
                $p['demo_amount'] = preg_match('/\d/', $p['price']) ? (int) preg_replace('/\D/', '', $p['price']) : 0;
                DB::table('marketing_plans')->insert($p + ['published' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // The demo requests received before this website existed become enquiries of type "demo_request" (once each).
        if (Schema::hasTable('demo_requests')) {
            foreach (DB::table('demo_requests')->orderBy('id')->get() as $d) {
                if (DB::table('marketing_enquiries')->where('legacy_demo_request_id', $d->id)->exists()) {
                    continue;
                }
                $id = DB::table('marketing_enquiries')->insertGetId([
                    'type' => 'demo_request', 'status' => 'new', 'name' => $d->name, 'email' => $d->email, 'phone' => $d->phone,
                    'organization' => $d->clinic_name, 'subject' => 'Demo request', 'message' => $d->message, 'product' => 'Clinic Management & Billing Software',
                    'branches' => $d->branches, 'source' => 'book-a-demo', 'fingerprint' => sha1('legacy|'.$d->id), 'notified_at' => $d->notified_at,
                    'legacy_demo_request_id' => $d->id, 'created_at' => $d->created_at, 'updated_at' => $d->updated_at,
                ]);
                DB::table('marketing_enquiry_events')->insert(['enquiry_id' => $id, 'kind' => 'created', 'to_status' => 'new', 'note' => 'Imported from the earlier demo requests list.', 'created_at' => $d->created_at]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_enquiry_events');
        Schema::dropIfExists('marketing_enquiries');
        Schema::dropIfExists('marketing_plans');
        Schema::dropIfExists('marketing_faqs');
        Schema::dropIfExists('marketing_products');
        Schema::dropIfExists('marketing_settings');
    }
};
