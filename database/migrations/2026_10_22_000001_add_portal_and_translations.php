<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            // Offered as a topic on the public request form.
            $table->boolean('portal_enabled')->default(false)->after('alert_on_new');
        });

        // A pending public request remembers the chosen topic and the visitor's language.
        Schema::table('web_requests', function (Blueprint $table) {
            $table->foreignId('queue_id')->nullable()->after('email')->constrained()->nullOnDelete();
            $table->string('locale', 10)->nullable()->after('queue_id');
        });

        /*
        | Texts edited in Administration → Languages. They override the language
        | files (group = landing | portal | account) or translate content such as
        | queue names (group = content, key = queue.<id>.name).
        */
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 10);
            $table->string('group', 30);
            $table->string('key', 150);
            $table->text('value');
            $table->timestamps();
            $table->unique(['locale', 'group', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');

        Schema::table('web_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('queue_id');
            $table->dropColumn('locale');
        });

        Schema::table('queues', function (Blueprint $table) {
            $table->dropColumn(['description', 'portal_enabled']);
        });
    }
};
