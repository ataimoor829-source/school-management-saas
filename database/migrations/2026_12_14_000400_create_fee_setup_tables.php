<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_heads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);                      // Tuition Fee, Admission Fee, Annual Charges, Transport, Lab, Exam
            $table->string('name_ur', 60)->nullable();
            $table->string('code', 20);                      // TUITION, ADMISSION, ANNUAL, TRANSPORT, LAB ...
            $table->string('frequency', 20)->default('monthly'); // monthly|annual|one_time|ad_hoc
            // Months (1-12) in which annual/periodic heads are billed, e.g. [4] for April.
            $table->json('billing_months')->nullable();
            $table->boolean('is_discountable')->default(true); // sibling/concession % applies?
            $table->boolean('is_system')->default(false);    // seeded heads that code relies on
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'code']);
        });

        // Default amount of each fee head per class (per academic session).
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->unique(['academic_session_id', 'school_class_id', 'fee_head_id'], 'fee_structures_unique');
            $table->index(['school_id', 'academic_session_id']);
        });

        // Optional/per-student heads (lab, computer, hostel) or per-student amount overrides.
        Schema::create('student_fee_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->date('starts_on')->nullable();          // first billing month
            $table->date('ends_on')->nullable();            // last billing month
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
            $table->index(['student_id', 'fee_head_id']);
        });

        // Automatic sibling discount: 2nd child 10%, 3rd+ child 15%, etc.
        // Children are ranked within a family by class level (eldest = 1st, pays full).
        Schema::create('sibling_discount_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('sibling_position'); // 2 = second child; highest rule applies to all later children
            $table->string('discount_type', 10);             // percentage | fixed
            $table->unsignedInteger('value');                // % (0-100) or PKR
            $table->foreignId('fee_head_id')->nullable()->constrained()->restrictOnDelete(); // NULL = tuition only
            $table->timestamps();

            $table->unique(['school_id', 'sibling_position', 'fee_head_id'], 'sibling_rules_unique');
        });

        // Manual concessions: staff child, orphan, merit, need-based, principal's discretion.
        Schema::create('fee_concessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('fee_head_id')->nullable()->constrained()->restrictOnDelete(); // NULL = tuition
            $table->string('reason', 20);                    // sibling|staff_child|merit|need|orphan|other
            $table->string('discount_type', 10);             // percentage | fixed
            $table->unsignedInteger('value');
            $table->boolean('replaces_sibling_discount')->default(true); // don't stack with automatic sibling rule
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['school_id', 'student_id', 'is_active']);
            $table->index(['school_id', 'family_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_concessions');
        Schema::dropIfExists('sibling_discount_rules');
        Schema::dropIfExists('student_fee_items');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_heads');
    }
};
