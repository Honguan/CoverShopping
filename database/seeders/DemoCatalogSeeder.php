<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Fictional showcase catalog. Existing rows are left untouched, so it can be run again safely. */
class DemoCatalogSeeder extends Seeder
{
    private const CATEGORIES = [
        // slug => [name, parent slug]
        'demo-home' => ['居家生活', null],
        'demo-kitchen' => ['廚房餐具', 'demo-home'],
        'demo-stationery' => ['文具紙品', null],
        'demo-outdoor' => ['戶外旅行', null],
        'demo-accessory' => ['織品配件', null],
    ];

    private const PRODUCTS = [
        // key => [category slug, name, price, inventory, description, option name, [option value => price delta]]
        'demo-001' => ['demo-home', '霧光陶瓷香氛座', 480, 24, '手感霧面的陶瓷香氛座，適合放在床頭或書桌。', null, []],
        'demo-002' => ['demo-home', '晨曦棉麻抱枕', 620, 0, '棉麻混紡枕套，附可拆洗枕心。', '顏色', ['米白' => 0, '霧藍' => 0, '赤陶' => 30]],
        'demo-003' => ['demo-home', '木紋桌上收納盒', 390, 40, '三格設計，可收納遙控器、眼鏡與鑰匙。', null, []],
        'demo-004' => ['demo-kitchen', '山形手沖濾杯', 560, 18, '錐形肋骨設計，適合一至兩人份手沖。', null, []],
        'demo-005' => ['demo-kitchen', '日常厚口馬克杯', 320, 0, '厚胎杯身，保溫且好拿握。', '容量', ['300 ml' => 0, '450 ml' => 60]],
        'demo-006' => ['demo-kitchen', '相思木圓形托盤', 750, 12, '圓形木托盤，可當早餐盤或茶盤使用。', null, []],
        'demo-007' => ['demo-stationery', '方格線裝筆記本', 180, 80, '五公釐方格內頁，可完全攤平書寫。', null, []],
        'demo-008' => ['demo-stationery', '黃銅書籤組', 260, 35, '一組三枚，隨使用時間產生自然色澤。', null, []],
        'demo-009' => ['demo-outdoor', '摺疊野餐墊', 890, 0, '防潑水底布，收納後可單手提起。', '尺寸', ['雙人' => 0, '四人' => 360]],
        'demo-010' => ['demo-outdoor', '輕量旅行水壺', 680, 28, '單手開蓋的輕量水壺，附提環。', null, []],
        'demo-011' => ['demo-accessory', '素色帆布托特包', 990, 15, '加厚帆布與內袋，可放入十三吋筆電。', null, []],
        'demo-012' => ['demo-accessory', '柔感針織圍巾', 1280, 3, '寬版針織圍巾，適合秋冬日常搭配。', null, []],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $seller = User::firstOrCreate(['account' => 'demo-seller'], [
                'name' => '示範商店',
                'password' => Str::random(64),
                'role' => 'seller',
                'status' => 'active',
            ]);

            if ($seller->role !== 'seller') {
                throw new RuntimeException('The demo-seller account already belongs to another user.');
            }

            $categoryIds = [];
            foreach (self::CATEGORIES as $slug => [$name, $parent]) {
                $categoryIds[$slug] = Category::firstOrCreate(['slug' => $slug], [
                    'name' => $name,
                    'parent_id' => $parent ? $categoryIds[$parent] : null,
                ])->id;
            }

            foreach (self::PRODUCTS as $key => [$category, $name, $price, $inventory, $description, $optionName, $options]) {
                $product = Product::firstOrCreate(['legacy_id' => $key], [
                    'seller_id' => $seller->id,
                    'category_id' => $categoryIds[$category],
                    'name' => $name,
                    'description' => $description,
                    'price' => $price,
                    'inventory' => $inventory,
                    'status' => 'active',
                ]);

                foreach (array_keys($options) as $index => $value) {
                    $product->variants()->firstOrCreate(['sku' => strtoupper($key).'-'.($index + 1)], [
                        'option_name' => $optionName,
                        'option_value' => $value,
                        'price_delta' => $options[$value],
                        'inventory' => 20,
                    ]);
                }
            }

            foreach (['宅配到府' => 100, '超商取貨' => 60] as $name => $fee) {
                ShippingMethod::firstOrCreate(['name' => $name], ['fee' => $fee, 'sort_order' => $fee]);
            }
        });
    }
}
