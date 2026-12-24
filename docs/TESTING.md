# 測試策略

非 production 環境會啟用 `Model::preventLazyLoading()`：測試或本機頁面若在集合迴圈中延遲載入關聯（N+1），會直接拋出例外，請改用 `with()` 預先載入。

## 驗收命令

完整驗收：

```bash
composer install
composer analyse
composer test
npm run build
npm audit --audit-level=high
git diff --check
```

Windows 可使用：

```powershell
npm.cmd run build
```

本機可用 Docker 執行 PHP 8.5 測試，例如 `docker run --rm -v "$PWD:/app" -w /app <含 bcmath、intl、zip 的 php:8.5-cli 映像> php artisan test`。本機缺 PHP / Composer 時，`composer analyse` 與 `composer test` 需交給 GitHub Actions 或 PHP 8.5 環境執行。

## 合併流程

建立以 `main` 為 base 的 PR，等待 GitHub Actions 的 `PR metadata`（目前不做任何檢查，僅保留為必要檢查名稱）與 `Quality` 成功後才合併，合併後確認 `main` 的 `Quality` 再次成功。`Quality` 會對本次變更的 PHP 檔執行 Pint check，並執行前端 build、Larastan、PHPUnit、`git diff --check` 與 Docker smoke test。
`Quality` 另執行 `python3 tests/Support/mysql_healthcheck.py`（Python 3.10+ 與 Docker）。此測試使用 Compose 的實際健康檢查指令，在隔離且無對外 port 的暫存 MySQL 容器中暫停初始化，驗證 socket-only 階段不可就緒、正式 TCP 啟動後才成功，以及錯誤帳密／缺少資料庫會失敗。容器與暫存資料會在測試結束時清除；Windows 可用 `python` 執行。

前端相依套件含開發／建置工具；`Quality` 在 `npm ci` 後執行 `npm audit --audit-level=high`，high／critical 已知弱點會阻止合併。更新時先維持 `package.json` 的既有主版本範圍，驗證乾淨安裝與建置，不以 `--force` 或 overrides 略過相容性。

## 測試範圍

### 公開與會員流程

- 訪客可瀏覽首頁、商品列表與商品詳情。
- 訪客可加入 session 購物車。
- 熱門商品只依已付款且未取消的銷量排序，重複請求使用 10 分鐘快取。
- 商品詳情的評價與問答各自分頁，頁碼參數互不衝突且關聯維持 eager loading。
- 註冊、登入、登出可正常運作。
- 會員可收藏、提問、評價、申請退貨、查看通知與標記已讀。
- `FavoritesPageTest` 驗證收藏清單的登入保護、會員隔離、24 筆穩定分頁、關聯 eager loading、下架商品移除與五語系空清單提示。
- 未登入使用者不可進入訂單、地址、通知與企業資料頁。

### 購物車與結帳

- 購物車支援清空且只清自己的 user/session scope。
- 購物車顯示下架、規格失效、庫存不足與企業最低量提醒。
- 結帳建立訂單快照並扣庫存。
- 優惠券、滿額折扣、免運與配送快照正確。
- SKU 庫存與商品庫存分開扣減。
- `CartCheckoutValidityTest` 覆蓋新增 SKU 後的舊購物車、零／負數數量拒絕且不寫入交易資料、缺貨商品與 SKU 的訪客合併，以及規格提醒不產生逐項查詢。
- 再次購買只加入可購買數量並回報略過數量。
- MySQL 會驗證無 SKU 唯一鍵、owner XOR 約束與雙程序並發加入的原子性。

### B2B / B2C

- 一般會員使用 B2C 價格。
- 企業會員需有 approved business profile 才可使用 B2B 價格。
- B2B 最低採購量不足時不可結帳。

### 商家後台

- 商家可建立商品與 SKU。
- 商品圖片測試涵蓋累積 8 張限制、檔案／DB 失敗清理與刪除同步。
- 商家可回覆自己商品的問答。
- 商家只能出貨自己的 order item。
- 買家不可存取商家後台。

### 管理員後台

- 管理員可調整會員狀態與角色。
- 管理員可審核企業資料與商品狀態。
- 管理員可更新付款狀態，付款後訂單進入 processing。
- 管理員可建立優惠券與配送方式。
- 管理員可更新退貨狀態並同步訂單 return_status。

### 在地化

- 五種支援語系的 `ui.*` key 與 placeholder 集合必須一致。
- 結帳錯誤與成功訊息需依目前請求語系顯示。
- 通知保存 translation key，並在接收者查看時依目前語系翻譯。

### 健康檢查

- Liveness 不依賴資料庫、cache 或 session，外部依賴失敗時仍回傳 200。
- Readiness 在 migration 或核心 schema 缺失時回傳 503，migration 完成後回傳 200。
- 實際啟用的 Redis／database cache 與 session 依賴失敗時，readiness 回傳 503。

## 目前測試檔

- `FavoriteAndReturnTest.php`：收藏、地址簿、預設地址唯一與接替、再次購買、購物車清空、退貨。
- `OrderCheckoutServiceTest.php`：結帳、庫存、優惠券（含取消與付款失敗時歸還且不重複）、配送、B2B 價格。
- `PublicEndpointFlowTest.php`：公開端點、會員互動、通知與登入保護。
- `BackOfficeFlowTest.php`：商家後台、管理員後台與角色阻擋；賣家商品頁問答只查詢一次，避免多載入未使用資料；B2B 價格不得高於售價；過期的庫存表單不得覆寫期間售出的庫存；管理員不得停權或降級自己。
- `ServiceLogicFlowTest.php`：購物車狀態、價格、促銷、推薦。
- `RoleMiddlewareTest.php`：角色 middleware 基本阻擋。
- `ProductCatalogSearchTest.php`：Meilisearch 的 active、分類、價格與排序合約；同價格商品跨頁順序固定。
- `PruneGuestShoppingDataTest.php`：只清除過期訪客購物車與最近瀏覽，保留未過期資料與會員購物車。
- `AccountMaintenanceTest.php`：地址編輯擁有者與輸入驗證、預設狀態與歷史快照保留，以及通知重訪與首次已讀時間。
- `AdminDashboardPaginationTest.php`：七組獨立分頁、同時間穩定排序、查詢參數保留與角色權限。
- `PageAccessibilityTest.php`：各頁標題為「頁面 · 站名」、搜尋框與導覽列的可近用名稱，以及五語系導覽列標籤。
- `PaginationRenderingTest.php`：共用分頁的五語系文字、頁碼與查詢參數、首末頁停用方向，以及單頁不顯示導覽。
- `PasswordRecoveryTest.php`：訪客表單與登入阻擋、申請提示一致性、一次性與過期 token、密碼規則、敏感 old input 排除、節流、五語系實際郵件內容與固定 APP_URL。

`Tests\TestCase::actingAs()` 會同步設定原生 Session 密碼雜湊，使測試切換使用者等同重新登入。需要驗證舊登入失效時，請保存並還原原 Session，而非再次 `actingAs()`；`PasswordRecoveryTest` 已覆蓋此情境與登入／註冊尚未跟隨 redirect 的初始化。
- `CouponCreationTest.php`：正規化後的重複優惠碼驗證、正常新增與錯誤型別拒絕。
- `ProductReviewSubmissionTest.php`：重複評價保留首次內容、audit 一次、權限與訂單頁 eager loading。
- `ReturnRefundConsistencyTest.php`：兩個退款入口同步、既有不一致狀態補齊、庫存與 audit 冪等、非法轉移回滾。
- `CommerceRuleHardeningTest.php`：有啟用配送方式時結帳必選啟用中的方式、無配送方式時仍可結帳，以及規格負價差不得超過最低基本價。
- `OrderDetailPageTest.php`：擁有者看到金額明細與退貨紀錄、他人 403／訪客導向登入、已付款訂單不顯示取消。
- `PaymentGatewayTest.php`：綠界 CheckMacValue 符合官方範例、付款按鈕只對擁有者的未付款訂單顯示、綠界簽章表單與 CSP、付款通知只套用一次、竄改／金額不符／未付款／正式環境模擬付款不套用、未設定綠界金鑰時拒絕通知；Stripe 建立 Checkout Session 參數、金流故障返回訂單頁、webhook 簽章與時效驗證。
- `OrderEmailNotificationTest.php`：下單、付款、出貨、退貨核准／收到／退款依序各寄一封，取消與付款失敗各自寄送，不寄給賣家與管理員；信件主旨、金額與訂單連結正確，未登記 email 的會員不寄送。
- `CatalogSkuAndSubcategoryTest.php`：SKU 完全符合直接找到商品（未上架不顯示）、上層分類包含子分類商品、分類最多兩層、整單退貨退款後歸還優惠券。
- `CategoryManagementTest.php`：管理員建立／停用分類後目錄立即反映、`slug` 唯一與格式驗證、非管理員被拒；賣家只看到啟用分類並可指定商品分類。
- `GuestModeTest.php`：遊客模式可瀏覽與使用購物車、直接請求無法註冊／下單／付款／評價／提問、只有管理員可登入、關閉後恢復完整流程，以及五語系隱私權頁。
- `ExpiredOrderCancellationTest.php`：只取消逾期未付款訂單並回補一次庫存與優惠券、可停用、前往付款重新起算期限、付款與取消的先後結果。
- `LaunchSetupTest.php`：示範商品可重複匯入且不覆寫修改、管理員密碼只能互動輸入並符合規則、結帳次數限制依會員計算。
- `AccountSettingsTest.php`：變更 email 需目前密碼、訪客導向登入、個人資料更新且帳號／角色不可改、email 重複拒絕、變更密碼需目前密碼並保留目前 Session、其他裝置 Session 失效、全部標為已讀只影響自己的未讀通知。
- `BackOfficeEditingTest.php`：管理員編輯／停用優惠券（優惠碼不可改）與配送方式（停用後結帳不可選）、非管理員被拒；賣家編輯自己 SKU 並記錄庫存異動，過期庫存、跨商品與他人 SKU 被拒。

CI 的 Docker smoke test 會寫入 `uploads` volume、替換 app 容器，再確認同一檔案仍可由 `/storage/...` 讀取。
MySQL 工作流會實際並發切換預設地址，驗證會員鎖與唯一索引。
MySQL 9.7 workflow 會驗證購物車唯一性、雙重結帳、重複退貨、優惠券使用上限、交易 rollback、預設地址競態、併發評價與退款同步、付款確認與逾時取消競態，以及 full-text `EXPLAIN`；這些測試是 PR 與 `main` 的必要合併條件。
