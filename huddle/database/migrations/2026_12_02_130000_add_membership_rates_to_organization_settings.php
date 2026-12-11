<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_settings', function (Blueprint $table) {
            $table->unsignedInteger('membership_new_fee_minor')->default(2000);
            $table->unsignedInteger('membership_existing_fee_minor')->default(1000);
            $table->unsignedTinyInteger('membership_late_renewal_month')->default(1);
            $table->unsignedTinyInteger('membership_late_renewal_day')->default(31);
        });
    }

    public function down(): void
    {
        Schema::table('organization_settings', function (Blueprint $table) {
            $table->dropColumn([
                'membership_new_fee_minor',
                'membership_existing_fee_minor',
                'membership_late_renewal_month',
                'membership_late_renewal_day',
            ]);
        });
    }
};
