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
         * The GMVCC library database already contains a legacy
         * `books` table with existing book records.
         *
         * Do NOT replace or alter that table automatically.
         */
        if (!Schema::hasTable('books')) {
            Schema::create('books', function (Blueprint $table) {
                $table->id();

                // Book identification
                $table->string('accession_number')->unique();
                $table->string('isbn')->nullable();
                $table->string('title');
                $table->string('author')->nullable();
                $table->string('publisher')->nullable();
                $table->unsignedSmallInteger('publication_year')->nullable();

                // Book category
                // No foreign key is used because the existing GMVCC
                // database uses the legacy `categories` table.
                $table->unsignedInteger('category_id')->nullable()->index();

                // Book information
                $table->string('material_type')->nullable();
                $table->text('description')->nullable();
                $table->string('cover_image')->nullable();
                $table->string('shelf_location')->nullable();

                // Copies
                $table->unsignedInteger('total_copies')->default(1);
                $table->unsignedInteger('available_copies')->default(1);

                // Book status
                $table->enum('status', [
                    'published',
                    'unpublished',
                    'archived',
                ])->default('published');

                // User who created the book record
                // No foreign key because the legacy users table
                // uses `user_id` as its primary key.
                $table->unsignedInteger('created_by')->nullable()->index();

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
         * Do not delete the existing GMVCC `books` table.
         *
         * The migration is intentionally non-destructive because
         * the legacy table may contain existing library records.
         */
    }
};
