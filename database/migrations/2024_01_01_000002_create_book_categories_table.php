<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /*
         * The existing GMVCC database already has a legacy
         * `categories` table containing library category data.
         *
         * Do NOT create a second category table when the legacy
         * `categories` table is present.
         *
         * Only create `book_categories` when neither table exists.
         */
        if (
            !Schema::hasTable('book_categories') &&
            !Schema::hasTable('categories')
        ) {
            Schema::create('book_categories', function (Blueprint $table) {
                $table->id();

                // Category information
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();

                // Category appearance
                $table->string('icon')->nullable();
                $table->string('color')->default('#ABD2FA');

                // Display and publishing
                $table->unsignedInteger('display_order')->default(0);
                $table->boolean('is_published')->default(true);

                // Archive information
                $table->timestamp('archived_at')->nullable();

                // Borrowing grace period
                $table->unsignedInteger('grace_days')->nullable();

                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        /*
         * Only remove `book_categories`.
         *
         * The existing legacy `categories` table is NEVER touched.
         */
        if (Schema::hasTable('book_categories')) {
            Schema::dropIfExists('book_categories');
        }
    }
};
