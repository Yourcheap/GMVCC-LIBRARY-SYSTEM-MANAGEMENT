<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The legacy database already contains a borrowings table.
         * Leave it untouched so existing borrowing records are preserved.
         *
         * The legacy table uses:
         * - transaction_id as its primary key
         * - user_id for the borrower
         * - borrowed_date / return_date
         *
         * Therefore, do not attempt to replace or alter the existing table.
         */
        if (!Schema::hasTable('borrowings')) {
            Schema::create('borrowings', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_id')->unique();

                // References the students table/application student record.
                $table->unsignedBigInteger('student_id');

                $table->unsignedInteger('book_id')->index();
                $table->unsignedInteger('processed_by')->nullable()->index();

                $table->dateTime('borrowed_at');
                $table->date('due_date');
                $table->dateTime('returned_at')->nullable();

                $table->enum('status', [
                    'borrowed',
                    'overdue',
                    'returned',
                    'lost',
                    'cancelled',
                ])->default('borrowed');

                $table->unsignedInteger('renewal_count')->default(0);
                $table->text('remarks')->nullable();

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        /*
         * Do not automatically drop the borrowings table.
         * Existing library transaction records must be preserved.
         */
    }
};
