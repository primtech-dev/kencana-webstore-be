<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderAlertService;
use App\Services\WhatsAppClient;
use App\Support\PhoneList;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pengingat WhatsApp ke admin cabang untuk order lunas yang belum dikirim melewati SLA.
 * Satu pesan per cabang (daftar order), diulang tiap ORDER_REMIND_REPEAT_HOURS sampai ORDER_REMIND_MAX kali.
 */
class RemindOverdueOrders extends Command
{
    protected $signature = 'orders:remind-overdue {--force : abaikan jendela jam kirim} {--dry-run : tampilkan pesan, tidak mengirim}';

    protected $description = 'Kirim pengingat WhatsApp ke admin cabang untuk order terlambat dikirim';

    private const MAX_LISTED = 10;

    public function handle(OrderAlertService $alerts, WhatsAppClient $wa): int
    {
        $dry = (bool) $this->option('dry-run');

        if (! $this->option('force') && ! $this->withinWindow()) {
            $this->info('Di luar jendela jam kirim (' . config('orders.remind_window') . '), dilewati.');

            return self::SUCCESS;
        }

        if (! $dry && ! $wa->configured()) {
            $this->error('WA_API_URL / WA_API_KEY belum diisi.');

            return self::FAILURE;
        }

        $due = $alerts->overdueOrders()->filter(fn (Order $o) => $this->isDue($o, $alerts))->groupBy('branch_id');
        $sent = 0;

        foreach ($due as $branchId => $orders) {
            $branch = $orders->first()->branch;
            $phones = PhoneList::valid($branch?->order_notify_phones)
                ?: PhoneList::valid(config('services.whatsapp.admin_fallback'));

            if (! $phones) {
                $this->warn("Cabang #{$branchId} ({$branch?->name}): tidak ada nomor notifikasi, dilewati.");
                continue;
            }

            $message = $this->message($branch?->name ?? '-', $orders, $alerts->slaHours());

            if ($dry) {
                $this->line("--- {$branch?->name} → " . implode(', ', $phones) . "\n{$message}\n");
                continue;
            }

            $ok = 0;
            foreach ($phones as $phone) {
                $ok += $wa->send($phone, $message) ? 1 : 0;
            }

            if ($ok === 0) {
                $this->error("Cabang {$branch?->name}: semua pengiriman gagal, akan dicoba lagi pada putaran berikutnya.");
                continue;
            }

            $this->markReminded($orders);
            $sent++;
            $this->info("Cabang {$branch?->name}: {$orders->count()} order, terkirim ke {$ok}/" . count($phones) . ' nomor.');
        }

        if ($due->isEmpty()) {
            $this->info('Tidak ada order terlambat yang perlu diingatkan.');
        }

        return self::SUCCESS;
    }

    private function withinWindow(): bool
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})-(\d{1,2}):(\d{2})$/', (string) config('orders.remind_window'), $m)) {
            return true; // format tidak dikenali / kosong = selalu boleh
        }

        $now = now();
        $start = $now->copy()->setTime((int) $m[1], (int) $m[2]);
        $end = $now->copy()->setTime((int) $m[3], (int) $m[4]);

        return $now->betweenIncluded($start, $end);
    }

    private function isDue(Order $order, OrderAlertService $alerts): bool
    {
        $state = ($order->meta ?? [])['overdue_reminders'] ?? null;
        if (! $state) {
            return true;
        }

        if ((int) ($state['count'] ?? 0) >= max(1, (int) config('orders.remind_max'))) {
            return false;
        }

        $repeat = (int) config('orders.remind_repeat_hours') ?: $alerts->slaHours();

        return Carbon::parse($state['last_at'])->lte(now()->subHours($repeat));
    }

    private function markReminded($orders): void
    {
        foreach ($orders as $o) {
            // Baca ulang dengan kunci baris agar tidak menimpa meta yang baru diubah webhook Midtrans.
            DB::transaction(function () use ($o) {
                $order = Order::whereKey($o->id)->lockForUpdate()->first();
                $meta = $order->meta ?? [];
                $meta['overdue_reminders'] = [
                    'count' => (int) ($meta['overdue_reminders']['count'] ?? 0) + 1,
                    'last_at' => now()->toIso8601String(),
                ];
                $order->meta = $meta;
                $order->save();
            });
        }
    }

    private function message(string $branchName, $orders, int $sla): string
    {
        $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
        $msg = "*PENGINGAT: PESANAN BELUM DIKIRIM*\n";
        $msg .= "Cabang {$branchName}\n";
        $msg .= "{$orders->count()} pesanan sudah lunas dan menunggu lebih dari {$sla} jam:\n\n";

        foreach ($orders->take(self::MAX_LISTED) as $o) {
            $hours = max(1, (int) floor(Carbon::parse($o->waiting_since)->diffInMinutes(now()) / 60));
            $msg .= "• {$o->order_no} — " . ($o->customer->full_name ?? 'Pelanggan') . ' — ' . $rp($o->total_amount) . " — {$hours} jam\n";
        }
        if ($orders->count() > self::MAX_LISTED) {
            $msg .= '… dan ' . ($orders->count() - self::MAX_LISTED) . " pesanan lainnya\n";
        }

        $msg .= "\nSegera proses & kirim:\n" . route('admin.orders.index', ['actionable' => 1]);

        return $msg;
    }
}
