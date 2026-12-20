# Staff settings: email and payment gateway — design

Date: 2026-12-20 · Status: awaiting approval

## Why
BOC admins should be able to set up and change how the app sends email, and the Tap payment key, from the staff panel, without anyone editing `.env` on the server. BOC uses Microsoft 365. SMTP is kept for Gmail, or for Microsoft 365 while password-based SMTP still works.

## Decided
- **Email methods:** **SMTP** and **Microsoft 365 (Graph)**, chosen on the settings page.
  - Microsoft 365 is sent through Symfony's official Graph mailer (`symfony/microsoft-graph-mailer` ^7.4, which runs on PHP 8.2+). Its connection string is `microsoftgraph+api://CLIENT_ID:CLIENT_SECRET@default?tenantId=TENANT_ID`.
- **Payment:** the Tap **secret key** is set on the same page.

## My calls (correct me)
- **Page:** **Settings** (staff panel sidebar), **admins only**. Processors and finance never see it.
- **Email section:**
  - Method: SMTP / Microsoft 365, plus "From" address and "From" name.
  - SMTP: host, port (587), encryption (TLS / SSL / none), username, password.
  - Microsoft 365: tenant ID, client (application) ID, client secret.
- **Payment section:** Tap secret key.
- **Secrets** (SMTP password, M365 client secret, Tap key):
  - stored **encrypted** with the app key;
  - **never shown again**, only the last 4 characters (`••••1234`);
  - leaving the field blank keeps the saved one; typing replaces it.
- **Test buttons:**
  - **"Send test email"** sends one email to the admin's own address with the settings currently saved.
  - **"Test Tap connection"** makes a harmless read-only call to Tap with the saved key and shows OK or Tap's error, e.g. "Invalid API Key".
- **Change log:** each save records who changed which setting and when, never the values. The log shows on the page.
- **Fallback:** anything not set on the page falls back to `.env`. Existing deployments and local development keep working unchanged.
- **Takes effect without a restart:** settings are read at the start of each web request. On save, the background queue workers are told to restart (`queue:restart`), so emails sent from the queue use the new settings within a minute.
- **Deployment guide:** a new section, "Microsoft 365 email: one-time setup for BOC IT".
  - In Entra (Azure), register the app and give it **Mail.Send** (application) with admin consent.
  - **Lock it to the one sending mailbox** with an Application Access Policy or RBAC for Applications. Without that lock, the app could send as any BOC mailbox.
  - Note the client secret's expiry date, since it has to be renewed.

## Not in this change
- The staff "applicant paid" notification email and its recipients list. That's the next step; this page is where its recipients will be set.
- Tap **public** key and live/test switch: the app uses Tap's hosted checkout, which only needs the secret key. Whether it's test or live depends on the key itself.

## Left to the builder
- Storage: one small `settings` table (key, encrypted value, updated_by), no extra package.
- Tests:
  - non-admins can't open the page;
  - secrets are encrypted at rest and shown masked;
  - blank keeps the saved secret;
  - each method sets the right mailer, using a fake transport;
  - the Tap key from settings is used for charges and webhook signatures;
  - `.env` fallback;
  - change log entries;
  - test buttons report success and failure.
