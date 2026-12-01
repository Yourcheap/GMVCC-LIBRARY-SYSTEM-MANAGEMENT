<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCacheTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /*
         * These are Laravel infrastructure tables.
         *
         * The existing GMVCC database does not currently contain
         * `cache` or `cache_locks`, so they can be created safely.
         *
         * The existence checks also prevent accidental duplicate
         * table errors if either table already exists.
         */
        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration')->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        /*
         * These are infrastructure tables created by this migration.
         */
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
    }
}
