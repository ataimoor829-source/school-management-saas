<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Arrears model: when month N is generated, every open challan of the family is
 * closed with status `carried_forward`, its balance is copied into the new
 * challan as an `arrears` line, and carried_forward_to_id points at the new one.
 * So a family always has at most ONE open challan to pay, and the outstanding
 * balance of a family = SUM(balance) of its open challans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challan_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('billing_month');                   // always the 1st of the month
            $table->string('scope', 10);                     // school | class | section | family
            $table->foreignId('school_class_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 20)->default('pending'); // pending|processing|completed|failed
            $table->uuid('job_batch_id')->nullable();         // Bus::batch() id (job_batches.id)
            $table->unsignedInteger('expected_count')->default(0);
            $table->unsignedInteger('generated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0); // already had a challan for the month
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('pdf_path')->nullable();          // combined print-ready PDF on R2
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'billing_month']);
        });

        Schema::create('fee_challans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            // Set only when the school bills per student instead of per family.
            $table->foreignId('student_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('challan_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('challan_no', 30);
            $table->string('type', 20)->default('monthly');  // monthly|admission|ad_hoc|opening_balance
            $table->date('billing_month')->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->date('valid_until')->nullable();         // bank won't accept after this date

            // Amounts (whole PKR). total = current_charges - discount + arrears + late_fee
            $table->unsignedInteger('current_charges')->default(0);
            $table->unsignedInteger('discount_amount')->default(0);
            $table->unsignedInteger('arrears_amount')->default(0);
            $table->unsignedInteger('late_fee_amount')->default(0);
            $table->unsignedInteger('total_amount')->default(0);
            $table->unsignedInteger('paid_amount')->default(0);
            // Remaining due on THIS challan (0 once paid or carried forward).
            $table->unsignedInteger('balance')->default(0);

            $table->string('status', 20)->default('unpaid'); // unpaid|partial|paid|overdue|carried_forward|cancelled
            $table->foreignId('carried_forward_to_id')->nullable()->constrained('fee_challans')->nullOnDelete();
            $table->unsignedInteger('carried_forward_amount')->default(0);
            $table->timestamp('paid_at')->nullable();        // when balance first reached 0

            // Prevents duplicate monthly challans: "2026-12:F:42" / "2026-12:S:118".
            // Set by FeeChallanService for monthly challans; NULLed on cancel so it can be regenerated.
            $table->string('dedupe_key', 40)->nullable();

            $table->timestamp('printed_at')->nullable();
            $table->unsignedSmallInteger('print_count')->default(0);
            $table->timestamp('reminder_sent_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'challan_no']);
            $table->unique(['school_id', 'dedupe_key']);
            $table->index(['school_id', 'family_id', 'status']);
            $table->index(['school_id', 'status', 'due_date']);    // overdue sweeps, defaulter lists
            $table->index(['school_id', 'billing_month', 'status']);
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('fee_challan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_challan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->restrictOnDelete(); // NULL for family-level lines (arrears)
            $table->foreignId('fee_head_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fee_concession_id')->nullable()->constrained()->nullOnDelete();
            $table->string('line_type', 20);                 // charge|discount|arrears|late_fee|adjustment
            $table->string('description', 150);              // "Tuition Fee - Dec 2026", "2nd sibling 10%"
            $table->string('description_ur', 150)->nullable();
            $table->integer('amount');                       // signed: discounts are negative
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['fee_challan_id', 'sort_order']);
            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'fee_head_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_challan_items');
        Schema::dropIfExists('fee_challans');
        Schema::dropIfExists('challan_batches');
    }
};
