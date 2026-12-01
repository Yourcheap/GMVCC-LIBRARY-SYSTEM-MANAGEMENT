<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The students table was partially created by an earlier
         * migration attempt. If it already exists, leave it untouched.
         *
         * The legacy users table uses `user_id` as its primary key,
         * so this migration does not create a foreign key from
         * students.user_id to users.id.
         */
        if (!Schema::hasTable('students')) {
            Schema::create('students', function (Blueprint $table) {
                $table->id();

                // Reference to legacy users.user_id.
                $table->unsignedInteger('user_id')->index();

                $table->string('student_id')->unique();
                $table->string('tc_number')->unique();

                $table->string('course')->nullable();
                $table->string('year_level')->nullable();
                $table->string('section')->nullable();

                $table->string('contact_number')->nullable();
                $table->string('photo')->nullable();

                $table->unsignedInteger(
                    'community_service_hours_required'
                )->default(0);

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        /*
         * The table may contain data created during the migration
         * process. Do not automatically delete it.
         */
    }
};