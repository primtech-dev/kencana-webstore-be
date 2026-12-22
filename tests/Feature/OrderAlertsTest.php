<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\StoreFixtures;
use Tests\TestCase;

class OrderAlertsTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    private function orderWaitingSince(Order $order, \DateTimeInterface $at, string $to = 'processing'): void
    {
        DB::table('order_status_histories')->insert([
            'order_id' => $order->id, 'from_status' => 'pending', 'to_status' => $to,
            'user_id' => null, 'note' => null, 'created_at' => $at,
        ]);
    }

    public function test_counts_ship_and_overdue_and_scope_by_branch(): void
    {
        config(['orders.sla_hours' => 3]);
        $b1 = $this->makeBranch('B1');
        $b2 = $this->makeBranch('B2');
        $v = $this->makeVariant();

        $fresh = $this->makeOrder($b1, [[$v, 1]], 'processing');
        $this->orderWaitingSince($fresh, now()->subMinutes(10));
        $late = $this->makeOrder($b1, [[$v, 1]], 'processing');
        $this->orderWaitingSince($late, now()->subHours(5));
        $this->makeOrder($b1, [[$v, 1]], 'pending');   // belum bayar: tidak dihitung
        $this->makeOrder($b1, [[$v, 1]], 'shipped');   // sudah dikirim: tidak dihitung
        $otherBranch = $this->makeOrder($b2, [[$v, 1]], 'processing');
        $this->orderWaitingSince($otherBranch, now()->subHours(1));

        $branchAdmin = $this->makeAdmin($b1, ['orders.view']);
        $this->actingAs($branchAdmin)->getJson(route('admin.orders.alerts'))
            ->assertOk()
            ->assertJsonPath('counts.ship', 2)
            ->assertJsonPath('counts.overdue', 1)
            ->assertJsonPath('counts.confirm', 0);

        $central = $this->makeAdmin(null, ['orders.view'], 'central_role');
        $this->actingAs($central)->getJson(route('admin.orders.alerts'))
            ->assertOk()
            ->assertJsonPath('counts.ship', 3)
            ->assertJsonPath('counts.total', 3);
    }

    public function test_new_orders_since_timestamp(): void
    {
        $b = $this->makeBranch();
        $v = $this->makeVariant();
        $old = $this->makeOrder($b, [[$v, 1]], 'processing');
        $this->orderWaitingSince($old, now()->subHour());
        $new = $this->makeOrder($b, [[$v, 1]], 'processing');
        $this->orderWaitingSince($new, now()->subMinute());

        $admin = $this->makeAdmin($b, ['orders.view']);
        $res = $this->actingAs($admin)
            ->getJson(route('admin.orders.alerts', ['since' => now()->subMinutes(5)->toIso8601String()]))
            ->assertOk();

        $this->assertSame([$new->id], array_column($res->json('new'), 'id'));
        $this->assertNotEmpty($res->json('server_time'));

        // tanpa since: tidak ada daftar "baru" (muat pertama kali hanya mengisi badge)
        $this->actingAs($admin)->getJson(route('admin.orders.alerts'))->assertJsonPath('new', []);
    }

    public function test_alerts_endpoint_requires_orders_view_permission(): void
    {
        $b = $this->makeBranch();
        $noPerm = $this->makeAdmin($b, ['inventory.view']);

        $this->actingAs($noPerm)->getJson(route('admin.orders.alerts'))->assertForbidden();
    }

    public function test_order_list_actionable_filter(): void
    {
        $b = $this->makeBranch();
        $v = $this->makeVariant();
        $waiting = $this->makeOrder($b, [[$v, 1]], 'processing');
        $this->orderWaitingSince($waiting, now()->subMinutes(5));
        $this->makeOrder($b, [[$v, 1]], 'pending');
        $this->makeOrder($b, [[$v, 1]], 'complete');

        $admin = $this->makeAdmin($b, ['orders.view']);
        $res = $this->actingAs($admin)->getJson(route('admin.orders.index', ['actionable' => 1, 'draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $this->assertSame(1, $res->json('recordsFiltered'));
        $this->assertSame($waiting->order_no, $res->json('data.0.order_no'));
    }

    public function test_dashboard_shows_action_widget(): void
    {
        $b = $this->makeBranch();
        $v = $this->makeVariant();
        $o = $this->makeOrder($b, [[$v, 1]], 'processing');
        $this->orderWaitingSince($o, now()->subHours(4));

        $admin = $this->makeAdmin($b, ['orders.view']);
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Perlu Tindakan')
            ->assertSee('terlambat');
    }
}
