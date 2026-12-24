# 容器化部署

## 初次部署

1. 複製 `.env.example` 為 `.env`，設定長度至少 32 字元的 `APP_KEY`、資料庫帳密與 `MYSQL_ROOT_PASSWORD`。
2. 將 `APP_URL` 設為正式 HTTPS 網址，並保留 `APP_DEBUG=false`、`SESSION_SECURE_COOKIE=true`。將 `TRUSTED_PROXIES` 設為實際反向代理的 IP／CIDR；多筆以逗號分隔，未設定時不信任任何代理，請勿使用 `*`。
3. 執行 `docker compose up -d --build`，服務預設只綁定 `127.0.0.1:8080`；應只允許設定於 `TRUSTED_PROXIES` 的反向代理連線，由其提供 TLS 並轉送標準 `X-Forwarded-*` 標頭，不可將 app port 直接暴露於公網。
4. 僅在單一部署工作程序執行 `docker compose exec app php artisan migrate --force`。

## 映像發布與核准

合併到 `main` 且 `Quality` 通過後，`Laravel CI` 會依序執行：

1. `Publish image`：建置映像，若有可修補的 CRITICAL 漏洞就停止；通過後推送到 `ghcr.io/honguan/covershopping:sha-<commit>`，並附上 GitHub 建置來源證明。
2. `Release to production`：等待 `production` environment 的審核者核准，再把 `production` 標籤指向同一個 digest，不重新建置。

`production` environment 必須設定 required reviewers，並只允許 `main` 部署；沒有設定時，發布不會等待核准。等待核准期間若 `main` 又有新 commit，舊的等待會取消，只需核准最新版本。

主機只從 GHCR 拉取映像，不需要讓 GitHub 登入主機。部署前先取得 `production` 標籤的 digest，並驗證來源：

```bash
gh attestation verify oci://ghcr.io/honguan/covershopping@sha256:<digest> \
  --repo Honguan/CoverShopping \
  --signer-workflow Honguan/CoverShopping/.github/workflows/modern-ci.yml \
  --source-ref refs/heads/main
```

退版時改用先前版本的 digest。退版不會還原資料庫，migration 必須與前一版程式相容。基底映像與 Actions 都固定版本，由 Dependabot 每週提出更新 PR。

## 更新與維運

### 密碼復原郵件

密碼復原連結固定使用 `APP_URL`，正式環境必須設定為會員可存取的 HTTPS 網址。`.env.example` 的 `MAIL_MAILER=log` 僅供本機開發，郵件內容會寫入應用程式日誌，不會寄至信箱；請限制日誌存取權限。

正式寄信請使用 `MAIL_MAILER=smtp`，設定 `MAIL_SCHEME`、`MAIL_HOST`、`MAIL_PORT`、`MAIL_USERNAME`、`MAIL_PASSWORD`、`MAIL_FROM_ADDRESS` 與 `MAIL_FROM_NAME`。常見 STARTTLS 使用 `MAIL_SCHEME=smtp`／587，隱式 TLS 使用 `MAIL_SCHEME=smtps`／465；以實際郵件服務設定為準。更新設定後重新部署以重建設定快取，並使用測試帳號確認收信與連結來源。

SMTP 可直接接上常見郵件服務，不需額外套件，例如 Gmail／Google Workspace（`smtp.gmail.com`，587，需應用程式密碼）、Amazon SES（`email-smtp.<region>.amazonaws.com`，587）、Mailgun（`smtp.mailgun.org`，587）、SendGrid（`smtp.sendgrid.net`，587，帳號為 `apikey`）、Postmark（`smtp.postmarkapp.com`，587）、Resend（`smtp.resend.com`，465，`MAIL_SCHEME=smtps`）。寄件地址網域須在郵件服務完成 SPF／DKIM 驗證。Compose 會把 `MAIL_*` 傳入 `app`、`scheduler` 與 `queue`，未設定時預設為 `log`。

目前復原郵件同步寄送；寄送失敗時須檢查郵件服務與應用程式日誌。未登記 email 的既有帳號不能使用郵件復原，註冊 email 仍維持選填。自動測試驗證通知內容與 token 流程，不代表正式 SMTP 已完成收信驗證。

新登入與註冊會記錄 Session 密碼雜湊；重設密碼後，舊登入會在下一次請求登出。部署前已存在、尚未記錄雜湊的 Session 會在第一次請求初始化，無法保證因部署前的密碼變更而立即失效；若維運要求撤銷這些舊 Session，須依實際 Session driver 安排登出切換。

更新版本後執行 `docker compose up -d --build`，再於單一工作程序執行 migration。容器啟動時會快取設定、路由與 Blade 畫面；不會自動 migration，避免多副本同時更新資料庫。Redis 提供快取、Session 與 Queue；資料庫、Redis 與 `storage/app/public` 分別使用 `database`、`redis`、`uploads` named volume 保留資料，啟動時會建立 `public/storage` 連結。

使用 `SCOUT_DRIVER=meilisearch` 時，搜尋欄位設定異動後執行 `php artisan scout:sync-index-settings`，模型欄位異動後再執行 `php artisan scout:import "App\\Models\\Product"`。

請定期備份 `uploads` volume，並在還原演練中確認 `/storage/...` 可讀取。此本機 volume 方案只適用單一 app 主機；多主機或多副本部署必須將 Laravel `public` disk 改為所有副本共用的物件儲存，不能各自使用本機 volume。

正式環境請將 MySQL、Redis、檔案儲存與 Queue worker 改為受管服務或獨立可水平擴充的工作程序。`/health/live` 只確認 Laravel 可啟動，供平台判斷是否重啟容器；`/health/ready` 會驗證 migration、核心資料表，以及目前啟用的 cache/session driver，只有回傳 200 才可導入流量。

部署時先等待 `/health/live`，再由單一工作程序執行 migration，最後等待 `/health/ready` 成功。Compose 的 `app` healthcheck 使用 readiness；migration 前回傳 503 是預期行為。CI 會自動驗證 migration 前失敗、migration 後成功與 cache/session 依賴失敗情境。

MySQL 的 healthcheck 必須使用應用程式帳密，以 TCP 連線至目標資料庫並執行 `SELECT 1`。初始化期間的暫時伺服器只開放 Unix socket，不能用 localhost 的 `mysqladmin ping` 當作就緒判斷；帳密錯誤或資料庫不存在時也必須保持 unhealthy。

### 線上付款

`PAYMENT_GATEWAY` 預設 `manual`（管理員在後台更新付款狀態）。啟用線上付款時，`APP_URL` 必須是金流可連線的 HTTPS 網址，並重新部署以重建設定快取。

- Stripe：設定 `PAYMENT_GATEWAY=stripe`、`STRIPE_SECRET`（`sk_live_…`／測試用 `sk_test_…`）與 `STRIPE_CURRENCY`（預設 `twd`）。在 Stripe Dashboard 新增 webhook 端點 `https://<網域>/payments/stripe/webhook`，訂閱 `checkout.session.completed` 與 `checkout.session.async_payment_succeeded`，將簽章密鑰填入 `STRIPE_WEBHOOK_SECRET`。可用付款方式（信用卡、Apple Pay、Google Pay 等）在 Stripe Dashboard 啟用。
- 綠界 ECPay：設定 `PAYMENT_GATEWAY=ecpay`、`ECPAY_MERCHANT_ID`、`ECPAY_HASH_KEY`、`ECPAY_HASH_IV`；測試環境使用 `ECPAY_MODE=stage` 與綠界公開的測試商店資料，正式上線改為 `production`。付款結果由 `https://<網域>/payments/ecpay/notify` 接收，會員可選擇信用卡、ATM、超商代碼／條碼等方式；ATM 與超商在實際繳費後才會通知付款成功。

金額不符或訂單已取消的付款通知不會套用，請在 audit log 搜尋 `payment.gateway.unmatched` 並至金流後台退款。

### 佇列與訂單通知信

訂單通知信經由佇列寄送。Compose 的 `queue` 服務以 `www-data` 執行 `php artisan queue:work --tries=3 --backoff=60`，與 `app` 共用映像與環境（`QUEUE_CONNECTION=redis`）；寄送失敗會重試 3 次，最終失敗寫入 `failed_jobs`，可用 `php artisan queue:retry all` 重送。更新程式後須重啟 `queue` 服務才會載入新程式碼。非 Compose 部署請以 Supervisor 或 systemd 常駐執行 `queue:work`。

### 排程

`shopping:prune-guest-data` 每日清理訪客購物車與最近瀏覽，保留天數由 `GUEST_DATA_RETENTION_DAYS`（預設 30）控制。Compose 的 `scheduler` 服務以 `www-data` 執行 `php artisan schedule:work`，與 `app` 共用映像與環境；它只等待 `db`、`redis` 健康，不等待 `app` readiness，migration 前排程指令若執行會失敗並記錄，不影響 `app`。排程使用 `onOneServer()`，多副本時需共用的 Redis cache，且每套部署只需執行一個 `scheduler`。非 Compose 部署請自行以 `schedule:work` 或每分鐘 cron 執行 `php artisan schedule:run`。
