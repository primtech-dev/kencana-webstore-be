<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // Nomor WhatsApp admin yang diberi tahu soal order masuk (dipisah koma). Terpisah dari 'phone' (telepon publik cabang).
            $table->text('order_notify_phones')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('order_notify_phones');
        });
    }
};
