<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The website theme designer is gone; one `brand_accent` colour (and the logo) remain as branding.
 * Each organization's brand_accent is COPIED from the accent of its old `site_theme` setting (a valid #RRGGBB, else the
 * default). Nothing is deleted: the old `site_theme` and `site_theme_history` rows stay in `settings`, simply no longer read.
 * Plain DB queries only (no application classes), idempotent: an organization that already has a brand_accent is untouched.
 * down() removes only the brand_accent rows.
 */
return new class extends Migration
{
    private const DEFAULT = '#C9952B';

    public function up(): void
    {
        $now = now();

        DB::table('settings')->where('key', 'site_theme')->orderBy('id')->get(['organization_id', 'value'])->each(function ($row) use ($now) {
            $exists = DB::table('settings')->where('organization_id', $row->organization_id)->where('key', 'brand_accent')->exists();
            if ($exists) {
                return;
            }

            $saved = json_decode((string) $row->value, true);
            $accent = is_array($saved) ? ($saved['accent'] ?? null) : null;
            $accent = is_string($accent) && preg_match('/^#[0-9A-Fa-f]{6}$/', $accent) ? strtoupper($accent) : self::DEFAULT;

            DB::table('settings')->insert([
                'organization_id' => $row->organization_id, 'key' => 'brand_accent', 'value' => $accent,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'brand_accent')->delete();
    }
};
