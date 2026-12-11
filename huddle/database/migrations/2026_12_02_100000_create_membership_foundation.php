<?php

use App\Services\Membership\MemberBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index('action');
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('membership_number')->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->date('date_of_birth')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('telephone')->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('locality')->nullable();
            $table->string('region')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('country')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_relationship')->nullable();
            $table->string('emergency_contact_telephone')->nullable();
            $table->date('joined_on')->nullable();
            $table->string('lifecycle')->default('current')->index();
            $table->string('renewal_eligibility')->default('eligible');
            $table->string('renewal_restriction_reason')->nullable();
            $table->timestamp('details_confirmed_at')->nullable();
            $table->string('import_source')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['name', 'date_of_birth']);
        });

        Schema::table('membership_renewals', function (Blueprint $table) {
            $table->date('opens_on')->nullable();
            $table->date('closes_on')->nullable();
            $table->unsignedInteger('fee_minor')->default(0);
            $table->string('currency', 3)->default('GBP');
            $table->boolean('payment_required')->default(false);
            $table->boolean('self_service_enabled')->default(false);
        });

        Schema::table('membership_renewal_assignments', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->after('id')->constrained('members')->cascadeOnDelete();
        });

        app(MemberBackfill::class)->apply();

        $unlinked = DB::table('membership_renewal_assignments')->whereNull('member_id')->count();
        if ($unlinked > 0) {
            throw new RuntimeException($unlinked.' membership assignments could not be linked to a member. Resolve placeholder or ambiguous rows, then migrate again.');
        }

        Schema::table('membership_renewal_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id')->nullable(false)->change();
            $table->unique(['member_id', 'membership_renewal_id'], 'mra_member_period_unique');
        });

        Schema::table('membership_renewal_assignments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('membership_renewal_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        $now = now();
        $permissions = [
            ['slug' => 'members.manage', 'name' => 'Manage members', 'description' => 'Search, view, create, and update member records'],
            ['slug' => 'members.import', 'name' => 'Import members', 'description' => 'Upload and confirm membership spreadsheet imports'],
            ['slug' => 'members.payments', 'name' => 'Record membership payments', 'description' => 'Record manual payments, waivers, and payment refreshes'],
            ['slug' => 'members.eligibility', 'name' => 'Change renewal eligibility', 'description' => 'Restrict or restore online renewal eligibility'],
            ['slug' => 'members.link', 'name' => 'Link membership accounts', 'description' => 'Link or unlink a Huddle account and a member record'],
            ['slug' => 'members.export', 'name' => 'Export membership data', 'description' => 'Download membership extracts'],
            ['slug' => 'gdpr.manage', 'name' => 'Manage privacy requests', 'description' => 'View the GDPR dashboard, requests, exports, and audit'],
            ['slug' => 'gdpr.retention', 'name' => 'Approve retention and erasure', 'description' => 'Approve retention rules and confirm erasure'],
            ['slug' => 'reports.financial', 'name' => 'View financial reports', 'description' => 'View financial reports'],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insert([
                ...$permission,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('slug', [
            'members.manage',
            'members.import',
            'members.payments',
            'members.eligibility',
            'members.link',
            'members.export',
            'gdpr.manage',
            'gdpr.retention',
            'reports.financial',
        ])->delete();

        Schema::table('membership_renewal_assignments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique('mra_member_period_unique');
            $table->dropConstrainedForeignId('member_id');
        });

        Schema::table('membership_renewals', function (Blueprint $table) {
            $table->dropColumn([
                'opens_on',
                'closes_on',
                'fee_minor',
                'currency',
                'payment_required',
                'self_service_enabled',
            ]);
        });

        Schema::dropIfExists('members');
        Schema::dropIfExists('audit_events');
    }
};
