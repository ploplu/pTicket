<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable(); // JSON encoded
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('body'); // may contain placeholders such as {{agent.name}}
            $table->timestamps();
        });

        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->boolean('active')->default(false);
            $table->string('imap_host')->nullable();
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 8)->default('ssl'); // ssl | tls | starttls
            $table->string('imap_username')->nullable();
            $table->string('imap_folder')->default('INBOX');
            $table->string('smtp_host')->nullable();
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->string('smtp_encryption', 8)->default('tls');
            $table->string('smtp_username')->nullable();
            $table->string('auth_type', 8)->default('password'); // password | oauth
            $table->string('oauth_provider', 16)->nullable(); // microsoft | google
            $table->text('credentials')->nullable(); // encrypted JSON: password / oauth tokens
            $table->string('fetch_schedule')->default('*/5 * * * *');
            $table->boolean('leave_on_server')->default(false);
            $table->text('footer')->nullable();
            // Plain column: queues reference mail_accounts too, so no FK here.
            $table->unsignedBigInteger('default_queue_id')->nullable()->index();
            $table->timestamp('last_fetched_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->foreignId('signature_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('send_mail_account_id')->nullable()->constrained('mail_accounts')->nullOnDelete();
            $table->boolean('alert_on_new')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('group_queue', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('queue_id')->constrained()->cascadeOnDelete();
            $table->boolean('receives_alerts')->default(true);
            $table->primary(['group_id', 'queue_id']);
        });

        Schema::create('mail_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_account_id')->constrained()->cascadeOnDelete();
            $table->string('address')->unique();
            $table->foreignId('queue_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_aliases');
        Schema::dropIfExists('group_queue');
        Schema::dropIfExists('queues');
        Schema::dropIfExists('mail_accounts');
        Schema::dropIfExists('signatures');
        Schema::dropIfExists('group_user');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('settings');
    }
};
