<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderStatusMail;
use App\Services\OrderCancellationService;
use App\Services\OrderPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ExpiredOrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commerce.unpaid_order_expiry_minutes' => 60]);
        $this->buyer = User::create(['name' => 'Buyer', 'account' => 'buyer', 'password' => 'password', 'role' => 'customer', 'status' => 'active']);
        $this->product = Product::create(['seller_id' => $this->buyer->id, 'name' => 'Held', 'price' => 100, 'inventory' => 7, 'status' => 'active']);
    }

    public function test_only_expired_unpaid_orders_are_cancelled_and_restocked_once(): void
    {
        Notification::fake();
        $coupon = Coupon::create(['code' => 'ONCE', 'name' => 'Once', 'type' => 'fixed', 'value' => 10, 'used_count' => 1]);
        $expired = $this->order('EXPIRED', 61, ['coupon_id' => $coupon->id]);
        $coupon->redemptions()->create(['user_id' => $this->buyer->id, 'order_id' => $expired->id]);
        $fresh = $this->order('FRESH', 59);
        $paid = $this->order('PAID', 61, ['payment_status' => 'paid', 'fulfillment_status' => 'processing']);
        $legacy = $this->order('LEGACY-1', 61);

        $this->artisan('shopping:cancel-expired-orders')->assertSuccessful();
        $this->artisan('shopping:cancel-expired-orders')->assertSuccessful();

        $this->assertSame(['cancelled', 'pending', 'processing', 'pending'], array_map(
            fn (Order $order) => $order->refresh()->fulfillment_status,
            [$expired, $fresh, $paid, $legacy],
        ));
        $this->assertSame(10, $this->product->refresh()->inventory);
        $this->assertSame(0, $coupon->refresh()->used_count);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', ['reason' => 'order_cancelled', 'user_id' => null, 'inventory_after' => 10]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.expired', 'auditable_id' => $expired->id]);
        Notification::assertSentToTimes($this->buyer, OrderStatusMail::class, 1);
    }

    public function test_zero_disables_automatic_cancellation(): void
    {
        config(['commerce.unpaid_order_expiry_minutes' => 0]);
        $order = $this->order('KEPT', 100000);

        $this->artisan('shopping:cancel-expired-orders')->assertSuccessful();

        $this->assertSame('pending', $order->refresh()->fulfillment_status);
    }

    public function test_going_to_the_gateway_restarts_the_payment_period(): void
    {
        config([
            'payment.gateway' => 'ecpay',
            'payment.ecpay' => ['merchant_id' => '1', 'hash_key' => 'k', 'hash_iv' => 'v', 'mode' => 'stage', 'endpoint' => 'https://payment-stage.ecpay.com.tw/x'],
        ]);
        $order = $this->order('RETRY', 61);

        $this->actingAs($this->buyer)->post(route('orders.pay', $order))->assertOk();
        $this->artisan('shopping:cancel-expired-orders')->assertSuccessful();

        $this->assertSame('pending', $order->refresh()->fulfillment_status);
    }

    public function test_payment_confirmed_after_the_scan_wins_and_late_payment_is_left_for_refund(): void
    {
        $cutoff = now()->subHour();
        $payments = app(OrderPaymentService::class);
        $cancellations = app(OrderCancellationService::class);

        $paidFirst = $this->order('PAID-FIRST', 61);
        $this->assertTrue($payments->confirmGatewayPayment($paidFirst->id, 'ecpay', 'T1', 300));
        $this->assertFalse($cancellations->cancelExpired($paidFirst->id, $cutoff));
        $this->assertSame(['paid', 'processing'], [$paidFirst->refresh()->payment_status, $paidFirst->fulfillment_status]);
        $this->assertSame(7, $this->product->refresh()->inventory);

        $cancelledFirst = $this->order('CANCELLED-FIRST', 61);
        $this->assertTrue($cancellations->cancelExpired($cancelledFirst->id, $cutoff));
        $this->assertFalse($payments->confirmGatewayPayment($cancelledFirst->id, 'ecpay', 'T2', 300));
        $this->assertSame(['unpaid', 'cancelled'], [$cancelledFirst->refresh()->payment_status, $cancelledFirst->fulfillment_status]);
        $this->assertSame(10, $this->product->refresh()->inventory);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.gateway.unmatched', 'auditable_id' => $cancelledFirst->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function order(string $number, int $ageInMinutes, array $attributes = []): Order
    {
        $order = Order::create($attributes + ['number' => $number, 'user_id' => $this->buyer->id, 'subtotal' => 300, 'total' => 300]);
        $order->items()->create(['product_id' => $this->product->id, 'seller_id' => $this->buyer->id, 'product_name' => 'Held', 'unit_price' => 100, 'quantity' => 3, 'subtotal' => 300]);
        Order::whereKey($order->id)->toBase()->update(['updated_at' => now()->subMinutes($ageInMinutes)]);

        return $order->refresh();
    }
}
