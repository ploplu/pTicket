<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Internal FAQ (knowledge base) for staff.
        Schema::create('faq_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('icon', 8)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('faq_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faq_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->longText('body'); // sanitized HTML
            $table->string('keywords', 500)->nullable();
            $table->boolean('published')->default(true); // drafts: writers only
            $table->unsignedInteger('views')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Operators may read it; admins have every permission anyway.
        $operator = DB::table('roles')->where('key', 'operator')->first();
        if ($operator) {
            $permissions = json_decode((string) $operator->permissions, true) ?: [];
            if (! in_array('faq:read', $permissions, true)) {
                $permissions[] = 'faq:read';
                DB::table('roles')->where('id', $operator->id)->update(['permissions' => json_encode($permissions)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_articles');
        Schema::dropIfExists('faq_categories');
    }
};
