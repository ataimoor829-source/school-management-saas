<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One roll call per section per day (also proves attendance was taken).
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('present_count')->default(0);
            $table->unsignedSmallInteger('absent_count')->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedSmallInteger('leave_count')->default(0);
            $table->uuid('client_uuid')->nullable();          // offline (Dexie) idempotency key
            $table->timestamp('recorded_at')->nullable();     // device time when taken (may be offline)
            $table->timestamp('synced_at')->nullable();       // server receipt time
            $table->timestamps();

            $table->unique(['section_id', 'date']);
            $table->unique(['school_id', 'client_uuid']);
            $table->index(['school_id', 'date']);
        });

        // One row per student per day (all students, not just absentees, for clean % reports).
        Schema::create('student_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('attendance_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');                            // denormalised for fast per-student queries
            $table->string('status', 10)->default('present'); // present|absent|late|leave|half_day
            $table->string('remarks', 150)->nullable();
            $table->timestamp('alert_sent_at')->nullable();  // WhatsApp absence alert dispatched
            $table->timestamps();

            $table->unique(['student_id', 'date']);
            $table->index(['attendance_session_id', 'status']);
            $table->index(['school_id', 'date', 'status']);  // today's absentee alert queue
        });

        Schema::create('staff_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10);                    // present|absent|late|leave|half_day
            $table->string('leave_type', 10)->nullable();    // casual|sick|paid|unpaid (unpaid -> payroll deduction)
            $table->time('check_in_at')->nullable();
            $table->time('check_out_at')->nullable();
            $table->string('remarks', 150)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_uuid')->nullable();
            $table->timestamps();

            $table->unique(['staff_id', 'date']);
            $table->unique(['school_id', 'client_uuid']);
            $table->index(['school_id', 'date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');
        Schema::dropIfExists('student_attendances');
        Schema::dropIfExists('attendance_sessions');
    }
};
