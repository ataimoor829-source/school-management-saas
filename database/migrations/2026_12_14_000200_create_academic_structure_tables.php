<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 20);                      // 2026-27
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->index(['school_id', 'is_current']);
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('employee_code', 20)->nullable();
            $table->string('name', 100);
            $table->string('name_ur', 100)->nullable();
            $table->string('father_or_husband_name', 100)->nullable();
            $table->char('cnic', 13)->nullable();            // digits only
            $table->string('gender', 10)->nullable();
            $table->string('phone', 15)->nullable();
            $table->string('whatsapp_number', 15)->nullable();
            $table->string('designation', 60)->nullable();   // Teacher, Coordinator, Peon, Guard
            $table->string('staff_type', 20)->default('teaching'); // teaching | non_teaching
            $table->string('qualification', 100)->nullable();
            $table->date('joining_date')->nullable();
            $table->date('leaving_date')->nullable();
            $table->unsignedInteger('base_salary')->default(0);    // PKR / month
            $table->string('bank_account_number', 40)->nullable();
            $table->string('address')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_id', 'employee_code']);
            $table->index(['school_id', 'is_active', 'staff_type']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('staff_id')->references('id')->on('staff')->nullOnDelete();
        });

        // Named school_classes because `Class` is reserved in PHP (model: SchoolClass).
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 50);                      // Playgroup, Nursery, Prep, Class 1 .. Class 10
            $table->string('name_ur', 50)->nullable();
            $table->smallInteger('level');                   // ordering & promotion: PG=-2, Nur=-1, Prep=0, 1..10
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->index(['school_id', 'level']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);                      // A, B, Blue, Boys
            $table->foreignId('class_teacher_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('room', 20)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_class_id', 'name']);
            $table->index(['school_id', 'is_active']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);                      // English, Urdu, Maths, Islamiat, Pak Studies
            $table->string('name_ur', 60)->nullable();
            $table->string('code', 10)->nullable();
            $table->boolean('is_rtl')->default(false);       // Urdu / Arabic papers render RTL
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('class_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('default_total_marks')->default(100);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['school_class_id', 'subject_id']);
            $table->index('school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subjects');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('school_classes');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['staff_id']));
        Schema::dropIfExists('staff');
        Schema::dropIfExists('academic_sessions');
    }
};
