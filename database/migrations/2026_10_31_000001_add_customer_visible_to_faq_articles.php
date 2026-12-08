<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FAQ articles marked "may be sent to customers" can be inserted into answers.
 * Off for every existing article: the FAQ was internal until now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faq_articles', function (Blueprint $table) {
            $table->boolean('customer_visible')->default(false)->after('published');
        });
    }

    public function down(): void
    {
        Schema::table('faq_articles', function (Blueprint $table) {
            $table->dropColumn('customer_visible');
        });
    }
};
