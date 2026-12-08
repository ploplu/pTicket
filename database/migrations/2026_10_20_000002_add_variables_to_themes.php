<?php

use Database\Seeders\ThemeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Themes become structured: `variables` (colours, radius, font) plus optional
 * sanitised `custom_css`. The `css` column keeps the compiled stylesheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('themes', function (Blueprint $table) {
            $table->json('variables')->nullable()->after('slug');
            $table->text('custom_css')->nullable()->after('variables');
        });

        // Existing themes only contain ":root { --name: value; }": lift those into variables.
        foreach (DB::table('themes')->get(['id', 'css']) as $theme) {
            preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/i', (string) $theme->css, $matches, PREG_SET_ORDER);
            $variables = [];
            foreach ($matches as [, $name, $value]) {
                $variables[$name] = trim($value);
            }
            DB::table('themes')->where('id', $theme->id)->update(['variables' => json_encode($variables)]);
        }

        // Refresh the built-in themes (corrected colours, compiled CSS with color-scheme).
        if (DB::table('themes')->exists()) {
            (new ThemeSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('themes', function (Blueprint $table) {
            $table->dropColumn(['variables', 'custom_css']);
        });
    }
};
