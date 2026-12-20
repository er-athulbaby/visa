# Guest applications and event logos — design

Date: 2026-12-20 · Status: awaiting approval

## Why
Some applicants don't want to create an account. BOC will offer **both** ways:
1. **Sign in:** full visibility. Applicants track status, fix corrections themselves, and download the visa and invoice.
2. **Continue without an account (guest):** fill in the form and pay. BOC keeps in touch by **email and WhatsApp**.

Each event should also show **its own logo** in the applicant portal.

## Part 1 — Guest applications

### Decided
- **Approach: a behind-the-scenes account for each guest email.** On submit, the app finds or creates an applicant account for the guest's email, with **no password**. Payment, invoice, status emails, the staff panel and access rules then work unchanged.
  - Rejected: applications with no owner. Every policy, payment, invoice and notification path would need a "no owner" branch, and guests could never upgrade.
  - Rejected: one shared "Guest" account. All guest payments would sit on one account, and guests could never see their own application.
- **If the email belongs to an account that has a password**, the guest is told to sign in instead. Applications are never added to someone else's account.
- **Upgrade path:** a guest can use "Forgot password" with the same email to set a password, then sign in and see their applications. The reset email proves they own the address.
- **Corrections for guests are handled by BOC by hand.** Staff contact the guest by email or WhatsApp. Staff can edit the guest's application in the staff panel, including **replacing the photo and passport scan** (new: today only the applicant can).
- **Guests get no "magic link" back into their application.**

### My calls (correct me)
- **Entry point:** the portal's sign-in and register pages get an **"Apply without an account"** link. It opens a public list of open events, and each event has an **Apply** button that leads to the guest form at `/apply/{event}`.
- **One applicant per guest submission.** Delegations with many people should use an account.
- **The guest form** is the same as today's, with passport OCR, photo, mobile and WhatsApp, and the "details are correct" tick. Additions:
  - **Email typed twice**, because a typo would send the invoice and visa to a stranger.
  - A short note: *"No account needed. We'll contact you by email or WhatsApp. Want to track your application? Create an account instead."*
- **Payment:** on submit, the guest goes straight to Tap.
  - Tap returns them to a **guest result page** (the current return page requires sign-in) that shows paid or failed.
  - On failure there's a **"Try payment again"** button, available only in the same browser session.
  - Once they leave, the application stays in Pending Payment, visible to staff.
- **Emails:** the receipt, invoice, status updates and the issued visa all go to the guest's email, exactly as for account holders.
- **Staff panel:** guest applications get a **"Guest"** badge (account has no password), so staff know to contact them directly.
- **Abuse protection:** the public guest form is rate-limited per IP address, e.g. 5 submissions per hour.

### Not in this change
- WhatsApp sending from the app: staff use the mobile/WhatsApp numbers on the application by hand.
- The staff "applicant paid" notification email with an editable recipient list. It waits for the email provider decision (Microsoft 365 or Gmail).

## Part 2 — Event logos

### Decided
- Each event gets an optional **Logo** upload in the staff panel (Events → create/edit).
- It shows on the **applicant dashboard event cards** and the **add-applicant form header**, plus the new guest events list and the guest form.
- **Not on the invoice. Not in emails.**
- Logos should work on a **white background**. Events with white-text logos upload a colour version; there's no dark band behind logos.

### My calls (correct me)
- PNG, JPG or WebP, up to 1 MB. No SVG, because SVG files can carry scripts.
- Stored on the server's **public** disk, not the private document bucket. A logo is public branding, not an applicant document. The deployment guide gets `php artisan storage:link`.
- No logo means the event looks exactly as it does now.

## Left to the builder
- Exact layout and size of the logo on cards and headers (follow the existing portal design).
- How the guest result page is secured. A signed URL or a session check is fine, as long as no one else can see a guest's payment.
- Marking a guest account's email as verified when they set a password via reset.
- Tests:
  - the guest flow end to end (create, pay, result page)
  - email already taken by a password account
  - rate limit
  - "Guest" badge
  - staff replacing photo and passport
  - logo upload and display
