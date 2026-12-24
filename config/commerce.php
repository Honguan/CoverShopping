<?php

return [
    // 作品展示：只開放瀏覽與購物車，關閉註冊、下單、評價與提問，僅管理員可登入。
    'guest_mode' => (bool) env('GUEST_MODE', false),
    // 未付款訂單自動取消前的分鐘數，從下單或最近一次前往付款起算；0 代表停用。
    'unpaid_order_expiry_minutes' => (int) env('UNPAID_ORDER_EXPIRY_MINUTES', 14400),
    'free_shipping_threshold' => env('FREE_SHIPPING_THRESHOLD', 1200),
    'order_discount_threshold' => env('ORDER_DISCOUNT_THRESHOLD', 3000),
    'order_discount_amount' => env('ORDER_DISCOUNT_AMOUNT', 200),
    'low_stock_threshold' => env('LOW_STOCK_THRESHOLD', 5),
    'guest_data_retention_days' => env('GUEST_DATA_RETENTION_DAYS', 30),
];
