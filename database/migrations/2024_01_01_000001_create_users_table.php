<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add profile fields to the existing GMVCC users table.
     *
     * This migration preserves all existing users and data.
     */
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'employee_number')) {
                $table->string('employee_number', 100)->nullable()->after('student_id');
            }

            if (!Schema::hasColumn('users', 'contact_number')) {
                $table->string('contact_number', 50)->nullable()->after('employee_number');
            }
        });

        /*
         * Existing staff records currently use student_id values
         * such as ADMIN-001, LIB-001 and AST-001.
         *
         * Copy those values into employee_number so existing
         * staff accounts immediately have an employee number.
         *
         * The original student_id values are NOT deleted.
         */
        DB::table('users')
            ->whereIn('role', ['admin', 'librarian', 'assistant'])
            ->whereNull('employee_number')
            ->whereNotNull('student_id')
            ->update([
                'employee_number' => DB::raw('student_id'),
            ]);
    }

    /**
     * Reverse the migration.
     *
     * Existing users and their original data are preserved.
     */
    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'contact_number')) {
                $table->dropColumn('contact_number');
            }

            if (Schema::hasColumn('users', 'employee_number')) {
                $table->dropColumn('employee_number');
            }
        });
    }
};