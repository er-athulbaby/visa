# Staff Settings: Email and Payment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admins set the email method (SMTP or Microsoft 365) and the Tap secret key in a staff-panel Settings page. The keys are stored encrypted and applied without editing `.env`.

**Architecture:**
- An `AppSettings` service stores values in a `settings` table, with secrets encrypted, and logs every change in `setting_changes`.
- On every boot it overrides `config()` (`mail.*`, `visa.tap.secret_key`). Everything already reads those at call time, so nothing downstream changes.
- Microsoft 365 is a custom Laravel mailer registered with `Mail::extend('microsoft-graph', …)` on top of `symfony/microsoft-graph-mailer`.
- A Filament page edits the settings, runs the two tests, and shows the change log.

**Tech Stack:** Laravel 12, Filament v5, Pest, `symfony/microsoft-graph-mailer` ^7.4 (PHP ≥ 8.2) + `symfony/http-client`.

**Spec:** `docs/superpowers/specs/2026-12-20-staff-settings-email-payment-design.md`

## Global Constraints
- **Page:** label **"Settings"**, **admins only** (`Role::Admin`). Processors and finance get 403 and no menu item.
- **Secret keys:** `smtp_password`, `m365_client_secret`, `tap_secret_key`.
  - Stored encrypted (Laravel `encrypted` cast).
  - Shown only as `••••` + the last 4 characters.
  - A blank input keeps the saved value.
- **Plain keys:** `mail_method` (`smtp`|`microsoft-graph`), `mail_from_address`, `mail_from_name`, `smtp_host`, `smtp_port` (default 587), `smtp_encryption` (`tls`|`ssl`|`none`), `smtp_username`, `m365_tenant_id`, `m365_client_id`.
- **Fallback:** a key with no saved value falls back to the existing `.env`/config. With nothing saved, behaviour is exactly as today.
- **Change log:** `(setting key, user_id, created_at)`. It never stores values, and is written only for keys whose value actually changed.
- **On save:**
  - clear the settings cache;
  - `Artisan::call('queue:restart')`, so workers reload.
- **Microsoft 365 connection string:** `microsoftgraph+api://CLIENT_ID:CLIENT_SECRET@default?tenantId=TENANT_ID`.
- **Test email:** goes to the signed-in admin's own address, subject **"BOC Visa Portal test email"**.
- **Tap test:** `GET /v2/charges?limit=1` with the saved key. Show **"Tap connection OK"**, or Tap's error description (e.g. "Invalid API Key").

## Review Focus
1. **Settings table missing:** during `migrate` or fresh deploys, boot must not crash. → Task 1 test with the table dropped.
2. **Corrupt or undecryptable secret:** e.g. after an APP_KEY change. The app must fall back to `.env`, not 500 every request. → Task 1 test.
3. **Admin switches the method to Microsoft 365 with fields missing:** saving must be refused with field errors, so mail isn't silently broken. → Task 3 test.
4. **The Tap key from settings must also verify webhooks:** the signature uses the same key. → Task 1 test via `TapClient::signature`.
5. **Masked display must never leak the secret:** not in the page HTML, not in the form state. → Task 3 test (`assertDontSee` the full secret).

---

### Task 1: Settings store and config override

**Files:** Create `database/migrations/2026_12_20_000003_create_settings_tables.php`, `app/Models/Setting.php`, `app/Services/AppSettings.php`. Modify `app/Providers/AppServiceProvider.php`. Test `tests/Feature/AppSettingsTest.php`.

**Interfaces (produces):**
- Tables:
  - `settings(key string primary, value text nullable, timestamps)`, where `value` uses the `encrypted` cast for every key (simplest: all values encrypted);
  - `setting_changes(id, key, user_id nullable FK users nullOnDelete, created_at)`.
- `AppSettings::SECRETS`: `const array`, the three secret keys.
- `AppSettings::get(string $key): ?string`: cached (`Cache::rememberForever('app-settings', …)`, an array of all rows). Returns null on a missing table or a decrypt failure.
- `AppSettings::save(array $values, User $by): void`. Blank secrets are skipped. It writes changed keys plus a `setting_changes` row each, then `Cache::forget('app-settings')` and `Artisan::call('queue:restart')`.
- `AppSettings::masked(string $key): ?string`: `'••••'.substr($v, -4)`, or null.
- `AppSettings::apply(): void`. Sets:
  - `mail.default` ← `mail_method`;
  - `mail.from.address|name`;
  - `mail.mailers.smtp.{host,port,username,password,scheme}`, where scheme is `smtps` for ssl and otherwise `smtp`;
  - `mail.mailers.microsoft-graph` = `['transport' => 'microsoft-graph', 'tenant_id', 'client_id', 'client_secret']`;
  - `visa.tap.secret_key`.

  It only overrides keys that have a saved value, and is called from `AppServiceProvider::boot()`.

- [ ] **Step 1: Failing tests:**
  - `it('uses saved settings over .env')`: save `mail_method=smtp`, `smtp_host=smtp.office365.com`, `tap_secret_key=sk_test_saved`, re-apply, then assert `config('mail.default')==='smtp'`, `config('mail.mailers.smtp.host')==='smtp.office365.com'`, `config('visa.tap.secret_key')==='sk_test_saved'`, and that `app(TapClient::class)->signature([...])` equals the HMAC with `sk_test_saved`.
  - `it('stores secrets encrypted')`: the raw DB `value` is not equal to and doesn't contain `sk_test_saved`.
  - `it('keeps a saved secret when the field is left blank')`.
  - `it('logs who changed which keys, without values')`: one row per changed key, `user_id` = admin, no row for unchanged keys.
  - `it('falls back to .env when nothing is saved')`.
  - `it('does not crash when the settings table is missing')`: `Schema::drop('settings')`, then `AppSettings::apply()` runs without exceptions.
  - `it('ignores a value that cannot be decrypted')`: write a raw garbage value, then `get()` returns null and `apply()` leaves config untouched.
  - `it('restarts queue workers after saving')`: `Cache::get('illuminate:queue:restart')` changes.
- [ ] **Step 2:** Run `php artisan test tests/Feature/AppSettingsTest.php`. Expected: FAIL (classes missing).
- [ ] **Step 3:** Implement as in the Interfaces above.
- [ ] **Step 4:** Run the file, then the full suite. Expected: PASS.
- [ ] **Step 5:** Commit `feat: settings store that overrides mail and Tap config`.

### Task 2: Microsoft 365 mailer

**Files:** `composer require symfony/microsoft-graph-mailer:^7.4 symfony/http-client`. Modify `app/Providers/AppServiceProvider.php`. Test `tests/Feature/MicrosoftGraphMailerTest.php`.

**Interfaces (produces):** a mailer transport named `microsoft-graph`. It builds `Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphTransportFactory` with `new Dsn('microsoftgraph+api', 'default', $client_id, $client_secret, null, ['tenantId' => $tenant_id])`.

- [ ] **Step 1: Failing tests:**
  - `it('builds the Microsoft Graph transport from settings')`: save the M365 settings and `mail_method=microsoft-graph`, apply, then `Mail::mailer()->getSymfonyTransport()` is an instance of `MicrosoftGraphApiTransport` and its `(string)` contains the client ID and `default`.
  - `it('sends through Graph')` with `MockHttpClient` is optional, only if the factory accepts an HTTP client cheaply. Otherwise the instance check is enough.
- [ ] **Step 2:** Run it and watch it fail.
- [ ] **Step 3:** `Mail::extend('microsoft-graph', fn (array $config) => (new MicrosoftGraphTransportFactory)->create(new Dsn(...)))` in `AppServiceProvider::boot()`.
- [ ] **Step 4:** Run the file and the full suite.
- [ ] **Step 5:** Commit `feat: Microsoft 365 (Graph) mail transport`.

### Task 3: Settings page

**Files:** Create `app/Filament/Pages/Settings.php` and `resources/views/filament/pages/settings.blade.php` (only if the schema can't render the change log itself). Test `tests/Feature/Filament/SettingsPageTest.php`.

**Interfaces (consumes):** `AppSettings` (Task 1).

**Page behaviour:**
- `canAccess()`: `auth()->user()->hasRole(Role::Admin)`.
- **Form sections:**
  - **"Email":** method radio. SMTP fields are visible when the method is smtp; M365 fields are visible when it's microsoft-graph.
  - **"Payment (Tap)":** secret key.
- **Secret inputs:** `->password()->revealable(false)`, empty by default, with `helperText('Saved: ••••1234. Leave blank to keep it.')` (or "Not set").
- **Validation:**
  - for smtp: host, port and username are required, and a password is required unless already saved;
  - for microsoft-graph: tenant ID and client ID are required, and the client secret unless saved;
  - from address: required email.
- **Header actions:**
  - `sendTestEmail`: sends `Mail::raw(...)` to the admin, subject "BOC Visa Portal test email". It shows a success notification or the exception message.
  - `testTap`: `GET /charges?limit=1` via `TapClient`. Add `TapClient::ping(): ?string`, which returns null when OK or Tap's error description.
- **Below the form:** "Recent changes", the last 20 `setting_changes` (key, name, time).

- [ ] **Step 1: Failing tests:**
  - processor and finance → `get('/admin/settings')` forbidden;
  - admin saves SMTP settings → the `AppSettings` values match;
  - the saved Tap key is never in the HTML or the Livewire state (`assertDontSee('sk_test_SECRETVALUE1234')`), while `assertSee('••••1234')` holds;
  - switching to microsoft-graph without a tenant ID or client secret → `assertHasFormErrors`;
  - `sendTestEmail` with `Mail::fake()` → one raw mail to the admin's address (use `Mail::assertSent` on a small `TestEmail` mailable if raw mail can't be asserted; create `app/Mail/TestEmail.php`);
  - `testTap` with `Http::fake` 401 `{"errors":[{"description":"Invalid API Key"}]}` → the notification shows "Invalid API Key"; with 200 → "Tap connection OK";
  - the change log lists "tap_secret_key" with the admin's name after a save.
- [ ] **Step 2:** Run it and watch it fail.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the file and the full suite.
- [ ] **Step 5:** Commit `feat: admin Settings page for email and Tap`.

### Task 4: Deployment guide and end-to-end check

- [ ] Add "Email and payment settings" to `deploy/README.md`:
  - the Settings page overrides `.env`;
  - **Microsoft 365 one-time setup for BOC IT:** in Entra, register the app, add the Mail.Send *application* permission and grant admin consent, then create a client secret and note its expiry date;
  - **restrict it to the sending mailbox** with `New-ApplicationAccessPolicy -AccessRight RestrictAccess -AppId <client id> -PolicyScopeGroupId <mail-enabled group with visa@boc.bh>`, or RBAC for Applications;
  - enter the tenant ID, client ID and secret in Settings, then use "Send test email".
- [ ] `npm run build`, then the full suite.
- [ ] Browser check as the demo admin:
  1. the Settings page renders;
  2. saving SMTP settings works;
  3. "Test Tap connection" shows Tap's message for the current local key;
  4. masking works.
- [ ] Final whole-branch review, fixes, then a PR.
