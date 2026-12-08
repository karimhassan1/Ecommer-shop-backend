<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rename the shop from "ARSH Wear & Fragrance" to "ARSH Collection".
 *
 * Changing the config / model defaults only affects a *fresh* install: the
 * settings table already holds the old name because an administrator saved it
 * once, `page_content` holds the old "about" hero, and the catalogue seeds a
 * brand row with the old name. Without this migration the API keeps serving the
 * old name to the storefront, to the transactional emails and to the structured
 * data, long after the code says otherwise.
 *
 * The rewrite is deliberately narrow — only the exact legacy strings are
 * replaced, so a name the owner typed themselves is never clobbered.
 */
return new class extends Migration
{
    /** The legacy name, exactly as the old defaults wrote it. */
    private const OLD = 'ARSH Wear & Fragrance';

    /** The new trading name. */
    private const NEW = 'ARSH Collection';

    /** The old lower-case form used in prose ("your ARSH wear & fragrance order"). */
    private const OLD_SENTENCE = 'ARSH wear & fragrance';

    public function up(): void
    {
        $this->rewrite(self::OLD, self::NEW);
        $this->rewrite(self::OLD_SENTENCE, self::NEW);
    }

    public function down(): void
    {
        $this->rewrite(self::NEW, self::OLD);
    }

    /**
     * Replace the old name wherever the shop stored it.
     *
     * `LIKE` narrows the rows first (so this stays a handful of updates even on
     * a large catalogue), and the replacement is done in PHP only for those
     * rows, which keeps it correct on SQLite and MySQL alike.
     */
    private function rewrite(string $from, string $to): void
    {
        // The settings map: shop name, the bank line the checkout prints, and
        // any other free-text value the owner had saved with the old name.
        if (Schema::hasTable('settings')) {
            foreach (DB::table('settings')->where('value', 'like', "%{$from}%")->get() as $row) {
                DB::table('settings')
                    ->where('id', $row->id)
                    ->update([
                        'value' => str_replace($from, $to, (string) $row->value),
                        'updated_at' => now(),
                    ]);
            }
        }

        // The editable storefront copy (the "about" hero names the shop).
        if (Schema::hasTable('page_contents')) {
            foreach (['title', 'subtitle'] as $column) {
                DB::table('page_contents')
                    ->where($column, 'like', "%{$from}%")
                    ->get()
                    ->each(function ($row) use ($column, $from, $to): void {
                        DB::table('page_contents')
                            ->where('id', $row->id)
                            ->update([$column => str_replace($from, $to, (string) $row->{$column})]);
                    });
            }
        }

        // The shop's own brand row in the catalogue (the house brand). The slug
        // is rewritten too — otherwise the admin table would keep advertising
        // the old name as the brand's identifier.
        if (Schema::hasTable('brands')) {
            DB::table('brands')
                ->where('name', $from)
                ->update(['name' => $to]);

            if (Schema::hasColumn('brands', 'slug') && $to === self::NEW) {
                DB::table('brands')
                    ->where('name', $to)
                    ->whereIn('slug', ['arsh-wear-fragrance', 'arsh-ware-fragrance'])
                    ->update(['slug' => 'arsh-collection']);
            }
        }

        // The API serves settings from cache; without this the old name survives
        // until the entry expires.
        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%shop_settings%')->delete();
        }
    }
};
