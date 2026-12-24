<?php

use App\Services\OrderCancellationService;
use App\Services\OrderPaymentService;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $orderId, $action, $readyFile, $barrierFile] = $arguments;

touch($readyFile);

while (! file_exists($barrierFile)) {
    usleep(10_000);
}

echo json_encode($action === 'pay'
    ? app(OrderPaymentService::class)->confirmGatewayPayment((int) $orderId, 'ecpay', 'RACE', 300)
    : app(OrderCancellationService::class)->cancelExpired((int) $orderId, now()->subHour()));
