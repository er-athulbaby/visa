# Deploying BOC Visa Portal on AWS (Bahrain, me-south-1)

This guide sets up everything on **one EC2 server** in AWS Bahrain:
- the Laravel app, served by nginx and PHP 8.3
- MySQL and Redis
- the background queue and scheduler

Files (passports, photos, visas) go to S3, emails go through Amazon SES, and payments go through Tap.

Replace `visa.boc.bh` everywhere with the real sub-domain.

**What you need before starting**
- An AWS account you can sign in to as an admin.
- Access to BOC's DNS (to add the `visa` record and the SES email records).
- The Tap **live** keys (only at the end, after the sandbox test passes).
- About 2–3 hours, plus the wait for SES production access (usually 1 day).

---

## Part A — AWS console (one time)

### A1. Turn on the Bahrain region
AWS console → account menu (top right) → **Account** → **AWS Regions** → **Middle East (Bahrain) me-south-1** → **Enable**. It takes a few minutes. Then switch the console's region selector to **Middle East (Bahrain)** and keep it there for every step below.

### A2. Encryption key (KMS)
**KMS** → **Create key** → Symmetric, Encrypt and decrypt → alias `boc-visa`. Note its ARN.

### A3. S3 buckets
**S3** → **Create bucket**, twice:

| Bucket | Settings |
|---|---|
| `boc-visa-files` | Region me-south-1 · Block *all* public access **ON** · Default encryption **SSE-KMS** with key `boc-visa` · Bucket key on |
| `boc-visa-backups` | Same as above, plus **Management → Lifecycle rule**: expire current versions after **30 days** |

> Bucket names are global; if taken, add a suffix (e.g. `boc-visa-files-bh`) and use that name in `.env`.
> **Check that default SSE-KMS encryption is on for `boc-visa-backups`** (Properties → Default encryption). The app relies on it for database backups.

### A4. IAM role for the server
**IAM** → **Policies** → **Create policy** → JSON (replace the key ARN):

```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Action": ["s3:ListBucket"],
      "Resource": ["arn:aws:s3:::boc-visa-files", "arn:aws:s3:::boc-visa-backups"] },
    { "Effect": "Allow", "Action": ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"],
      "Resource": ["arn:aws:s3:::boc-visa-files/*", "arn:aws:s3:::boc-visa-backups/*"] },
    { "Effect": "Allow", "Action": ["kms:Encrypt", "kms:Decrypt", "kms:GenerateDataKey"],
      "Resource": "<KMS key ARN from A2>" },
    { "Effect": "Allow", "Action": ["ses:SendEmail", "ses:SendRawEmail"], "Resource": "*" }
  ]
}
```
Name it `boc-visa-app`. Then **Roles** → **Create role** → AWS service **EC2** → attach `boc-visa-app` → name `boc-visa-ec2`.

The server uses this role, so **no AWS access keys go in `.env`**.

### A5. Email sending (SES)
1. **SES** → **Identities** → **Create identity** → **Domain** → `boc.bh` (or a sub-domain such as `mail.boc.bh`), with Easy DKIM.
2. Add the 3 DKIM CNAME records it shows to BOC's DNS. Wait for **Verified**.
3. **Account dashboard** → **Request production access** (transactional email, describe: "visa application status, receipts and invoices to applicants"). Until approved, SES only sends to verified addresses.

### A6. Server (EC2)
**EC2** → **Launch instance**:
- Name `boc-visa`, image **Ubuntu Server 24.04 LTS**, type **t3.medium**.
- Key pair: create one (`boc-visa.pem`) and keep it safe. It is the only way to sign in to the server over SSH.
- Network: **Create security group** with these rules:
  - SSH (22) from **BOC office IPs only**
  - HTTP (80) from anywhere
  - HTTPS (443) from anywhere
- Storage: **30 GB gp3**, **Encrypted** = yes.
- Advanced details → IAM instance profile: **`boc-visa-ec2`**.

### A7. Fixed IP and DNS
1. **EC2 → Elastic IPs** → **Allocate** → **Associate** with the `boc-visa` instance.
2. In BOC's DNS, add an **A record**: `visa.boc.bh` → that Elastic IP.

### A8. Daily disk snapshots
**EC2 → Lifecycle Manager** → **Create lifecycle policy**:
- Type: EBS snapshot policy
- Target: the instance's volume (tag the volume `Backup=boc-visa`)
- Schedule: daily, keep 7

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
  certbot python3-certbot-nginx unzip git \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
  php8.3-gd php8.3-intl php8.3-bcmath php8.3-redis

# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer

# Node 20 (only used to build the CSS/JS)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash - && sudo apt install -y nodejs
```
- `tesseract-ocr` + `poppler-utils` power passport OCR (images and PDFs). The MRZ model ships inside the app.
- `php8.3-redis` is needed because queue, cache and sessions all use Redis.

### B2. PHP upload size
Passport scans and photos are up to 5 MB. PHP's default limit (2 MB) silently rejects them.
```bash
printf 'upload_max_filesize = 10M\npost_max_size = 12M\n' | sudo tee /etc/php/8.3/fpm/conf.d/99-visa-uploads.ini
sudo systemctl restart php8.3-fpm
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
| `APP_URL` | `https://visa.boc.bh` |
| `DB_PASSWORD` | the password from B3 |
| `MAIL_FROM_ADDRESS` | an address on the SES-verified domain, e.g. `visa@boc.bh` |
| `SUPPORT_EMAIL` | where applicants can write to for help |
| `AWS_BUCKET` / `BACKUP_BUCKET` | bucket names from A3 |
| `TAP_SECRET_KEY` | the Tap **test** key first (see Part D) |
| `INVOICE_ADDRESS` | BOC address printed on invoices |
| `ADMIN_IP_ALLOWLIST` | optional: comma-separated office IPs allowed into `/admin` |

`.env` holds secrets: never commit it or share it. Staff 2FA is **on** by default in production (`ADMIN_REQUIRE_2FA` unset = on).

### B6. Install and build
```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate --force
php artisan migrate --force
php artisan optimize && php artisan filament:optimize
sudo chown -R www-data:www-data storage bootstrap/cache
```

### B7. Web server and HTTPS
```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/visa
sudo sed -i 's/visa.example.bh/visa.boc.bh/' /etc/nginx/sites-available/visa
sudo ln -s /etc/nginx/sites-available/visa /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d visa.boc.bh      # free HTTPS certificate, auto-renews
```
The DNS record from A7 must already point to the server for certbot to work.

### B8. Background queue and scheduler
```bash
sudo cp deploy/supervisor.conf /etc/supervisor/conf.d/visa.conf
sudo supervisorctl reread && sudo supervisorctl update
echo "* * * * * www-data cd /var/www/visa && php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/visa
```
- The queue sends emails and invoices.
- The scheduler runs payment reconciliation (every 10 min), the backup (01:00) and file clean-up (02:00).

### B9. First admin account
```bash
cd /var/www/visa
sudo -u www-data php artisan make:filament-user      # asks for name, email, password
sudo -u www-data php artisan visa:make-admin admin@boc.bh
```
Sign in at `https://visa.boc.bh/admin`. You will be asked to set up 2FA with an authenticator app. Then create the processor and finance users under **Staff users**.

> Do **not** run `db:seed` on production. The demo accounts are for local testing only.

### Load balancer or CloudFront? (not needed for this setup)
If an ALB or CloudFront is ever put in front of EC2, set trusted proxies in `bootstrap/app.php` **before** using `ADMIN_IP_ALLOWLIST`:
`->withMiddleware(fn ($m) => $m->trustProxies(at: '<ALB CIDR or *>'))`.
Without it, every visitor appears to come from the proxy's IP and the allowlist blocks everyone.

---

## Part C — Check it works
1. `php artisan schedule:list` shows `payments:reconcile`, `db:backup`, `files:purge`.
2. `sudo -u www-data php artisan db:backup`. A file appears in `s3://boc-visa-backups/mysql/`.
3. As an applicant:
   1. Register.
   2. Add an applicant and use "Read details from passport" with a real passport image.
   3. Pay with a **Tap test card**.
   4. Check that the receipt and invoice emails arrive.
4. As a processor: Claim → Applied → Issue visa. The applicant receives the visa email.
5. Check `storage/logs/laravel.log` for errors. In particular, the Tap webhook `/webhooks/tap` must not show 403.
6. If you set `ADMIN_IP_ALLOWLIST`: opening `/admin` from another network returns 403.

## Part D — Go live with Tap
Only after Part C passes: put the Tap **live** secret key in `.env` → `TAP_SECRET_KEY`, then run `php artisan optimize`.

Tap needs no webhook setting in its dashboard. Each payment tells Tap to call `https://visa.boc.bh/webhooks/tap`.

---

## Updating to a new version
```bash
cd /var/www/visa && git pull origin master \
  && composer install --no-dev -o && npm ci && npm run build \
  && php artisan migrate --force && php artisan optimize && php artisan filament:optimize \
  && sudo supervisorctl restart visa-queue:*
```

## Rough monthly cost (me-south-1, approximate)
| Item | Approx. USD/month |
|---|---|
| EC2 t3.medium (on-demand) | ~40 |
| 30 GB gp3 disk + 7 snapshots | ~5 |
| S3 + KMS | ~2–5 |
| SES | ~0.10 per 1,000 emails |
| Elastic IP (attached) | ~4 |
| **Total** | **~USD 50–55** |

A 1-year Savings Plan on EC2 cuts its cost by roughly 30–40%.
