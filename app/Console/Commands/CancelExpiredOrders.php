<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderCancellationService;
use Illuminate\Console\Command;
use Throwable;

class CancelExpiredOrders extends Command
{
    protected $signature = 'shopping:cancel-expired-orders';

    protected $description = 'Cancel unpaid orders past the payment period and release their stock.';

    public function handle(OrderCancellationService $orderCancellationService): int
    {
        $minutes = (int) config('commerce.unpaid_order_expiry_minutes');

        if ($minutes <= 0) {
            $this->info('Automatic cancellation is disabled.');

            return self::SUCCESS;
        }

        $cutoff = now()->subMinutes($minutes);
        $cancelled = 0;
        $failed = 0;

        // Imported legacy orders never reserved stock, so there is nothing to release.
        $orders = Order::query()
            ->where('payment_status', 'unpaid')
            ->where('fulfillment_status', 'pending')
            ->where('updated_at', '<', $cutoff)
            ->where('number', 'not like', 'LEGACY-%')
            ->select('id')
            ->lazyById(100);

        foreach ($orders as $order) {
            try {
                $cancelled += (int) $orderCancellationService->cancelExpired($order->id, $cutoff);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info("Cancelled {$cancelled} expired orders; {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
