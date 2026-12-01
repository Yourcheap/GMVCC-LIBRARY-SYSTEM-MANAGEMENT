<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The legacy database already contains a penalties table.
         * Leave it untouched so existing penalty records are preserved.
         *
         * The legacy table uses:
         * - penalty_id as its primary key
         * - user_id for the student/user
         * - transaction_id for the borrowing transaction
         * - cs_status for community-service status
         *
         * Do not replace or alter the existing table here.
         */
        if (!Schema::hasTable('penalties')) {
            Schema::create('penalties', function (Blueprint $table) {
                $table->id();
                $table->string('penalty_id')->unique();

                $table->unsignedBigInteger('student_id');
                $table->unsignedBigInteger('borrowing_id')->nullable();

                $table->enum('penalty_type', [
                    'fine',
                    'community_service',
                ]);

                $table->text('reason')->nullable();

                $table->unsignedInteger('overdue_days')->default(0);
                $table->unsignedInteger('grace_days_applied')->default(0);

                $table->date('effective_due_date')->nullable();

                $table->decimal('fine_amount', 10, 2)->nullable();
                $table->decimal('amount_paid', 10, 2)->default(0);
                $table->decimal('remaining_balance', 10, 2)->nullable();

                $table->unsignedInteger('assigned_hours')->nullable();
                $table->unsignedInteger('completed_hours')->default(0);
                $table->unsignedInteger('remaining_hours')->nullable();

                $table->date('assigned_date');
                $table->date('completion_deadline')->nullable();

                $table->unsignedBigInteger('assigned_by');

                $table->enum('payment_status', [
                    'unpaid',
                    'partially_paid',
                    'paid',
                    'waived',
                    'cancelled',
                ])->nullable();

                $table->enum('status', [
                    'pending',
                    'in_progress',
                    'completed',
                    'cancelled',
                ])->default('pending');

                $table->text('remarks')->nullable();

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        /*
         * Do not automatically drop the penalties table.
         * Existing penalty records must be preserved.
         */
    }
};
