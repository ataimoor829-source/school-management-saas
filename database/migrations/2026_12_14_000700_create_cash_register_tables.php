<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);                      // Fee Collection, Generator Fuel, Stationery, Utility Bills, Tea, Maintenance
            $table->string('name_ur', 60)->nullable();
            $table->string('direction', 3);                  // in | out
            $table->string('code', 30)->nullable();          // FEE_COLLECTION, SALARY, SALARY_ADVANCE (system categories)
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'direction', 'name']);
            $table->unique(['school_id', 'code']);
        });

        // Every cash movement. Fee collections in cash post here automatically
        // (fee_payment_id); salaries/advances paid in cash post via payroll.
        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('entry_date');
            $table->string('direction', 3);                  // in | out
            $table->foreignId('cash_category_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->string('description')->nullable();
            $table->string('party_name', 100)->nullable();   // paid to / received from
            $table->string('reference_no', 60)->nullable();  // bill / voucher no.
            $table->string('attachment_path')->nullable();   // photo of the bill (R2)
            $table->foreignId('fee_payment_id')->nullable()->constrained()->restrictOnDelete();
            // Polymorphic link for payroll items / salary advances.
            $table->nullableMorphs('source');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_uuid')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'client_uuid']);
            $table->unique('fee_payment_id');
            $table->index(['school_id', 'entry_date', 'direction']);
            $table->index(['school_id', 'cash_category_id', 'entry_date']);
        });

        // Afternoon closing: opening + in - out = expected; physical count recorded vs expected.
        Schema::create('cash_register_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->integer('opening_balance');              // previous day's closing
            $table->unsignedInteger('total_in')->default(0);
            $table->unsignedInteger('total_out')->default(0);
            $table->integer('expected_closing');
            $table->integer('counted_cash')->nullable();     // physically counted
            $table->integer('variance')->nullable();         // counted - expected
            $table->unsignedInteger('handed_to_owner')->default(0); // cash taken home / banked by owner
            $table->integer('closing_balance')->nullable();  // carried to next day's opening
            $table->string('notes')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();      // NULL = day still open
            $table->timestamps();

            $table->unique(['school_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_register_days');
        Schema::dropIfExists('cash_entries');
        Schema::dropIfExists('cash_categories');
    }
};
