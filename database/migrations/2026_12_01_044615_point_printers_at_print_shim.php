<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns are nullable so existing printer rows survive; they must be
     * re-saved with a shim endpoint and token before they can print.
     */
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->string('endpoint_url')->nullable()->after('name');
            $table->text('shim_token')->nullable()->after('endpoint_url');
            $table->string('cf_access_client_id')->nullable()->after('shim_token');
            $table->text('cf_access_client_secret')->nullable()->after('cf_access_client_id');
        });

        Schema::table('printers', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'port']);
        });
    }

    public function down(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->string('ip_address')->default('')->after('name');
            $table->unsignedInteger('port')->default(9100)->after('ip_address');
        });

        Schema::table('printers', function (Blueprint $table) {
            $table->dropColumn(['endpoint_url', 'shim_token', 'cf_access_client_id', 'cf_access_client_secret']);
        });
    }
};
