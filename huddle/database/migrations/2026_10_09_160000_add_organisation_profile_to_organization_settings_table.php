<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_settings', function (Blueprint $table) {
            $table->string('organisation_name')->nullable()->after('contact_phone');
            $table->text('address')->nullable()->after('organisation_name');
            $table->string('finance_email')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('organization_settings', function (Blueprint $table) {
            $table->dropColumn(['organisation_name', 'address', 'finance_email']);
        });
    }
};
