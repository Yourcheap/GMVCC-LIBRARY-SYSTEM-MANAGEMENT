<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announcements')) {
            return;
        }

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->longText('content');

            /*
             * Optional image attached to the announcement.
             * Example: announcements/photo.jpg
             */
            $table->string('image')->nullable();

            $table->enum('priority', [
                'low',
                'normal',
                'high',
            ])->default('normal');

            $table->enum('status', [
                'draft',
                'published',
                'archived',
            ])->default('draft');

            $table->unsignedBigInteger('created_by')->nullable();

            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('published_at');
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};