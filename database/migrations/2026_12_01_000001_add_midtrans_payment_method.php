<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('payment_methods')->where('code', 'midtrans_snap')->exists()) {
            return;
        }

        DB::table('payment_methods')->insert([
            'code' => 'midtrans_snap',
            'name' => 'Midtrans (Virtual Account, QRIS, e-Wallet, Kartu)',
            'provider' => 'midtrans',
            'type' => 'gateway',
            'config' => json_encode(['mode' => 'snap']),
            'is_active' => true,
            'display_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'midtrans_snap')->delete();
    }
};