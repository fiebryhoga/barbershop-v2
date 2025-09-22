<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void {
        Schema::table('refund_requests', function (Blueprint $table) {
            $table->dropColumn('refund_account');
            $table->string('contact_whatsapp')->after('status');
            $table->string('refund_method')->after('contact_whatsapp'); // e.g., 'BCA', 'ShopeePay'
            $table->string('account_number')->after('refund_method'); // No. Rekening / E-wallet
        });
    }

    public function down(): void {
        Schema::table('refund_requests', function (Blueprint $table) {
            $table->string('refund_account')->nullable();
            $table->dropColumn(['contact_whatsapp', 'refund_method', 'account_number']);
        });
    }
};