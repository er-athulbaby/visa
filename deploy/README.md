# Deploying BOC Visa Portal on AWS (Ireland, eu-west-1)

This guide sets up everything on **one EC2 server** in AWS Ireland (`eu-west-1`):
- the Laravel app, served by nginx and PHP (Ubuntu's own version, 8.2 or newer)
- MySQL and Redis
- the background queue and scheduler

Files (passports, photos, visas) go to S3, emails go through Amazon SES, and payments go through Tap.

The portal runs at **https://pay.boc.bh**.

**What you need before starting**
- An AWS account you can sign in to as an admin.
- Access to BOC's DNS (to add the `pay` record and the SES email records).
- The Tap **live** keys (only at the end, after the sandbox test passes).
- About 2–3 hours, plus the wait for SES production access (usually 1 day).

---

## Part A — AWS console (one time)

### A1. Pick the Ireland region
In the AWS console's region selector (top right), choose **Europe (Ireland) eu-west-1**. Keep it there for every step below. It is on by default, so nothing needs enabling.

### A2. S3 bucket (applicant documents only)
**S3** → **Create bucket** `boc-visa-files`:
- Region **eu-west-1**
- Block *all* public access **ON**
- Encryption: leave the default (S3 applies its own free encryption automatically; nothing to set up)

It holds only the documents the app creates or receives. The app makes these folders itself:

| Folder | What's in it |
|---|---|
| `applicants/` | passport scans and photos |
| `visas/` | issued visa PDFs |
| `invoices/` | invoice and credit-note PDFs |

> Bucket names are global; if taken, add a suffix (e.g. `boc-visa-files-ie`) and use that name in `.env` → `AWS_BUCKET`.
> **Don't add an S3 expiry rule.** The app deletes passports, photos and visas itself, 30 days after the event ends, and invoices are financial records to keep.

### A3. IAM role for the server
**IAM** → **Policies** → **Create policy** → JSON:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Action": ["s3:ListBucket"],
      "Resource": "arn:aws:s3:::boc-visa-files" },
    { "Effect": "Allow", "Action": ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"],
      "Resource": "arn:aws:s3:::boc-visa-files/*" },
    { "Effect": "Allow", "Action": ["ses:SendEmail", "ses:SendRawEmail"], "Resource": "*" }
  ]
}
```
Name it `boc-visa-app`. Then **Roles** → **Create role** → AWS service **EC2** → attach `boc-visa-app` → name `boc-visa-ec2`.

The server uses this role, so **no AWS access keys go in `.env`**.

### A4. Email sending (SES): skip if using Microsoft 365
BOC sends through **Microsoft 365**, set up in the staff panel (Part E). Only do this step if you choose Amazon SES instead.

1. **SES** → **Identities** → **Create identity** → **Domain** → `boc.bh` (or a sub-domain such as `mail.boc.bh`), with Easy DKIM.
2. Add the 3 DKIM CNAME records it shows to BOC's DNS. Wait for **Verified**.
3. **Account dashboard** → **Request production access** (transactional email, describe: "visa application status, receipts and invoices to applicants"). Until approved, SES only sends to verified addresses.

### A5. Server (EC2)
**EC2** → **Launch instance**:
- Name `boc-visa`, image **Ubuntu Server 26.04 LTS** (24.04 also works), type **t3.medium**.
- Key pair: create one (`boc-visa.pem`) and keep it safe. It is the only way to sign in to the server over SSH.
- Network: **Create security group** with these rules:
  - SSH (22) from **BOC office IPs only**
  - HTTP (80) from anywhere
  - HTTPS (443) from anywhere
- Storage: **30 GB gp3**.
- Advanced details → IAM instance profile: **`boc-visa-ec2`**.

### A6. Fixed IP and DNS
1. **EC2 → Elastic IPs** → **Allocate** → **Associate** with the `boc-visa` instance.
2. In BOC's DNS, add an **A record**: `pay.boc.bh` → that Elastic IP.

### A7. Backups: daily disk snapshots
The database lives on the server's disk. A daily snapshot of that disk **is** the backup: it covers the database, `.env` and the app.

**EC2 → Lifecycle Manager** → **Create lifecycle policy**:
- Type: EBS snapshot policy
- Target: the instance's volume (tag the volume `Backup=boc-visa`)
- Schedule: daily at a quiet hour (e.g. 01:00 Bahrain time), keep 7 (or however many days BOC wants)

To restore: **EC2 → Snapshots** → pick one → **Create volume** → swap it onto the server (or launch a new server from it).

---

## Part B — Set up the server

Connect from your PC:
```
ssh -i boc-visa.pem ubuntu@<Elastic IP>
```

### B1. Packages
```bash
sudo apt update && sudo apt -y upgrade
sudo apt install -y nginx mysql-server redis-server tesseract-ocr poppler-utils supervisor \
  certbot python3-certbot-nginx unzip git acl nodejs npm composer \
  php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip \
  php-gd php-intl php-bcmath php-redis

php -v && node -v && composer --version     # check all three installed
```
- The PHP and Node.js packages have **no version number on purpose**: they install whatever version Ubuntu ships. The app needs PHP 8.2+ and Node 18+.
  - If one package name in an `apt install` line is wrong, apt installs **nothing** from that line. Read the output for errors.
- `tesseract-ocr` + `poppler-utils` power passport OCR (images and PDFs). The MRZ model ships inside the app.
- `php-redis` is needed because queue, cache and sessions all use Redis.
- Node.js is only used to build the CSS/JS.

### B2. PHP upload size
Passport scans and photos are up to 5 MB. PHP's default limit (2 MB) silently rejects them.
```bash
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
printf 'upload_max_filesize = 10M\npost_max_size = 12M\n' | sudo tee /etc/php/$PHPV/fpm/conf.d/99-visa-uploads.ini
sudo systemctl restart php$PHPV-fpm && systemctl is-active php$PHPV-fpm     # should print: active
```

### B3. Database
```bash
sudo mysql -e "CREATE DATABASE visa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'visa'@'localhost' IDENTIFIED BY '<strong password>';
  GRANT ALL ON visa.* TO 'visa'@'localhost';"
```
MySQL listens on localhost only by default on Ubuntu (`bind-address = 127.0.0.1`). Leave it that way.

### B4. Get the code
All finished work is on the **`master`** branch:
```bash
sudo mkdir -p /var/www && sudo chown ubuntu:ubuntu /var/www
git clone -b master https://github.com/er-athulbaby/visa.git /var/www/visa
cd /var/www/visa
```

### B5. Settings (`.env`)
```bash
cp deploy/.env.production.example .env
nano .env
```
Fill in at least:

| Key | Value |
|---|---|
| `APP_URL` | `https://pay.boc.bh` |
| `DB_PASSWORD` | the password from B3 |
| `MAIL_FROM_ADDRESS` | an address on the SES-verified domain, e.g. `visa@boc.bh` |
| `SUPPORT_EMAIL` | where applicants can write to for help |
| `AWS_BUCKET` | bucket name from A2 |
| `TAP_SECRET_KEY` | the Tap **test** key first (see Part D) |
| `INVOICE_ADDRESS` | BOC address printed on invoices |
| `ADMIN_IP_ALLOWLIST` | optional: comma-separated office IPs allowed into `/admin` |

`.env` holds secrets: never commit it or share it. Staff 2FA is **on** by default in production (`ADMIN_REQUIRE_2FA` unset = on).

### B6. Install and build
`storage/` and `bootstrap/cache/` must be writable by **both** the web server (`www-data`) and you (`ubuntu`, when running `composer` and `php artisan`). Set that once, including for files created later:
```bash
sudo chown -R ubuntu:www-data storage bootstrap/cache
sudo setfacl -R  -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
sudo setfacl -dR -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
```
Do **not** `chown` these folders to `www-data` only: `composer` and `artisan` then fail with "Permission denied".

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link          # serves event logos from storage/app/public
php artisan optimize && php artisan filament:optimize
```

### B7. Web server and HTTPS
```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/visa
sudo ln -s /etc/nginx/sites-available/visa /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
ls -l /run/php/php-fpm.sock          # must exist (points to the installed PHP); nginx.conf uses it
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d pay.boc.bh      # free HTTPS certificate, auto-renews
```
The DNS record from A6 must already point to the server for certbot to work.

### B8. Background queue and scheduler
```bash
sudo cp deploy/supervisor.conf /etc/supervisor/conf.d/visa.conf
sudo supervisorctl reread && sudo supervisorctl update
echo "* * * * * www-data cd /var/www/visa && php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/visa
```
- The queue sends emails and invoices.
- The scheduler runs payment reconciliation (every 10 min) and file clean-up (02:00).

### B9. First admin account
```bash
cd /var/www/visa
sudo -u www-data php artisan make:filament-user      # asks for name, email, password
sudo -u www-data php artisan visa:make-admin admin@boc.bh
```
Sign in at `https://pay.boc.bh/admin`. You will be asked to set up 2FA with an authenticator app. Then create the processor and finance users under **Staff users**.

> Do **not** run `db:seed` on production. The demo accounts are for local testing only.

### Load balancer or CloudFront? (not needed for this setup)
If an ALB or CloudFront is ever put in front of EC2, set trusted proxies in `bootstrap/app.php` **before** using `ADMIN_IP_ALLOWLIST`:
`->withMiddleware(fn ($m) => $m->trustProxies(at: '<ALB CIDR or *>'))`.
Without it, every visitor appears to come from the proxy's IP and the allowlist blocks everyone.

---

## Part C — Check it works
1. `php artisan schedule:list` shows `payments:reconcile` and `files:purge`.
2. The next day: **EC2 → Snapshots** shows the first `boc-visa` snapshot.
3. As an applicant:
   1. Register.
   2. Add an applicant and use "Read details from passport" with a real passport image.
   3. Pay with a **Tap test card**.
   4. Check that the receipt and invoice emails arrive.
4. As a processor: Issue visa (reference number optional) → Upload visa. The applicant receives the visa email.
5. Check `storage/logs/laravel.log` for errors. In particular, the Tap webhook `/webhooks/tap` must not show 403.
6. If you set `ADMIN_IP_ALLOWLIST`: opening `/admin` from another network returns 403.

## Part D — Go live with Tap
In the staff panel, **Settings → Payment (Tap)** holds both **test** and **live** keys (secret and public), plus a **Mode** switch. The app uses the secret key of the selected mode. Each field only accepts the matching kind of key (`sk_test_…`, `pk_test_…`, `sk_live_…`, `pk_live_…`).

1. While testing: Mode **Test**, enter the test keys, save, then **Test Tap connection**. Pay once with a Tap test card (Part C).
2. Going live, only after Part C passes: enter the **live** keys, switch Mode to **Live**, save, then **Test Tap connection**. It must say "Tap connection OK". Switching back to Test is one click.

Tap needs no webhook setting in its dashboard. Each payment tells Tap to call `https://pay.boc.bh/webhooks/tap`.

## Part E — Email and payment settings (staff panel)
Admins set these in **Settings** (staff panel sidebar). They override `.env`, are stored encrypted, and take effect without a restart. Keys are never shown again, only their last 4 characters; leave a key field blank to keep the saved one. **Send test email** and **Test Tap connection** check them. Every change is listed under "Recent changes", showing who changed which setting and when.

### Microsoft 365 email: one-time setup for BOC IT
1. **Entra admin centre** → **App registrations** → **New registration**, named `BOC Visa Portal` (single tenant). Note the **Application (client) ID** and **Directory (tenant) ID**.
2. **API permissions** → **Add** → **Microsoft Graph** → **Application permissions** → **Mail.Send** → **Grant admin consent**.
3. **Certificates & secrets** → **New client secret**. Copy the **value**, and note its **expiry date**: the secret must be renewed and re-entered in Settings before then, or email stops.
4. **Lock the app to the sending mailbox (important).** Without this, Mail.Send lets the app send as *any* BOC mailbox. In Exchange Online PowerShell:
   ```powershell
   New-ApplicationAccessPolicy -AppId <client id> -PolicyScopeGroupId visa-portal-senders@boc.bh -AccessRight RestrictAccess -Description "BOC Visa Portal sends only as visa@boc.bh"
   ```
   `visa-portal-senders@boc.bh` is a mail-enabled security group containing only `visa@boc.bh`. (Microsoft's newer RBAC for Applications does the same.)
5. In **Settings → Email**:
   - choose **Microsoft 365**;
   - From address `visa@boc.bh`;
   - enter the tenant ID, client ID and secret;
   - **Save**, then **Send test email**.

**Gmail instead:** choose **SMTP**, server `smtp.gmail.com`, port 587, TLS, the mailbox as username, and an **App Password** (the account needs 2-Step Verification).

---

## Updating to a new version
```bash
cd /var/www/visa && git pull origin master \
  && composer install --no-dev -o && npm ci && npm run build \
  && php artisan migrate --force && php artisan optimize && php artisan filament:optimize \
  && sudo supervisorctl restart visa-queue:*
```

## Rough monthly cost (eu-west-1, approximate)
| Item | Approx. USD/month |
|---|---|
| EC2 t3.medium (on-demand) | ~30 |
| 30 GB gp3 disk + 7 snapshots | ~4 |
| S3 | ~1–3 |
| SES | ~0.10 per 1,000 emails |
| Elastic IP (attached) | ~4 |
| **Total** | **~USD 40–45** |

A 1-year Savings Plan on EC2 cuts its cost by roughly 30–40%.
