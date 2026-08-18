<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('store_product_id')->nullable()->after('plan');
            $table->string('store_transaction_id')->nullable()->after('store_product_id');
            $table->timestamp('revenuecat_verified_at')->nullable()->after('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['store_product_id', 'store_transaction_id', 'revenuecat_verified_at']);
        });
    }
};
