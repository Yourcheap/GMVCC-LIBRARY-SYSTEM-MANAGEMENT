<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The legacy database already contains these support tables:
         * - questions
         * - announcements
         * - activity_logs
         *
         * Each table is therefore created only when it does not already
         * exist. Existing records are preserved.
         */

        if (!Schema::hasTable('questions')) {
            Schema::create('questions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->index();

                $table->string('category')->default('General');
                $table->string('subject')->nullable();
                $table->text('message');

                $table->string('attachment')->nullable();

                $table->enum('status', [
                    'New',
                    'Open',
                    'Pending',
                    'Answered',
                    'Closed',
                ])->default('New');

                $table->unsignedInteger('answered_by')->nullable()->index();
                $table->text('answer')->nullable();
                $table->dateTime('answered_at')->nullable();

                $table->timestamps();
            });
        }

        if (!Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();

                $table->string('title');
                $table->text('content');

                $table->enum('priority', [
                    'low',
                    'normal',
                    'high',
                ])->default('normal');

                $table->enum('status', [
                    'draft',
                    'published',
                    'archived',
                ])->default('published');

                $table->unsignedInteger('created_by')->nullable()->index();

                $table->dateTime('published_at')->nullable();
                $table->dateTime('expires_at')->nullable();

                $table->timestamps();
            });
        }

        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();

                $table->unsignedInteger('log_id')->nullable()->index();
                $table->unsignedInteger('user_id')->nullable()->index();

                $table->string('action');
                $table->text('description')->nullable();
                $table->string('ip_address', 45)->nullable();

                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        /*
         * Do not automatically drop these tables.
         * Existing support records must be preserved.
         */
    }
};
