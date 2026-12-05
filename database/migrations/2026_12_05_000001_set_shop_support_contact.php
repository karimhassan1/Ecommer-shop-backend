<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adopt the shop's real support contact.
 *
 * The settings table stores a value as soon as an administrator saves anything,
 * and the old placeholder default (a `.pk` address) is still sitting in the
 * cached settings map on existing installs. Editing a config default alone never
 * reaches those rows, so this migration:
 *
 *  - rewrites only the *old placeholder* values, leaving a genuinely customised
 *    address untouched;
 *  - forgets the settings cache so the next request reads the new values.
 *
 * It is deliberately narrow: any other stored value is the shop owner's own
 * decision and must survive an upgrade.
 */
return new class extends Migration
{
    public function up(): void
    {
        $replacements = [
            'support_email' => [
                'from' => 'support@arshwearfragrance.pk',
                'to' => 'arshwareandfragrance@gmail.com',
            ],
            'support_phone' => [
                'from' => '+92 300 1234567',
                'to' => '+92 3419591195',
            ],
        ];

        foreach ($replacements as $key => $change) {
            DB::table('settings')
                ->where('key', $key)
                ->where('value', $change['from'])
                ->update(['value' => $change['to'], 'updated_at' => now()]);
        }

        // The cached map is what the API actually serves; without this the old
        // value survives until the cache expires.
        DB::table('cache')->where('key', 'like', '%shop_settings%')->delete();
    }

    public function down(): void
    {
        $replacements = [
            'support_email' => [
                'from' => 'arshwareandfragrance@gmail.com',
                'to' => 'support@arshwearfragrance.pk',
            ],
            'support_phone' => [
                'from' => '+92 3419591195',
                'to' => '+92 300 1234567',
            ],
        ];

        foreach ($replacements as $key => $change) {
            DB::table('settings')
                ->where('key', $key)
                ->where('value', $change['from'])
                ->update(['value' => $change['to'], 'updated_at' => now()]);
        }

        DB::table('cache')->where('key', 'like', '%shop_settings%')->delete();
    }
};
