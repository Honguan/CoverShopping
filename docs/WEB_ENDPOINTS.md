# Web Endpoints 契約

目前沒有 `routes/api.php`；本文件描述 `routes/web.php` 的現行 Web endpoints。這些端點回傳 Blade 頁面或 redirect，不是 JSON REST API。

## Operations

| Method | Path | 說明 |
| --- | --- | --- |
| GET | `/health/live` | Liveness；Laravel 可啟動即回傳 200，不檢查外部依賴。 |
| GET | `/health/ready` | Readiness；migration、核心 schema 與啟用中的 cache/session 依賴可用時回傳 200，否則回傳 503。 |

## 遊客模式

`GUEST_MODE=true` 時，`register`、`register.store`、`password.*`、`checkout.store`、`orders.pay`、`reviews.store`、`questions.store` 一律拒絕：需登入的端點先將訪客導向登入，其餘情況（包含管理員）回傳 403。`login.store` 只接受管理員，已登入的其他角色會在下一次請求登出。

## Catalog

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/` | `catalog.index` | 商品列表、分類、熱門商品、最近瀏覽。`q` 完全符合某個 SKU 時直接列出該商品；`category` 為上層分類時一併列出子分類商品。 |
| GET | `/products/{product}` | `catalog.show` | 商品詳情、多圖、SKU、相關商品，以及各 10 筆分頁的評價與問答；頁碼參數為 `reviews_page`、`questions_page`。 |
| GET | `/privacy` | `privacy` | 隱私權說明；內容依是否為遊客模式調整。 |

## Auth

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/login` | `login` | 登入頁。 |
| POST | `/login` | `login.store` | 登入並合併訪客購物車。 |
| GET | `/register` | `register` | 註冊頁。 |
| POST | `/register` | `register.store` | 建立 customer 帳號並登入。 |
| GET | `/forgot-password` | `password.request` | 訪客申請密碼復原。 |
| POST | `/forgot-password` | `password.email` | 依 email 寄送復原連結；成功與不存在帳號使用同一提示，並限制頻率。 |
| GET | `/reset-password/{token}` | `password.reset` | 訪客輸入新密碼。 |
| POST | `/reset-password` | `password.update` | 驗證一次性 token、新密碼與確認欄位；成功後返回登入頁。 |
| POST | `/logout` | `logout` | 登出並重建 session token。 |

## Cart / Checkout / Orders

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/cart` | `cart.index` | 顯示購物車、狀態提醒、結帳預設地址與配送。 |
| POST | `/cart/items` | `cart.items.store` | 加入商品或 SKU 到 user/session 購物車；商品有啟用 SKU 時必須傳入該商品的有效 `product_variant_id`。 |
| DELETE | `/cart/items` | `cart.items.clear` | 清空目前 user/session 購物車。 |
| PATCH | `/cart/items/{cartItem}` | `cart.items.update` | 調整單一購物車項目數量。 |
| DELETE | `/cart/items/{cartItem}` | `cart.items.destroy` | 移除單一購物車項目。 |
| POST | `/checkout` | `checkout.store` | 建立訂單、扣庫存、套用優惠與運費；每位會員每分鐘最多 5 次，超過回傳 429。 |
| GET | `/orders` | `orders.index` | 會員訂單列表。 |
| GET | `/orders/{order}` | `orders.show` | 會員訂單詳情：金額明細、配送、逐項單價與出貨狀態、退貨紀錄；只限訂單擁有者（`OrderPolicy::view`）。 |
| POST | `/orders/{order}/reorder` | `orders.reorder` | 將可購買商品再次加入購物車。 |
| POST | `/orders/{order}/pay` | `orders.pay` | 線上付款（`PAYMENT_GATEWAY` 為 `stripe` 或 `ecpay` 時）；限擁有者的未付款待處理訂單，每分鐘 10 次。Stripe 轉址至 Checkout，ECPay 回傳自動送出的簽章表單。 |
| POST | `/payments/stripe/webhook` | `payments.stripe.webhook` | Stripe webhook；驗證 `Stripe-Signature`（5 分鐘內），`checkout.session.completed`／`async_payment_succeeded` 且已付款才確認；簽章錯誤回 400。免 CSRF。 |
| POST | `/payments/ecpay/notify` | `payments.ecpay.notify` | 綠界 ReturnURL；驗證 CheckMacValue 與 MerchantID（`ECPAY_MERCHANT_ID`、`ECPAY_HASH_KEY`、`ECPAY_HASH_IV` 任一未設定時一律拒絕），`RtnCode=1` 才確認，正式環境忽略模擬付款；成功回 `1|OK`，驗章失敗回 400。免 CSRF。 |
| POST | `/orders/{order}/cancel` | `orders.cancel` | 取消自己的未付款待處理訂單並回補庫存。 |

## Account / Engagement

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/account` | `account.edit` | 會員帳號設定：個人資料與變更密碼。 |
| PATCH | `/account` | `account.update` | 更新姓名、email（不可與他人重複）與生日；變更或清除 email 時須提供正確的 `current_password`，每分鐘 5 次；帳號與角色不可改。 |
| PUT | `/account/password` | `account.password` | 驗證目前密碼後變更密碼，每分鐘 5 次；目前 Session 保持登入，其他裝置的 Session 與記住我登入失效。 |
| GET | `/addresses` | `addresses.index` | 地址簿。 |
| POST | `/addresses` | `addresses.store` | 新增地址，可設為預設。 |
| PATCH | `/addresses/{address}` | `addresses.update` | 編輯自己的既有地址；保留預設狀態及歷史訂單地址快照。 |
| PATCH | `/addresses/{address}/default` | `addresses.default` | 原子切換預設地址；每位會員最多一筆。 |
| DELETE | `/addresses/{address}` | `addresses.destroy` | 刪除自己的地址；刪除預設地址時由最新剩餘地址接替。 |
| POST | `/products/{product}/favorite` | `favorites.store` | 收藏商品。 |
| GET | `/favorites` | `favorites.index` | 登入會員自己的收藏清單，每頁 24 筆、依收藏時間與 ID 遞減排序；下架商品保留移除功能，不提供購買控制。 |
| DELETE | `/products/{product}/favorite` | `favorites.destroy` | 取消收藏。 |
| POST | `/products/{product}/reviews` | `reviews.store` | 對已出貨或完成訂單商品評價；重送保留首次評價，不新增或覆寫。 |
| POST | `/products/{product}/questions` | `questions.store` | 對商品提問；每位會員每分鐘最多 5 次，超過回傳 429。 |
| POST | `/orders/{order}/returns` | `returns.store` | 對已出貨或完成訂單申請退貨。 |
| GET | `/notifications` | `notifications.index` | 會員通知列表。 |
| PATCH | `/notifications/read-all` | `notifications.read_all` | 將自己所有未讀通知標為已讀，已讀通知保留原讀取時間。 |
| PATCH | `/notifications/{notification}/read` | `notifications.read` | 標記自己的通知為已讀，保留首次讀取時間；已讀通知可從列表重新開啟。 |
| GET | `/business-profile` | `business_profile.edit` | 企業資料頁。 |
| POST | `/business-profile` | `business_profile.store` | 送出 B2B 企業審核資料。 |

## Seller

所有 seller endpoints 需 `auth` 且角色為 `seller` 或 `admin`。

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/seller/products` | `seller.products.index` | 商家商品、低庫存與問答管理。 |
| POST | `/seller/products` | `seller.products.store` | 建立商品，seller 預設 pending。 |
| PATCH | `/seller/products/{product}` | `seller.products.update` | 更新自己的商品。 |
| DELETE | `/seller/products/{product}/images/{productImage}` | `seller.products.images.destroy` | 刪除自己的商品圖片並同步移除檔案。 |
| POST | `/seller/products/{product}/variants` | `seller.products.variants.store` | 建立商品 SKU。 |
| PATCH | `/seller/products/{product}/variants/{variant}` | `seller.products.variants.update` | 更新 SKU 規格、價差、庫存與啟用狀態；SKU 代碼不可改，須屬於該商品，庫存以 `expected_inventory` 防止覆寫期間訂單異動，並寫入 `inventory_movements`。 |
| GET | `/seller/orders/export` | `seller.orders.export` | 匯出自己的訂單明細 CSV，包含 B2B 採購單號。 |
| GET | `/seller/orders` | `seller.orders.index` | 商家訂單明細。 |
| PATCH | `/seller/orders/{order}/items/{orderItem}/ship` | `seller.orders.items.ship` | 出貨自己的訂單明細。 |
| POST | `/seller/questions/{productQuestion}/answers` | `seller.questions.answer` | 回覆自己商品的問答。 |

## Admin

所有 admin endpoints 需 `auth` 且角色為 `admin`。

| Method | Path | Route name | 說明 |
| --- | --- | --- | --- |
| GET | `/admin/dashboard` | `admin.dashboard` | 八組管理清單各自每頁 10 筆；使用 `users_page`、`products_page`、`orders_page`、`coupons_page`、`shipping_methods_page`、`categories_page`、`returns_page`、`business_profiles_page` 獨立頁碼。 |
| PATCH | `/admin/users/{user}/status` | `admin.users.status` | 更新會員狀態或角色；管理員不得停權或降級自己的帳號（回傳驗證錯誤）。 |
| PATCH | `/admin/business-profiles/{businessProfile}` | `admin.business_profiles.status` | 審核企業資料。 |
| PATCH | `/admin/products/{product}/status` | `admin.products.status` | 審核商品狀態。 |
| PATCH | `/admin/orders/{order}/payment` | `admin.orders.payment` | 依合法狀態機更新付款狀態；失敗付款會取消訂單並回補庫存。 |
| POST | `/admin/coupons` | `admin.coupons.store` | 建立優惠券。 |
| PATCH | `/admin/coupons/{coupon}` | `admin.coupons.update` | 更新優惠券內容與啟用狀態；優惠碼不可改。 |
| POST | `/admin/shipping-methods` | `admin.shipping_methods.store` | 建立配送方式。 |
| PATCH | `/admin/shipping-methods/{shippingMethod}` | `admin.shipping_methods.update` | 更新配送方式名稱、運費、排序與啟用狀態；停用後結帳不可再選。 |
| POST | `/admin/categories` | `admin.categories.store` | 建立分類；`slug` 必須唯一且只含英數、`-`、`_`；`parent_id` 可選，只能指定最上層分類（最多兩層）。 |
| PATCH | `/admin/categories/{category}` | `admin.categories.update` | 更新分類名稱、`slug`、上層分類與啟用狀態；已有子分類者必須維持最上層；儲存後立即清除商品目錄的分類快取，停用分類不再出現在目錄篩選與賣家選單。 |
| PATCH | `/admin/returns/{returnRequest}` | `admin.returns.status` | 更新退貨狀態。 |
