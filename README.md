# CoverShopping

CoverShopping 是以 Laravel 為核心的 B2C / B2B 電商單體專案，目標是在大型電商的交易穩定性與小型電商的擴充彈性之間取得平衡。

## 技術環境

- PHP 8.5+（正式映像與 CI 使用 PHP 8.6）
- Laravel 13
- Composer 2.8+
- Node.js 22+
- MySQL 8 或測試用 SQLite
- Apache + PHP-FPM
- Redis：快取、Session、Queue 可選
- Meilisearch：商品搜尋可選，預設可使用 Laravel Scout database driver

## 快速開始

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run build
```

建立管理員與虛構的示範商品：

```bash
php artisan shopping:create-admin <帳號>
php artisan db:seed --class=DemoCatalogSeeder
```

Apache / Nginx 的網站根目錄請指向：

```text
/path/to/CoverShopping/public
```

## 主要功能

- 商品瀏覽、分類、搜尋、推薦、最近瀏覽。
- 購物車支援訪客 session 與會員購物車，登入後合併。
- 結帳使用 transaction 與 row lock，訂單保留商品與價格快照。
- B2C 一般價格與 B2B 企業價格、企業最低採購量。
- 優惠券、滿額折扣、免運門檻、配送方式。
- 地址簿、收藏、商品評價、商品問答、通知、退貨申請。
- 商家後台：商品、SKU、低庫存、訂單出貨、問答回覆。
- 管理員後台：會員狀態、企業審核、商品審核、付款狀態、退貨狀態、優惠券、配送方式與分類。
- 未付款訂單逾時自動取消並釋放庫存。
- 線上付款：Stripe Checkout 或綠界 ECPay（信用卡、ATM、超商），亦可維持管理員手動確認；訂單狀態變更以 Email 通知會員。
- Audit log 記錄重要後台與交易操作。

## 作品展示模式

`GUEST_MODE=true` 時，訪客可以瀏覽商品與使用購物車；註冊、下單、付款、評價與提問由伺服器端關閉，只有管理員能登入，每一頁都標示「作品展示，不出貨」。Compose 部署預設開啟，本機開發預設關閉；設為 `false` 即恢復完整商店。

| 變數 | 說明 |
| --- | --- |
| `GUEST_MODE` | 作品展示模式。 |
| `UNPAID_ORDER_EXPIRY_MINUTES` | 未付款訂單自動取消並釋放庫存前的分鐘數，預設 14400（10 天），`0` 代表停用。 |
| `TRUSTED_PROXIES` | 反向代理的 IP／CIDR，用於取得訪客 IP 與 HTTPS 狀態。 |

部署步驟請見 [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)。

## API 現況

目前專案沒有 `routes/api.php`，也尚未提供 REST API v1。現行公開互動介面是 `routes/web.php` 內的 Web endpoints。端點契約請見 [docs/WEB_ENDPOINTS.md](docs/WEB_ENDPOINTS.md)。

## 測試與品質

```bash
composer test
composer analyse
composer format
npm run build
```

本機若缺 PHP / Composer，可先執行：

```bash
npm.cmd run build
git diff --check
```

完整 PHP 測試需在具備 PHP 8.5 與 Composer 的環境、Docker 或 GitHub Actions 執行。測試策略請見 [docs/TESTING.md](docs/TESTING.md)。

## 文件

- [DEVELOPMENT.md](DEVELOPMENT.md)：開發環境、架構與交付流程。
- [docs/WEB_ENDPOINTS.md](docs/WEB_ENDPOINTS.md)：Web endpoints 契約。
- [docs/LOGIC_FLOWS.md](docs/LOGIC_FLOWS.md)：核心流程與資料一致性。
- [docs/TESTING.md](docs/TESTING.md)：測試範圍與驗收命令。
