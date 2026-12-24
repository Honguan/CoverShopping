# 容器化部署

## 初次部署

以下步驟在主機上執行已發布的映像，不在主機建置。`APP_IMAGE` 的 digest 取得與驗證方式見「主機更新順序」第 1 步。

1. 將 `docker-compose.yml` 與 `docker-compose.release.yml`（須與映像來自同一個 commit）放到主機，並在同一個資料夾建立只有維運者可讀的 `.env`（`chmod 600 .env`）。密碼與金鑰請自行產生，不要寫進 repository：

   ```dotenv
   COMPOSE_FILE=docker-compose.yml:docker-compose.release.yml
   APP_IMAGE=ghcr.io/honguan/covershopping@sha256:<digest>
   APP_KEY=<docker run --rm --entrypoint php "$APP_IMAGE" artisan key:generate --show 的輸出>
   APP_URL=https://<網域>
   DB_USERNAME=covershopping
   DB_PASSWORD=<隨機密碼>
   MYSQL_ROOT_PASSWORD=<另一組隨機密碼>
   GUEST_MODE=true
   ```

2. 執行 `docker compose up -d db redis`，再執行 `docker compose run --rm app php artisan migrate --force`。
3. 執行 `docker compose up -d --wait`，等待 `/health/ready` 成功。服務只綁定 `127.0.0.1:8080`，不可直接暴露於公網。
4. 建立第一個管理員。密碼只能在提示中輸入，沒有預設密碼，也不會出現在指令紀錄：

   ```bash
   docker compose exec app php artisan shopping:create-admin <帳號> --name="<顯示名稱>"
   ```

5. 需要示範商品時執行下列指令。商品皆為虛構，可重複執行，既有資料與後台修改不會被覆寫：

   ```bash
   docker compose exec app php artisan db:seed --class=DemoCatalogSeeder --force
   ```

6. 將反向代理或 Cloudflare Tunnel 指向 `http://127.0.0.1:8080`，再依「反向代理與 Cloudflare Tunnel」檢查。

從原始碼建置時改用 `docker compose up -d --build`，並自行設定 `TRUSTED_PROXIES`。

### 作品展示與訂單設定

| 變數 | Compose 預設 | 說明 |
| --- | --- | --- |
| `GUEST_MODE` | `true` | 遊客模式。訪客可瀏覽商品與使用購物車；伺服器端拒絕註冊、密碼復原、下單、線上付款、評價與提問，並在每一頁標示「作品展示，不出貨」。只有管理員能從 `/login` 登入（導覽列不顯示連結），既有的會員與賣家登入會在下一次請求登出。設為 `false` 即恢復完整商店。 |
| `UNPAID_ORDER_EXPIRY_MINUTES` | `14400`（10 天） | 未付款訂單自動取消並釋放庫存前的分鐘數，從下單或最近一次前往付款起算；`0` 代表停用。 |

`GUEST_MODE` 在 `.env.example`（本機開發）與程式的預設值是 `false`；不使用 Compose 部署公開站時須自行設為 `true`。修改後執行 `docker compose up -d` 重建容器。

啟用線上付款時，`UNPAID_ORDER_EXPIRY_MINUTES` 應大於金流的繳費期限：綠界超商代碼預設 10080 分鐘（7 天）。期限太短時，會員可能在訂單取消後才繳費，該筆款項須人工退款。採人工確認付款時，也要留足管理員更新付款狀態的時間。

第一次更新到有自動取消功能的版本時，已逾期的未付款訂單會在五分鐘內被取消並寄出取消通知；不希望如此時，先將 `UNPAID_ORDER_EXPIRY_MINUTES` 設為 `0`。從舊系統匯入的訂單（`LEGACY-`）不會自動取消。

### 反向代理與 Cloudflare Tunnel

`TRUSTED_PROXIES` 是連入 app 容器的代理 IP／CIDR，多筆以逗號分隔，請勿使用 `*`。app 只採用受信任代理送來的 `X-Forwarded-For`（訪客 IP）與 `X-Forwarded-Proto`（HTTPS），忽略 `X-Forwarded-Host`、`X-Forwarded-Port` 與 `X-Forwarded-Prefix`；代理須保留原始 `Host`。

- `cloudflared` 直接安裝在主機：容器看到的來源是 Compose 網路的閘道。`docker-compose.release.yml` 固定網段 `172.30.80.0/24`，並預設信任閘道 `172.30.80.1`，不需設定 `TRUSTED_PROXIES`。不要填 Cloudflare 的公開 IP 範圍，它們不會直接連到容器。網段與主機既有網路衝突時，兩處須一起修改。
- `cloudflared` 以容器加入同一個 Compose 網路：將 `TRUSTED_PROXIES` 設為 `172.30.80.0/24`。

Cloudflare 會把實際連線 IP 加在 `X-Forwarded-For` 最後面，訪客自行帶入的值排在前面而不會被採用；`X-Forwarded-Proto` 則由 Cloudflare 覆寫。設定錯誤時，所有訪客會共用同一個 IP，一個人觸發次數限制就會擋住所有人。上線後請確認：

1. 首頁原始碼的連結是 `https://<網域>/...`，回應含 `Strict-Transport-Security`。
2. 管理員執行一次後台操作後，audit log 的 `ip` 是自己的對外 IP，不是 `172.30.80.1`：

   ```bash
   docker compose exec app php artisan tinker --execute='dump(App\Models\AuditLog::latest("id")->value("ip"));'
   ```

## 映像發布與核准

合併到 `main` 且 `Quality` 通過後，`Publish image` 會建置映像；若有可修補的 CRITICAL 漏洞，或用這個映像啟動整套服務失敗，就停止。通過後推送到 `ghcr.io/honguan/covershopping:sha-<commit>`，並附上 GitHub 建置來源證明。這一步不會發布到正式環境。

要發布時：

1. 到 GitHub Actions 的 `Release` 按 `Run workflow`。`commit` 留空代表 `main` 最新版本；退版則填舊版本的完整 commit SHA。
2. `Verify image` 確認該 commit 的映像存在，而且由 `main` 的 `Laravel CI` 建置。
3. 在 `production` environment 核准後，才會附上發布證明，並把 `production` 標籤指向同一個 digest，不重新建置。

`production` environment 必須設定 required reviewers，並只允許 `main` 部署；沒有設定時，發布不會等待核准。

### 主機更新順序

主機使用 `docker-compose.yml` 與 `docker-compose.release.yml`，兩個檔案須與映像來自同一個 commit。在 `.env` 設定下列內容後，`docker compose` 只會執行已發布的映像，不會在主機建置：

```dotenv
COMPOSE_FILE=docker-compose.yml:docker-compose.release.yml
APP_IMAGE=ghcr.io/honguan/covershopping@sha256:<digest>
```

每次更新依序執行，任一步失敗就停止：

1. 取得 `production` 標籤的 digest，並驗證發布證明。`production` 標籤本身可以被改動，不能取代這項驗證：

   ```bash
   docker buildx imagetools inspect ghcr.io/honguan/covershopping:production --format '{{.Manifest.Digest}}'

   gh attestation verify oci://ghcr.io/honguan/covershopping@sha256:<digest> \
     --repo Honguan/CoverShopping \
     --signer-workflow Honguan/CoverShopping/.github/workflows/release.yml \
     --source-ref refs/heads/main \
     --predicate-type https://github.com/Honguan/CoverShopping/release/v1
   ```

   `gh` 需要登入才能查詢證明。主機的 `GH_TOKEN` 請使用只能讀取公開 repository、沒有其他權限的 fine-grained token。
2. 記下目前的 `APP_IMAGE`，換成新的 digest，再執行 `docker compose pull app scheduler queue`。
3. 執行 `docker compose stop queue scheduler`，等待執行中的工作完成。
4. 備份資料庫，並確認檔案結尾有 `Dump completed`：

   ```bash
   docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump --user=root --single-transaction --routines --set-gtid-purged=OFF "$MYSQL_DATABASE"' > backup.sql
   tail -n 1 backup.sql
   ```

5. 執行 `docker compose run --rm app php artisan migrate --force`，以新映像更新資料庫。
6. 執行 `docker compose up -d --wait`，等待 `/health/ready` 成功。

健康檢查失敗時，把 `APP_IMAGE` 改回先前的 digest，再執行 `docker compose up -d --wait`。

- 更新期間舊版程式會使用新的資料庫結構，因此 migration 只新增；刪除或改名留到下一次發布。無法避免破壞性變更時，第 3 步須一併停止 `app`。
- MySQL 升級後，資料目錄不能再由舊版開啟。變更 `db` 映像版本前先完成備份，並依官方支援的 LTS 順序升級（8.4 → 9.7）。
- 正式環境不執行 `migrate:rollback`。還原資料庫會遺失備份後的訂單，只能由維運者人工決定。

基底映像、Actions 與套件由 Dependabot 每週提出更新 PR。

## 更新與維運

### 密碼復原郵件

密碼復原連結固定使用 `APP_URL`，正式環境必須設定為會員可存取的 HTTPS 網址。`.env.example` 的 `MAIL_MAILER=log` 僅供本機開發，郵件內容會寫入應用程式日誌，不會寄至信箱；請限制日誌存取權限。

正式寄信請使用 `MAIL_MAILER=smtp`，設定 `MAIL_SCHEME`、`MAIL_HOST`、`MAIL_PORT`、`MAIL_USERNAME`、`MAIL_PASSWORD`、`MAIL_FROM_ADDRESS` 與 `MAIL_FROM_NAME`。常見 STARTTLS 使用 `MAIL_SCHEME=smtp`／587，隱式 TLS 使用 `MAIL_SCHEME=smtps`／465；以實際郵件服務設定為準。更新設定後重新部署以重建設定快取，並使用測試帳號確認收信與連結來源。

SMTP 可直接接上常見郵件服務，不需額外套件，例如 Gmail／Google Workspace（`smtp.gmail.com`，587，需應用程式密碼）、Amazon SES（`email-smtp.<region>.amazonaws.com`，587）、Mailgun（`smtp.mailgun.org`，587）、SendGrid（`smtp.sendgrid.net`，587，帳號為 `apikey`）、Postmark（`smtp.postmarkapp.com`，587）、Resend（`smtp.resend.com`，465，`MAIL_SCHEME=smtps`）。寄件地址網域須在郵件服務完成 SPF／DKIM 驗證。Compose 會把 `MAIL_*` 傳入 `app`、`scheduler` 與 `queue`，未設定時預設為 `log`。

目前復原郵件同步寄送；寄送失敗時須檢查郵件服務與應用程式日誌。未登記 email 的既有帳號不能使用郵件復原，註冊 email 仍維持選填。自動測試驗證通知內容與 token 流程，不代表正式 SMTP 已完成收信驗證。

新登入與註冊會記錄 Session 密碼雜湊；重設密碼後，舊登入會在下一次請求登出。部署前已存在、尚未記錄雜湊的 Session 會在第一次請求初始化，無法保證因部署前的密碼變更而立即失效；若維運要求撤銷這些舊 Session，須依實際 Session driver 安排登出切換。

正式主機依「主機更新順序」更新；從原始碼執行時，使用 `docker compose up -d --build`，再於單一工作程序執行 migration。容器啟動時會快取設定、路由與 Blade 畫面；不會自動 migration，避免多副本同時更新資料庫。Redis 提供快取、Session 與 Queue；資料庫、Redis 與 `storage/app/public` 分別使用 `database`、`redis`、`uploads` named volume 保留資料，啟動時會建立 `public/storage` 連結。

使用 `SCOUT_DRIVER=meilisearch` 時，搜尋欄位設定異動後執行 `php artisan scout:sync-index-settings`，模型欄位異動後再執行 `php artisan scout:import "App\\Models\\Product"`。

請定期備份 `uploads` volume，並在還原演練中確認 `/storage/...` 可讀取。此本機 volume 方案只適用單一 app 主機；多主機或多副本部署必須將 Laravel `public` disk 改為所有副本共用的物件儲存，不能各自使用本機 volume。

正式環境請將 MySQL、Redis、檔案儲存與 Queue worker 改為受管服務或獨立可水平擴充的工作程序。`/health/live` 只確認 Laravel 可啟動，供平台判斷是否重啟容器；`/health/ready` 會驗證 migration、核心資料表，以及目前啟用的 cache/session driver，只有回傳 200 才可導入流量。

首次部署時先等待 `/health/live`，再由單一工作程序執行 migration，最後等待 `/health/ready` 成功。Compose 的 `app` healthcheck 使用 readiness；migration 前回傳 503 是預期行為。CI 會自動驗證 migration 前失敗、migration 後成功與 cache/session 依賴失敗情境。

MySQL 的 healthcheck 必須使用應用程式帳密，以 TCP 連線至目標資料庫並執行 `SELECT 1`。初始化期間的暫時伺服器只開放 Unix socket，不能用 localhost 的 `mysqladmin ping` 當作就緒判斷；帳密錯誤或資料庫不存在時也必須保持 unhealthy。

### 線上付款

`PAYMENT_GATEWAY` 預設 `manual`（管理員在後台更新付款狀態）。啟用線上付款時，`APP_URL` 必須是金流可連線的 HTTPS 網址，並重新部署以重建設定快取。

- Stripe：設定 `PAYMENT_GATEWAY=stripe`、`STRIPE_SECRET`（`sk_live_…`／測試用 `sk_test_…`）與 `STRIPE_CURRENCY`（預設 `twd`）。在 Stripe Dashboard 新增 webhook 端點 `https://<網域>/payments/stripe/webhook`，訂閱 `checkout.session.completed` 與 `checkout.session.async_payment_succeeded`，將簽章密鑰填入 `STRIPE_WEBHOOK_SECRET`。可用付款方式（信用卡、Apple Pay、Google Pay 等）在 Stripe Dashboard 啟用。
- 綠界 ECPay：設定 `PAYMENT_GATEWAY=ecpay`、`ECPAY_MERCHANT_ID`、`ECPAY_HASH_KEY`、`ECPAY_HASH_IV`；測試環境使用 `ECPAY_MODE=stage` 與綠界公開的測試商店資料，正式上線改為 `production`。付款結果由 `https://<網域>/payments/ecpay/notify` 接收，會員可選擇信用卡、ATM、超商代碼／條碼等方式；ATM 與超商在實際繳費後才會通知付款成功。

金額不符或訂單已取消（包含逾時自動取消）的付款通知不會套用，請在 audit log 搜尋 `payment.gateway.unmatched` 並至金流後台退款。

### 佇列與訂單通知信

訂單通知信經由佇列寄送。Compose 的 `queue` 服務以 `www-data` 執行 `php artisan queue:work --tries=3 --backoff=60`，與 `app` 共用映像與環境（`QUEUE_CONNECTION=redis`）；寄送失敗會重試 3 次，最終失敗寫入 `failed_jobs`，可用 `php artisan queue:retry all` 重送。停止時會先完成執行中的工作，最多等待 90 秒。更新程式後須重啟 `queue` 服務才會載入新程式碼。非 Compose 部署請以 Supervisor 或 systemd 常駐執行 `queue:work`。

### 排程

`shopping:cancel-expired-orders` 每 5 分鐘取消逾期未付款訂單並釋放庫存（見 `UNPAID_ORDER_EXPIRY_MINUTES`）；單筆失敗會寫入日誌並於下次重試。

`shopping:prune-guest-data` 每日清理訪客購物車與最近瀏覽，保留天數由 `GUEST_DATA_RETENTION_DAYS`（預設 30）控制。Compose 的 `scheduler` 服務以 `www-data` 執行 `php artisan schedule:work`，與 `app` 共用映像與環境；它只等待 `db`、`redis` 健康，不等待 `app` readiness，migration 前排程指令若執行會失敗並記錄，不影響 `app`。排程使用 `onOneServer()`，多副本時需共用的 Redis cache，且每套部署只需執行一個 `scheduler`。非 Compose 部署請自行以 `schedule:work` 或每分鐘 cron 執行 `php artisan schedule:run`。
