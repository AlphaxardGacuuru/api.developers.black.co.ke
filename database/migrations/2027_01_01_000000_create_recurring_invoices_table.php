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
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->onUpdate('cascade')
                ->onDelete('cascade');
            $table->string('frequency');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('next_issue_date');
            // Periods since the start date, issued or skipped while paused
            $table->unsignedInteger('periods_passed')->default(0);
            $table->unsignedSmallInteger('due_in_days')->default(30);
            $table->boolean('has_withholding_tax')->default(false);
            $table->unsignedBigInteger('total')->default(0);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('recurring_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_invoice_id')
                ->constrained('recurring_invoices')
                ->onUpdate('cascade')
                ->onDelete('cascade');
            $table->string('item')->default('');
            $table->string('description', 500);
            $table->integer('quantity');
            $table->unsignedBigInteger('rate');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('recurring_invoice_id')
                ->nullable()
                ->after('user_id')
                ->constrained('recurring_invoices')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_invoice_id');
        });

        Schema::dropIfExists('recurring_invoice_items');
        Schema::dropIfExists('recurring_invoices');
    }
};
