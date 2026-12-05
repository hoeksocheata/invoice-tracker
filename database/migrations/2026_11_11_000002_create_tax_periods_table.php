<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_periods', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique();                 // YYYY-MM
            $table->decimal('exchange_rate', 10, 2);              // VAT / sale / purchase / WHT / PPT
            $table->decimal('payroll_rate', 10, 2);               // TOS / fringe benefit
            $table->decimal('input_credit_prev', 14, 0)->default(0); // VAT box 05 (KHR)
            $table->boolean('rates_confirmed')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_entries', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->index();
            $table->string('code')->nullable();                   // BP-002
            $table->string('name');
            $table->string('nationality')->nullable();
            $table->string('position')->nullable();
            $table->decimal('basic_salary', 10, 2)->default(0);   // USD
            $table->decimal('deduction', 10, 2)->nullable();      // USD, null = default (24,000 KHR / payroll rate)
            $table->decimal('bonus', 10, 2)->default(0);
            $table->decimal('seniority', 10, 2)->default(0);
            $table->unsignedTinyInteger('spouse')->default(0);    // 0 / 1
            $table->unsignedTinyInteger('children')->default(0);
            $table->decimal('fringe_usd', 10, 2)->default(0);     // fringe benefit paid this month
            $table->string('fringe_desc')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_entries');
        Schema::dropIfExists('tax_periods');
    }
};
