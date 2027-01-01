<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->date('given_on');
            $table->unsignedInteger('monthly_installment')->nullable(); // NULL = recover in full next payroll
            $table->unsignedInteger('recovered_amount')->default(0);
            $table->string('status', 20)->default('outstanding');       // outstanding|partially_recovered|recovered|written_off
            $table->string('reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'staff_id', 'status']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('month');                           // 1st of the month
            $table->unsignedTinyInteger('working_days');     // excl. Sundays & holidays
            $table->string('status', 20)->default('draft');  // draft|finalized|paid
            $table->unsignedBigInteger('total_gross')->default(0);
            $table->unsignedBigInteger('total_deductions')->default(0);
            $table->unsignedBigInteger('total_net')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'month']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('base_salary');          // snapshot at run time
            $table->unsignedTinyInteger('working_days');
            $table->decimal('unpaid_leave_days', 4, 1)->default(0); // half days allowed
            $table->unsignedInteger('leave_deduction')->default(0);
            $table->unsignedInteger('advance_deduction')->default(0);
            $table->unsignedInteger('allowances')->default(0);
            $table->unsignedInteger('other_deductions')->default(0);
            $table->unsignedInteger('net_salary');
            $table->string('payment_method', 20)->nullable(); // cash | bank_transfer
            $table->date('paid_on')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'staff_id']);
            $table->index(['school_id', 'staff_id']);
        });

        Schema::create('salary_advance_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('salary_advance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->unique(['salary_advance_id', 'payroll_item_id'], 'advance_recovery_unique');
            $table->index('school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_advance_recoveries');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('salary_advances');
    }
};
