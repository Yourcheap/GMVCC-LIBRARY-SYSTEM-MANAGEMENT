<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateVisitorLogsTable extends Migration
{
    public function up(): void
    {
        /*
         * The existing GMVCC database already contains a `visitors`
         * table that stores visitor log records.
         *
         * The Laravel application uses `visitor_logs` as its newer
         * table name, but we must preserve the existing `visitors`
         * table and its data.
         *
         * Therefore, do not automatically create a second visitor
         * table here. The VisitorLog model will be adapted to the
         * existing legacy `visitors` table.
         */

        if (!Schema::hasTable('visitors') && !Schema::hasTable('visitor_logs')) {
            Schema::create('visitor_logs', function (Blueprint $table) {
                $table->id();

                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('purpose')->nullable();
                $table->string('contact_number')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamp('visited_at')->useCurrent();

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        /*
         * Never delete the existing legacy `visitors` table.
         *
         * If a new `visitor_logs` table was created by this migration,
         * it may be removed during rollback.
         */
        if (Schema::hasTable('visitor_logs')) {
            Schema::dropIfExists('visitor_logs');
        }
    }
}
