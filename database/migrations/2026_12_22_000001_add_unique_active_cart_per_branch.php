<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Satu keranjang aktif per (customer, cabang). Mencegah dua request add-to-cart bersamaan
 * membuat keranjang ganda (firstOrCreate tanpa unique constraint rawan race).
 * Keranjang yang sudah di-soft-delete tidak ikut dibatasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS carts_customer_branch_active_unique ON carts (customer_id, branch_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS carts_customer_branch_active_unique');
    }
};
