<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One receipt per collection. A payment is allocated to one or more challans
        // (oldest first); any excess stays as family advance (unallocated_amount).
        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('family_id')->constrained()->restrictOnDelete();
            $table->string('receipt_no', 30);
            $table->unsignedInteger('amount');
            $table->unsignedInteger('allocated_amount')->default(0);
            $table->unsignedInteger('unallocated_amount')->default(0); // advance / credit
            $table->string('method', 20)->default('cash');   // cash|bank_deposit|bank_transfer|jazzcash|easypaisa|cheque
            $table->string('reference_no', 60)->nullable();  // bank stamp no., TID, cheque no.
            $table->date('paid_on');
            $table->timestamp('received_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payer_name', 100)->nullable();
            $table->string('notes')->nullable();
            // Idempotency key generated on the device: offline-collected payments synced
            // twice are stored once.
            $table->uuid('client_uuid')->nullable();
            $table->timestamp('receipt_sent_at')->nullable(); // WhatsApp receipt dispatched
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'receipt_no']);
            $table->unique(['school_id', 'client_uuid']);
            $table->index(['school_id', 'paid_on', 'method']);   // daily collection report
            $table->index(['school_id', 'family_id']);
            $table->index(['school_id', 'received_by', 'paid_on']); // per-clerk cash reconciliation
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('fee_payment_id')->constrained()->restrictOnDelete(); // payments are voided, never deleted
            $table->foreignId('fee_challan_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->unique(['fee_payment_id', 'fee_challan_id']);
            $table->index(['school_id', 'fee_challan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('fee_payments');
    }
};
