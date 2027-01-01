<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bell schedule. Fridays are usually shorter in Pakistan, so periods may be day-specific.
        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('number');           // 1..9
            $table->string('name', 30);                      // "Period 1", "Break"
            $table->unsignedTinyInteger('day_of_week')->nullable(); // NULL = all days; 5 = Friday override
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->index(['school_id', 'day_of_week', 'number']);
        });

        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');      // 1 = Monday ... 6 = Saturday (ISO)
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['section_id', 'day_of_week', 'period_id'], 'timetable_slot_unique');
            // "Which periods does this teacher have today?" / "Who is free in period 3?"
            $table->index(['school_id', 'day_of_week', 'period_id', 'staff_id'], 'timetable_staff_lookup');
        });

        // Morning substitute board: cover an absent teacher's period with a free teacher.
        Schema::create('proxy_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->foreignId('timetable_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();  // denormalised for clash check
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('absent_staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('substitute_staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('notes', 150)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['timetable_entry_id', 'date']);                            // one cover per slot
            $table->unique(['substitute_staff_id', 'date', 'period_id'], 'proxy_no_double_booking');
            $table->index(['school_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proxy_assignments');
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('periods');
    }
};
