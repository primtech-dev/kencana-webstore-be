<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Support\PhoneList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\StoreFixtures;
use Tests\TestCase;

class BranchWhatsAppTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private const PERMS = ['branches.view', 'branches.create', 'branches.update', 'branches.delete'];

    public function test_phone_list_parsing(): void
    {
        $this->assertSame(['0812345678901', '628571234567'], PhoneList::split('0812-3456-78901; +62 857 1234 567,,0812345678901'));
        $this->assertSame('0812345678,0857123456', PhoneList::normalize("0812 345 678\n0857-123-456"));
        $this->assertNull(PhoneList::normalize('  , '));
        $this->assertTrue(PhoneList::isValid('08123456789'));
        $this->assertTrue(PhoneList::isValid('628123456789'));
        $this->assertFalse(PhoneList::isValid('0212345678'));
        $this->assertFalse(PhoneList::isValid('0812'));
    }

    public function test_branch_saves_normalized_notify_phones_and_rejects_invalid(): void
    {
        $admin = $this->makeAdmin(null, self::PERMS);
        $branch = $this->makeBranch('A');
        $payload = ['code' => 'A', 'name' => 'Cabang A', 'is_active' => 1];

        $this->actingAs($admin)->put(route('branches.update', $branch->id), $payload + ['order_notify_phones' => '0812-3456-7890, +62 857 1234 5678'])
            ->assertSessionHasNoErrors();
        $this->assertSame('081234567890,6285712345678', $branch->fresh()->order_notify_phones);

        $this->actingAs($admin)->put(route('branches.update', $branch->id), $payload + ['order_notify_phones' => '08123456789, 021555'])
            ->assertSessionHasErrors('order_notify_phones');
    }

    private function overdueOrder($branch, string $wait = '-5 hours'): Order
    {
        $order = $this->makeOrder($branch, [[$this->makeVariant('S' . uniqid()), 1]], 'processing');
        DB::table('order_status_histories')->insert([
            'order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'processing',
            'user_id' => null, 'note' => null, 'created_at' => now()->modify($wait),
        ]);

        return $order;
    }

    public function test_reminder_goes_to_branch_numbers_once_then_respects_repeat_interval(): void
    {
        config([
            'services.whatsapp.api_url' => 'https://wa.test/send', 'services.whatsapp.api_key' => 'k',
            'orders.sla_hours' => 3, 'orders.remind_max' => 2, 'orders.remind_repeat_hours' => 0,
        ]);
        Http::fake(['wa.test/*' => Http::response(['ok' => true], 200)]);

        $b1 = $this->makeBranch('B1');
        $b1->update(['order_notify_phones' => '081111111111,082222222222']);
        $b2 = $this->makeBranch('B2');
        $b2->update(['order_notify_phones' => '083333333333']);
        $a = $this->overdueOrder($b1);
        $this->overdueOrder($b1);
        $this->overdueOrder($b2);
        $fresh = $this->overdueOrder($b2, '-10 minutes'); // belum lewat SLA

        $this->artisan('orders:remind-overdue', ['--force' => true])->assertSuccessful();

        // B1: 1 pesan x 2 nomor, B2: 1 pesan x 1 nomor
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r['to'] === '081111111111' && str_contains($r['text']['body'], $a->order_no) && str_contains($r['text']['body'], '2 pesanan'));
        Http::assertNotSent(fn ($r) => str_contains($r['text']['body'], $fresh->order_no));
        $this->assertSame(1, $a->fresh()->meta['overdue_reminders']['count']);
        $this->assertArrayNotHasKey('overdue_reminders', $fresh->fresh()->meta ?? []);

        // langsung dijalankan lagi: belum waktunya (jeda = SLA 3 jam)
        $this->artisan('orders:remind-overdue', ['--force' => true])->assertSuccessful();
        Http::assertSentCount(3);

        // +4 jam: pengingat kedua untuk B1 (2 nomor) dan B2 (1 nomor); order 'fresh' kini juga melewati SLA
        // sehingga ikut dalam pesan B2 sebagai pengingat pertamanya.
        $this->travel(4)->hours();
        $this->artisan('orders:remind-overdue', ['--force' => true]);
        Http::assertSentCount(6);
        $this->assertSame(1, $fresh->fresh()->meta['overdue_reminders']['count']);

        // +4 jam lagi: B1 sudah mencapai remind_max (2) -> berhenti; B2 hanya tersisa 'fresh' (pengingat kedua)
        $this->travel(4)->hours();
        $this->artisan('orders:remind-overdue', ['--force' => true]);
        Http::assertSentCount(7);
        $this->assertSame(2, $fresh->fresh()->meta['overdue_reminders']['count']);
    }

    public function test_failed_send_is_not_marked_and_branch_without_phone_uses_fallback_or_skips(): void
    {
        config([
            'services.whatsapp.api_url' => 'https://wa.test/send', 'services.whatsapp.api_key' => 'k',
            'orders.sla_hours' => 3, 'services.whatsapp.admin_fallback' => '089999999999',
        ]);
        Http::fake(['wa.test/*' => Http::response('error', 500)]);

        $b = $this->makeBranch('B1'); // tanpa nomor -> fallback
        $o = $this->overdueOrder($b);

        $this->artisan('orders:remind-overdue', ['--force' => true]);
        Http::assertSent(fn ($r) => $r['to'] === '089999999999');
        $this->assertArrayNotHasKey('overdue_reminders', $o->fresh()->meta ?? []); // gagal -> dicoba lagi nanti

        config(['services.whatsapp.admin_fallback' => null]);
        Http::fake();
        $this->artisan('orders:remind-overdue', ['--force' => true])->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_outside_window_nothing_is_sent(): void
    {
        config(['services.whatsapp.api_url' => 'https://wa.test/send', 'services.whatsapp.api_key' => 'k', 'orders.sla_hours' => 3, 'orders.remind_window' => '03:00-03:01']);
        Http::fake();
        $b = $this->makeBranch('B1');
        $b->update(['order_notify_phones' => '081111111111']);
        $this->overdueOrder($b);

        $this->travelTo(now()->setTime(12, 0));
        $this->artisan('orders:remind-overdue')->assertSuccessful();
        Http::assertNothingSent();
    }
}
