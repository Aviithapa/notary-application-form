<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Optional per-service payment instructions; the QR image is stored with the media library.
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->text('payment_details')->nullable()->after('fee_amount');
            $table->text('payment_details_np')->nullable()->after('payment_details');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['payment_details', 'payment_details_np']);
        });
    }
};
