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
        Schema::table('loans', function (Blueprint $table) {
            $table->index(['status', 'due_date'], 'loans_status_due_date_index');
            $table->index(['user_id', 'status'], 'loans_user_id_status_index');
            $table->index(['status', 'created_at'], 'loans_status_created_at_index');
            $table->index('created_at', 'loans_created_at_index');
        });

        Schema::table('book_copies', function (Blueprint $table) {
            $table->index(['book_id', 'status'], 'book_copies_book_id_status_index');
        });

        Schema::table('books', function (Blueprint $table) {
            $table->index('created_at', 'books_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropIndex('loans_status_due_date_index');
            $table->dropIndex('loans_user_id_status_index');
            $table->dropIndex('loans_status_created_at_index');
            $table->dropIndex('loans_created_at_index');
        });

        Schema::table('book_copies', function (Blueprint $table) {
            $table->dropIndex('book_copies_book_id_status_index');
        });

        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex('books_created_at_index');
        });
    }
};
