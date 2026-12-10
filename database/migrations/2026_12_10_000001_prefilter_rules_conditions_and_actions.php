<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-filter rules get several conditions (all or any of them must match)
 * and several actions. The single condition and action of every existing
 * rule are moved into the new JSON columns.
 */
return new class extends Migration
{
    private const OLD = ['match_field', 'header_name', 'match_type', 'pattern', 'action', 'target_queue_id', 'classification', 'tags'];

    public function up(): void
    {
        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->boolean('match_all')->default(true)->after('mail_account_id');
            $table->json('conditions')->nullable()->after('match_all');
            $table->json('actions')->nullable()->after('conditions');
        });

        foreach (DB::table('prefilter_rules')->get() as $row) {
            $condition = ['field' => $row->match_field, 'type' => $row->match_type ?: 'exact', 'pattern' => (string) $row->pattern];
            if ($row->match_field === 'header') {
                $condition = ['field' => 'header', 'header' => (string) $row->header_name] + $condition;
            }

            $actions = match ($row->action) {
                'queue' => $row->target_queue_id ? [['type' => 'queue', 'queue_id' => (int) $row->target_queue_id]] : [],
                'trash' => [['type' => 'trash']],
                'classify' => $row->classification ? [['type' => 'classify', 'classification' => $row->classification]] : [],
                default => [],
            };

            $tags = array_values(array_filter((array) json_decode((string) $row->tags, true)));
            if ($tags) {
                $actions[] = ['type' => 'tag', 'tags' => $tags];
            }

            DB::table('prefilter_rules')->where('id', $row->id)->update([
                'match_all' => true,
                'conditions' => json_encode([$condition]),
                'actions' => json_encode($actions),
            ]);
        }

        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->dropForeign(['target_queue_id']);
        });

        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->dropColumn(self::OLD);
        });
    }

    public function down(): void
    {
        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->string('match_field', 16)->default('sender');
            $table->string('header_name')->nullable();
            $table->string('match_type', 16)->default('exact');
            $table->string('pattern')->default('');
            $table->string('action', 16)->default('tag');
            $table->foreignId('target_queue_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->string('classification', 16)->nullable();
            $table->json('tags')->nullable();
        });

        foreach (DB::table('prefilter_rules')->get() as $row) {
            $condition = (array) (json_decode((string) $row->conditions, true)[0] ?? []);
            $actions = (array) json_decode((string) $row->actions, true);
            $main = collect($actions)->first(fn ($a) => in_array($a['type'] ?? null, ['queue', 'trash', 'classify'], true)) ?? ['type' => 'tag'];
            $tags = collect($actions)->where('type', 'tag')->flatMap(fn ($a) => (array) ($a['tags'] ?? []))->unique()->values()->all();

            DB::table('prefilter_rules')->where('id', $row->id)->update([
                'match_field' => $condition['field'] ?? 'sender',
                'header_name' => $condition['header'] ?? null,
                'match_type' => str_replace('not_', '', $condition['type'] ?? 'exact'),
                'pattern' => $condition['pattern'] ?? '',
                'action' => $main['type'],
                'target_queue_id' => $main['type'] === 'queue' && DB::table('queues')->where('id', $main['queue_id'] ?? 0)->exists() ? $main['queue_id'] : null,
                'classification' => $main['type'] === 'classify' ? ($main['classification'] ?? null) : null,
                'tags' => $tags ? json_encode($tags) : null,
            ]);
        }

        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->dropColumn(['match_all', 'conditions', 'actions']);
        });
    }
};
