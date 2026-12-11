<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('stored_path')->nullable();
            $table->string('status')->default('uploaded');
            $table->string('date_format')->default('Y-m-d');
            $table->json('column_map')->nullable();
            $table->json('options')->nullable();
            $table->json('summary')->nullable();
            $table->boolean('overwrite_blanks')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('member_claim_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('token_hash')->unique();
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->string('purpose')->default('claim');
            $table->timestamps();
        });

        Schema::create('membership_documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_key');
            $table->string('version');
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('url')->nullable();
            $table->boolean('required_for_renewal')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['document_key', 'version']);
        });

        Schema::create('member_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('membership_renewal_id')->constrained('membership_renewals')->cascadeOnDelete();
            $table->string('state')->default('draft');
            $table->timestamp('details_confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('method')->nullable();
            $table->foreignId('administered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('confirmation_note')->nullable();
            $table->unsignedInteger('donation_minor')->default(0);
            $table->timestamps();

            $table->unique(['member_id', 'membership_renewal_id'], 'member_renewal_period_unique');
        });

        Schema::create('member_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('member_renewal_id')->nullable()->constrained('member_renewals')->cascadeOnDelete();
            $table->foreignId('membership_document_id')->nullable()->constrained('membership_documents')->nullOnDelete();
            $table->string('document_key');
            $table->string('document_version');
            $table->timestamp('acknowledged_at');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method');
            $table->string('confirmation_note')->nullable();
            $table->timestamps();

            $table->unique(['member_renewal_id', 'document_key', 'document_version'], 'ack_renewal_document_unique');
        });

        Schema::create('member_communication_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('purpose');
            $table->boolean('granted')->default(false);
            $table->string('version')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['member_id', 'purpose']);
        });

        Schema::create('membership_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('member_renewal_id')->constrained('member_renewals')->cascadeOnDelete();
            $table->string('checkout_reference')->unique();
            $table->string('provider_checkout_id')->nullable()->index();
            $table->unsignedInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status')->default('pending');
            $table->text('hosted_url')->nullable();
            $table->string('provider_transaction_id')->nullable();
            $table->string('provider_status')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('membership_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('member_renewal_id')->nullable()->constrained('member_renewals')->nullOnDelete();
            $table->foreignId('membership_checkout_id')->nullable()->constrained('membership_checkouts')->nullOnDelete();
            $table->string('kind');
            $table->string('method');
            $table->integer('amount_minor');
            $table->string('currency', 3);
            $table->string('status');
            $table->string('reference')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('membership_payment_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_payment_id')->constrained('membership_payments')->cascadeOnDelete();
            $table->integer('amount_minor');
            $table->string('reason');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_payment_adjustments');
        Schema::dropIfExists('membership_payments');
        Schema::dropIfExists('membership_checkouts');
        Schema::dropIfExists('member_communication_preferences');
        Schema::dropIfExists('member_acknowledgements');
        Schema::dropIfExists('member_renewals');
        Schema::dropIfExists('membership_documents');
        Schema::dropIfExists('member_claim_tokens');
        Schema::dropIfExists('member_imports');
    }
};
