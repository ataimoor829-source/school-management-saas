<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // English/Urdu WhatsApp templates with {placeholders}.
        // school_id NULL = platform default, overridable per school.
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 20);                      // fee_reminder|payment_receipt|absence_alert|custom
            $table->string('locale', 5);                     // en | ur
            $table->string('name', 60);
            $table->text('body');                            // "Dear {father_name}, fee of {amount} is due on {due_date}..."
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'type', 'locale', 'name'], 'message_templates_unique');
        });

        // The clerk's dispatch queue for wa.me deep links (no paid API). Status is
        // confirmed by the clerk since a deep link can't report delivery.
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->date('queue_date');                      // the day's dispatch list
            $table->string('recipient_phone', 15);           // 923001234567
            $table->string('recipient_name', 100)->nullable();
            $table->foreignId('family_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->nullableMorphs('related');                // FeeChallan | FeePayment | StudentAttendance
            $table->string('locale', 5)->default('ur');
            $table->text('body');                             // rendered text (what was sent)
            $table->string('status', 10)->default('queued'); // queued|opened|sent|skipped
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'queue_date', 'type', 'status'], 'wa_queue_idx');
            $table->index(['school_id', 'family_id']);
        });

        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);                      // families_students | classes | opening_arrears | staff
            $table->string('original_filename');
            $table->string('file_path');                     // R2 object key
            $table->string('status', 20)->default('pending'); // pending|validating|validated|importing|completed|failed
            $table->json('column_mapping')->nullable();      // spreadsheet column -> field
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('errors')->nullable();              // [{row: 12, field: 'cnic', message: '...'}]
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'created_at']);
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('type', 30)->default('full');     // full | students | fees | attendance
            $table->string('format', 5)->default('xlsx');    // xlsx | csv (zip)
            $table->string('status', 20)->default('pending');
            $table->string('file_path')->nullable();
            $table->timestamp('expires_at')->nullable();     // signed download link lifetime
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('data_imports');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('message_templates');
    }
};
