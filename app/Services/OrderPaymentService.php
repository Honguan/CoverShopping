<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderStatusMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class OrderPaymentService
{
    public function __construct(
        private AuditLogService $auditLogService,
        private CouponDiscountService $couponDiscountService
    ) {}

    public function transition(User $admin, Order $order, string $status, ?Request $request = null): Order
    {
        abort_unless($admin->isRole('admin'), 403);

        return DB::transaction(function () use ($admin, $order, $status, $request) {
            $order = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);

            $isReturned = in_array($order->payment_status, ['paid', 'refunded'], true)
                && $status === 'refunded'
                && in_array($order->fulfillment_status, ['shipped', 'completed'], true)
                && $order->return_status === 'received';
            $paymentChanged = $order->payment_status !== $status;

            if (! $paymentChanged && ! $isReturned) {
                return $order;
            }

            $isPaid = $order->payment_status === 'unpaid'
                && $status === 'paid'
                && $order->fulfillment_status === 'pending';
            $isFailed = $order->payment_status === 'unpaid'
                && $status === 'failed'
                && $order->fulfillment_status === 'pending';
            $isVoided = $order->payment_status === 'paid'
                && $status === 'refunded'
                && in_array($order->fulfillment_status, ['pending', 'processing'], true)
                && $order->return_status === 'none';
            if (! $isPaid && ! $isFailed && ! $isVoided && ! $isReturned) {
                throw new RuntimeException(__('ui.invalid_payment_status_transition'));
            }

            if ($isFailed || $isVoided) {
                $this->restoreInventory($admin, $order, $isFailed ? 'payment_failed' : 'payment_refunded');
            }

            // Whole-order outcomes (failed, voided, fully returned and refunded) give the coupon use back; stock for returns came back on receipt.
            if ($isFailed || $isVoided || $isReturned) {
                $this->couponDiscountService->releaseForOrder($order);
            }

            $orderUpdates = [
                'payment_status' => $status,
                'fulfillment_status' => match (true) {
                    $isPaid => 'processing',
                    $isFailed, $isVoided => 'cancelled',
                    default => $order->fulfillment_status,
                },
            ];

            if ($isReturned) {
                $returnRequest = $order->returnRequests()->lockForUpdate()->firstOrFail();

                if ($returnRequest->status !== 'received') {
                    throw new RuntimeException(__('ui.invalid_return_status_transition'));
                }

                $returnRequest->update(['status' => 'refunded']);
                $orderUpdates['return_status'] = 'refunded';
                $this->auditLogService->writeLog('admin.return.updated', $returnRequest, ['status' => 'refunded'], $request);
            }

            $order->update($orderUpdates);

            if ($paymentChanged) {
                $this->auditLogService->writeLog('admin.order.payment_updated', $order, ['payment_status' => $status], $request);
                $order->user?->notify(new OrderStatusMail($order, match (true) {
                    $isPaid => 'paid',
                    $isFailed => 'payment_failed',
                    default => 'refunded',
                }));
            }

            return $order->refresh();
        }, 3);
    }

    /** Authorizes an online payment and restarts the order's payment period before the member leaves for the gateway. */
    public function beginGatewayPayment(User $user, Order $order): Order
    {
        return DB::transaction(function () use ($user, $order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($user)->authorize('pay', $order);
            $order->touch();

            return $order;
        }, 3);
    }

    /**
     * Marks an order paid from a verified gateway notification. Repeated notifications are no-ops.
     * A payment that no longer fits the order (wrong amount, already cancelled) is recorded for an admin to refund, never applied.
     */
    public function confirmGatewayPayment(int $orderId, string $gateway, string $reference, ?int $amount): bool
    {
        return DB::transaction(function () use ($orderId, $gateway, $reference, $amount) {
            $order = Order::query()->lockForUpdate()->find($orderId);

            if (! $order) {
                return false;
            }

            if ($order->payment_status === 'paid' && $order->payment_gateway === $gateway && $order->payment_reference === $reference) {
                return true;
            }

            $payload = ['gateway' => $gateway, 'reference' => $reference, 'amount' => $amount];

            if ($amount !== $order->total || $order->payment_status !== 'unpaid' || $order->fulfillment_status !== 'pending') {
                $this->auditLogService->writeLog('payment.gateway.unmatched', $order, $payload);

                return false;
            }

            $order->update([
                'payment_status' => 'paid',
                'fulfillment_status' => 'processing',
                'payment_gateway' => $gateway,
                'payment_reference' => $reference,
            ]);
            $this->auditLogService->writeLog('payment.gateway.paid', $order, $payload);
            $order->user?->notify(new OrderStatusMail($order, 'paid'));

            return true;
        }, 3);
    }

    private function restoreInventory(User $admin, Order $order, string $reason): void
    {
        $products = Product::whereKey($order->items->pluck('product_id')->filter()->unique())
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $variants = ProductVariant::whereKey($order->items->pluck('product_variant_id')->filter()->unique())
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($order->items as $item) {
            $stock = $item->product_variant_id
                ? $variants->get($item->product_variant_id)
                : $products->get($item->product_id);

            if (! $stock) {
                continue;
            }

            $stock->inventory += $item->quantity;
            $stock->save();

            InventoryMovement::create([
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'user_id' => $admin->id,
                'reason' => $reason,
                'quantity_delta' => $item->quantity,
                'inventory_after' => $stock->inventory,
                'reference_type' => OrderItem::class,
                'reference_id' => $item->id,
            ]);
        }
    }
}
