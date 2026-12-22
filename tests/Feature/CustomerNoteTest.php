<?php

namespace Tests\Feature;

use App\Services\MidtransStatusService;
use App\Support\PaymentPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\StoreFixtures;
use Tests\TestCase;

class CustomerNoteTest extends TestCase
{
    use RefreshDatabase, StoreFixtures;

    public function test_customer_note_is_shown_in_detail_print_and_flagged_in_list(): void
    {
        $b = $this->makeBranch();
        $v = $this->makeVariant();
        $order = $this->makeOrder($b, [[$v, 1]]);
        $order->update(['meta' => ['stock_reserved' => true, 'customer_note' => "Tolong kirim sore <b>hari</b>\nTitip satpam"]]);
        $plain = $this->makeOrder($b, [[$v, 1]]);

        $admin = $this->makeAdmin($b, ['orders.view']);

        $this->actingAs($admin)->get(route('admin.orders.show', $order->id))
            ->assertOk()
            ->assertSee('Pesan dari pelanggan')
            ->assertSee('Tolong kirim sore &lt;b&gt;hari&lt;/b&gt;', false) // di-escape
            ->assertSee('Titip satpam');
        $this->actingAs($admin)->get(route('admin.orders.print', $order->id))->assertOk()->assertSee('Pesan pelanggan');
        $this->actingAs($admin)->get(route('admin.orders.show', $plain->id))->assertOk()->assertDontSee('Pesan dari pelanggan');

        $rows = collect($this->actingAs($admin)->getJson(
            route('admin.orders.index', ['draw' => 1, 'start' => 0, 'length' => 10]),
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('data'));

        $this->assertStringContainsString('Pesan', $rows->firstWhere(fn ($r) => str_contains($r['order_no'], $order->order_no))['order_no']);
        $this->assertSame($plain->order_no, $rows->firstWhere(fn ($r) => str_contains($r['order_no'], $plain->order_no))['order_no']);
    }

    public function test_midtrans_status_check_uses_replaced_gateway_order_id(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test']);
        Http::fake(['*' => Http::response(['status_code' => '404'], 404)]);

        $b = $this->makeBranch();
        $order = $this->makeOrder($b, [[$this->makeVariant(), 1]]);
        $order->update(['meta' => ['midtrans_order_id' => $order->order_no . '-2']]);

        $this->assertSame($order->order_no . '-2', PaymentPresenter::gatewayOrderId($order->fresh()));

        app(MidtransStatusService::class)->check($order->fresh());

        Http::assertSent(fn ($req) => str_contains($req->url(), rawurlencode($order->order_no . '-2') . '/status'));
    }
}
