<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('erased_at')->nullable();
        });

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('received_on');
            $table->string('verification_status')->default('unverified');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->text('due_adjustment_reason')->nullable();
            $table->string('status')->default('open');
            $table->date('completed_on')->nullable();
            $table->timestamps();
        });

        Schema::create('privacy_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('privacy_request_id')->constrained('privacy_requests')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('privacy_retention_rules', function (Blueprint $table) {
            $table->id();
            $table->string('category');
            $table->string('clock_event');
            $table->unsignedInteger('days');
            $table->boolean('enabled')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('privacy_retention_holds', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('reason');
            $table->foreignId('privacy_request_id')->nullable()->constrained('privacy_requests')->nullOnDelete();
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('privacy_retention_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('category');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('decision');
            $table->text('justification');
            $table->foreignId('reviewer_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('privacy_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('privacy_request_id')->nullable()->constrained('privacy_requests')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stored_path');
            $table->json('manifest');
            $table->json('redactions')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('disclosed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('erasure_markers', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('action');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erasure_markers');
        Schema::dropIfExists('privacy_exports');
        Schema::dropIfExists('privacy_retention_decisions');
        Schema::dropIfExists('privacy_retention_holds');
        Schema::dropIfExists('privacy_retention_rules');
        Schema::dropIfExists('privacy_request_events');
        Schema::dropIfExists('privacy_requests');
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('erased_at');
        });
    }
};
