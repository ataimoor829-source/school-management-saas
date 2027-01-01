<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A family is the billing account: siblings share one guardian and one ledger.
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('family_code', 20);               // F-00123 (printed on challans)
            $table->string('father_name', 100);
            $table->string('father_name_ur', 100)->nullable();
            $table->char('father_cnic', 13)->nullable();     // 13 digits, no dashes
            $table->string('father_occupation', 100)->nullable();
            $table->string('mother_name', 100)->nullable();
            $table->string('guardian_name', 100)->nullable();       // when not the father
            $table->string('guardian_relation', 30)->nullable();
            $table->string('primary_whatsapp_number', 15);          // 923001234567 (wa.me format)
            $table->string('secondary_phone', 15)->nullable();
            $table->string('address')->nullable();
            $table->string('area', 60)->nullable();                 // Township, Johar Town ...
            $table->string('preferred_language', 5)->default('ur'); // WhatsApp template locale
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_id', 'family_code']);
            $table->index(['school_id', 'father_cnic']);
            $table->index(['school_id', 'primary_whatsapp_number']);
            $table->index(['school_id', 'father_name']);
        });

        Schema::create('transport_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);                      // Route 3 - Model Town
            $table->unsignedInteger('monthly_fee')->default(0);
            $table->string('vehicle_number', 20)->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('driver_phone', 15)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            $table->string('admission_no', 20);
            $table->string('roll_no', 10)->nullable();
            $table->string('name', 100);
            $table->string('name_ur', 100)->nullable();
            $table->string('gender', 10);                    // male | female
            $table->date('date_of_birth')->nullable();
            $table->char('b_form_no', 13)->nullable();       // NADRA child registration no.
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->date('admission_date');
            $table->string('status', 20)->default('active'); // active|left|graduated|struck_off
            $table->date('left_on')->nullable();
            $table->string('leaving_reason')->nullable();
            $table->foreignId('transport_route_id')->nullable()->constrained()->nullOnDelete();
            // Negotiated tuition for this student (overrides the class fee structure).
            $table->unsignedInteger('tuition_fee_override')->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('previous_school', 150)->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_id', 'admission_no']);
            $table->index(['school_id', 'status', 'school_class_id', 'section_id'], 'students_roster_idx');
            $table->index(['school_id', 'family_id']);
            $table->index(['school_id', 'name']);
        });

        // Year-by-year placement history (promotions, report-card lookups for past sessions).
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->string('roll_no', 10)->nullable();
            $table->string('result', 20)->nullable();        // promoted | detained | left
            $table->timestamps();

            $table->unique(['student_id', 'academic_session_id']);
            $table->index(['school_id', 'academic_session_id', 'section_id'], 'enrollments_session_section_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('students');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('families');
    }
};
