<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'employee_number')) {
                $table->string('employee_number', 100)
                    ->nullable()
                    ->after('student_id');
            }

            if (!Schema::hasColumn('users', 'contact_number')) {
                $table->string('contact_number', 50)
                    ->nullable()
                    ->after('employee_number');
            }
        });

        /*
         * Preserve the existing staff identifiers by copying them
         * into the new employee_number field.
         */
        DB::table('users')
            ->whereIn('role', ['admin', 'librarian', 'assistant'])
            ->whereNull('employee_number')
            ->whereNotNull('student_id')
            ->update([
                'employee_number' => DB::raw('student_id'),
            ]);
    }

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