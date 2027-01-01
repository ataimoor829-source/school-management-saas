<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);                      // "Primary", "Matric (BISE Lahore)"
            $table->unsignedTinyInteger('pass_percentage')->default(33);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('grading_scale_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 5);                      // A+, A, B, C, D, E, F
            $table->decimal('min_percentage', 5, 2);         // inclusive
            $table->decimal('max_percentage', 5, 2);         // inclusive
            $table->string('remarks_en', 100)->nullable();   // "Outstanding"
            $table->string('remarks_ur', 100)->nullable();   // "شاندار"
            $table->timestamps();

            $table->unique(['grading_scale_id', 'grade']);
            $table->index(['grading_scale_id', 'min_percentage']);
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('grading_scale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);                      // "December Monthly Test", "Mid-Term 2026"
            $table->string('name_ur', 60)->nullable();
            $table->string('type', 20);                      // monthly_test|mid_term|final|other
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('result_date')->nullable();
            $table->string('status', 20)->default('draft');  // draft|marks_entry|published
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'academic_session_id', 'type']);
        });

        // A paper: subject X for class Y in exam Z, with its max marks.
        Schema::create('exam_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('total_marks');
            $table->unsignedSmallInteger('passing_marks')->nullable();
            $table->date('paper_date')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'school_class_id', 'subject_id'], 'exam_subjects_unique');
            $table->index('school_id');
        });

        Schema::create('exam_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('obtained_marks', 6, 2)->nullable(); // allows half marks; NULL = not entered
            $table->boolean('is_absent')->default(false);
            $table->string('remarks', 150)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_subject_id', 'student_id']);
            $table->index(['school_id', 'student_id']);
        });

        // Computed per student per exam: totals, grade, positions and bilingual remarks.
        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('total_obtained', 8, 2)->default(0);
            $table->unsignedInteger('total_marks')->default(0);
            $table->decimal('percentage', 5, 2)->default(0);
            $table->string('grade', 5)->nullable();
            $table->boolean('is_pass')->default(false);
            $table->unsignedSmallInteger('class_position')->nullable();
            $table->unsignedSmallInteger('section_position')->nullable();
            $table->unsignedSmallInteger('days_present')->nullable();
            $table->unsignedSmallInteger('days_total')->nullable();
            $table->text('teacher_remarks_en')->nullable();
            $table->text('teacher_remarks_ur')->nullable();  // utf8mb4 Urdu (Nastaliq rendered in PDF)
            $table->text('principal_remarks_en')->nullable();
            $table->text('principal_remarks_ur')->nullable();
            $table->string('report_card_path')->nullable();  // cached PDF on R2
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
            $table->index(['exam_id', 'school_class_id', 'percentage'], 'exam_results_ranking');
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_results');
        Schema::dropIfExists('exam_marks');
        Schema::dropIfExists('exam_subjects');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('grade_bands');
        Schema::dropIfExists('grading_scales');
    }
};
