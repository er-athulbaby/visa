# Guest Applications and Event Logos Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let applicants apply and pay without signing in (via a passwordless behind-the-scenes account), and give each event an optional logo shown in the portal.

**Architecture:**
- A guest is an ordinary `role=applicant` user with `password = NULL`. The existing applicant form, PaymentService, Tap flow, invoices, notifications and policies then run unchanged.
- New code covers only:
  - entry (public routes, guest mode of `ApplicantForm`)
  - the Tap return for guests (signed URL plus a session-scoped retry)
  - claiming the account (register hint; reset-password marks the email verified)
  - staff-side handling ("Guest" badge, a "Correct application" action that can replace documents)
- Event logos live on the `public` disk.

**Tech Stack:** Laravel 12, Livewire 4 (class components), Filament v5 staff panel, Pest 3, Tailwind v4. Run PHP via PowerShell (`php artisan test`); never `npm run dev`, use `npm run build`.

**Spec:** `docs/superpowers/specs/2026-12-20-guest-applications-and-event-logos-design.md`

## Global Constraints
- A guest is a user with `role = applicant` and `password IS NULL`. Nothing else marks a guest.
- Never attach a guest submission to a user that has a password, a non-applicant role, or `is_active = false`. Show instead: **"This email already has an account. Please sign in to apply."**
- Emails are compared and stored lowercase (`strtolower(trim(...))`).
- Guest form = today's form plus **email typed twice** (`emailConfirmation`, must equal `form.email`).
- One applicant per guest submission.
- Guest note copy (verbatim): *"No account needed. We'll contact you by email or WhatsApp. Want to track your application? Create an account instead."*. "Create an account" links to `route('register')`.
- Public link copy on login and register pages: **"Apply without an account"** → `route('guest.events')`.
- Rate limit: **5 guest submissions per hour per IP**. Key `guest-apply:{ip}`, error: **"Too many applications from this network. Please try again later."**
- Staff badge label: **"Guest"**.
- Logo files: PNG, JPG or WebP, max **1 MB** (`maxSize(1024)`). **No SVG.** Disk `public`, directory `event-logos`.
- Logo is shown on: dashboard event cards, applicant-form header, guest events list, guest form. **Not** on the invoice PDF, **not** in emails.
- No logo → the markup is exactly as today (no empty `<img>`).
- Out of scope: WhatsApp sending; the staff "applicant paid" email.

## Review Focus
1. **Email case:** a guest using `Guest@Example.com`, when the account is `guest@example.com`, must reuse the same passwordless user and must not create a duplicate. → test in Task 2.
2. **Staff or inactive email used as a guest:** if the address belongs to staff or a deactivated user, the guest must get "please sign in", never a new application on that account. → test in Task 2.
3. **Tap is down at guest submit:** the applicant is already saved as Draft. The guest must see the gateway error plus a working "Try payment again", not a form whose re-submit fails with "passport already registered". → test in Task 4.
4. **Signed-in applicant opens `/apply/{event}`:** they are redirected to the normal signed-in form, not the guest flow. → test in Task 3.
5. **Someone else's guest payment:** an unsigned or tampered return URL for a guest payment must be 403. A retry from a different browser session, or for an applicant that isn't Draft, must be refused. → tests in Task 4.

---

### Task 1: Event logos

**Files:**
- Create: `database/migrations/2026_12_20_000001_add_logo_path_to_events_table.php` (nullable string `logo_path`)
- Modify: `app/Models/Event.php`, `app/Filament/Resources/Events/EventResource.php`, `resources/views/livewire/dashboard.blade.php` (event cards, lines ~33 and ~91), `resources/views/livewire/applicant-form.blade.php` (header, line ~17), `deploy/README.md` (B6)
- Test: `tests/Feature/EventLogoTest.php`

**Interfaces:**
- Produces: `Event::logoUrl(): ?string`, which returns `Storage::disk('public')->url($this->logo_path)`, or `null` when there's no logo. Tasks 3 and 4 use it in the guest views.

- [ ] **Step 1: Write the failing tests**
```php
it('returns a public url for an event logo and null without one', function () {
    Storage::fake('public');
    expect(Event::factory()->create()->logoUrl())->toBeNull();
    $e = Event::factory()->create(['logo_path' => 'event-logos/x.png']);
    expect($e->logoUrl())->toEndWith('/storage/event-logos/x.png');
});
it('shows the logo on the dashboard event card and the form header', function () {
    $event = Event::factory()->create(['logo_path' => 'event-logos/x.png']);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertSee('event-logos/x.png')->assertSee('alt="'.$event->name.' logo"', false);
    $this->actingAs($user)->get(route('applicants.create', $event))->assertSee('event-logos/x.png');
});
it('renders no logo image when the event has none', function () {
    $event = Event::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('event-logos/');
});
it('lets staff upload a png logo and rejects svg', function () {
    // Livewire test of CreateEvent / EditEvent as admin: UploadedFile::fake()->image('l.png') saves logo_path under event-logos/;
    // UploadedFile::fake()->create('l.svg', 10, 'image/svg+xml') → assertHasFormErrors(['logo_path'])
});
```

- [ ] **Step 2: Run and see them fail.** Run `php artisan test tests/Feature/EventLogoTest.php`. Expected: FAIL (no `logo_path` column, no `logoUrl`).

- [ ] **Step 3: Implement.**
  - Migration.
  - `Event::logoUrl()`.
  - In the EventResource form, after `name`: `FileUpload::make('logo_path')->label('Logo')->image()->disk('public')->directory('event-logos')->visibility('public')->acceptedFileTypes(['image/png','image/jpeg','image/webp'])->maxSize(1024)->helperText('PNG, JPG or WebP, up to 1 MB. Use a version that reads well on a white background.')`.
  - In both views: `@if ($url = $event->logoUrl()) <img src="{{ $url }}" alt="{{ $event->name }} logo" class="h-10 w-auto object-contain"> @endif` next to the event name. Size per the existing design: about h-10 on cards and h-8 in the form header.

- [ ] **Step 4: Storage link.**
  - Run `php artisan storage:link` locally.
  - In `deploy/README.md` B6, add `php artisan storage:link` after `migrate`.
  - In "Updating", nothing is needed.

- [ ] **Step 5: Run the tests and confirm they pass,** then run `php artisan test`. Expected: all green.

- [ ] **Step 6: Commit:** `feat: optional logo per event on dashboard and form`

---

### Task 2: Passwordless guest accounts

**Files:**
- Create: `database/migrations/2026_12_20_000002_make_users_password_nullable.php` (`$table->string('password')->nullable()->change()`), `app/Services/GuestAccount.php`
- Modify: `app/Models/User.php`
- Test: `tests/Feature/GuestAccountTest.php`

**Interfaces:**
- Produces:
  - `User::isGuest(): bool`, true when `role === Role::Applicant && password === null`.
  - `GuestAccount::forEmail(string $email, string $name): ?User`. It lowercases and trims the email:
    - returns the existing user if it's a guest and active;
    - otherwise creates `['name' => $name, 'email' => $email, 'password' => null, 'role' => Role::Applicant, 'is_active' => true]`;
    - returns `null` when the email belongs to anyone else (has a password, staff role, or inactive).
- Consumers: Tasks 3 (form), 5 (register hint) and 6 (badge).

- [ ] **Step 1: Write the failing tests**
```php
it('creates a passwordless applicant for a new email', function () {
    $u = app(GuestAccount::class)->forEmail('  New@Example.com ', 'Ann Lee');
    expect($u->email)->toBe('new@example.com')->and($u->password)->toBeNull()->and($u->isGuest())->toBeTrue()->and($u->role)->toBe(Role::Applicant);
});
it('reuses the same guest regardless of email case', function () {
    $a = app(GuestAccount::class)->forEmail('guest@example.com', 'A');
    expect(app(GuestAccount::class)->forEmail('Guest@Example.COM', 'B')->id)->toBe($a->id)->and(User::count())->toBe(1);
});
it('refuses emails that belong to a password account, staff or an inactive user', function (callable $make) {
    $make();
    expect(app(GuestAccount::class)->forEmail('taken@example.com', 'X'))->toBeNull();
})->with([
    'password account' => fn () => fn () => User::factory()->create(['email' => 'taken@example.com']),
    'staff' => fn () => fn () => User::factory()->processor()->create(['email' => 'taken@example.com']),
    'inactive guest' => fn () => fn () => User::factory()->create(['email' => 'taken@example.com', 'password' => null, 'is_active' => false]),
]);
it('cannot sign in to a guest account', function () {
    User::factory()->create(['email' => 'g@example.com', 'password' => null]);
    expect(Auth::attempt(['email' => 'g@example.com', 'password' => '']))->toBeFalse()
        ->and(Auth::attempt(['email' => 'g@example.com', 'password' => 'anything']))->toBeFalse();
});
```

- [ ] **Step 2: Run and see them fail.** Run `php artisan test tests/Feature/GuestAccountTest.php`. Expected: FAIL (class missing; password NOT NULL).

- [ ] **Step 3: Implement** the migration, `User::isGuest()` and `GuestAccount::forEmail()`. Look up the email case-insensitively: `User::whereRaw('lower(email) = ?', [$email])`.

- [ ] **Step 4: Run and confirm they pass,** then run `php artisan test`.

- [ ] **Step 5: Commit:** `feat: passwordless guest applicant accounts`

---

### Task 3: Guest entry and guest form

**Files:**
- Create: `resources/views/guest/events.blade.php`, `resources/views/components/layouts/guest.blade.php` (the portal header and brand from `components/layouts/app.blade.php`, without the signed-in sidebar and user menu)
- Modify: `routes/web.php`, `app/Livewire/ApplicantForm.php`, `resources/views/livewire/applicant-form.blade.php`, `resources/views/livewire/auth/login.blade.php`, `resources/views/livewire/auth/register.blade.php`
- Test: `tests/Feature/GuestApplyTest.php`

**Interfaces:**
- Consumes: `GuestAccount::forEmail()` (Task 2), `Event::logoUrl()` (Task 1), `PaymentService::start(User, Event, Collection): string` (existing).
- Produces:
  - Routes inside `Route::middleware('guest')`:
    - `guest.events`: `GET /apply`, a closure returning `view('guest.events', ['events' => Event::acceptingApplications()->orderBy('start_date')->get()])`.
    - `guest.apply`: `GET /apply/{event:slug}`, handled by `ApplicantForm`.
  - Session key `guest_applicant_id` (int), set after a guest submission. Task 4 reads it.
  - `ApplicantForm::isGuest(): bool`, which is `! auth()->check()`.
  - A new public property `?string $emailConfirmation`.

- [ ] **Step 1: Write the failing tests** (use `fakeTap()` from CheckoutTest. Move it to `tests/Pest.php` so both files share it.)
```php
it('lists open events publicly with an Apply button', function () {
    $open = Event::factory()->create(); $closed = Event::factory()->create(['is_open' => false]);
    $this->get(route('guest.events'))->assertOk()->assertSee($open->name)->assertDontSee($closed->name)
        ->assertSee(route('guest.apply', $open));
});
it('links to the guest flow from login and register', function () {
    $this->get(route('login'))->assertSee('Apply without an account')->assertSee(route('guest.events'));
    $this->get(route('register'))->assertSee('Apply without an account');
});
it('sends a signed-in applicant to the normal form instead', function () {
    $e = Event::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('guest.apply', $e))->assertRedirect(route('dashboard'));
});
it('creates a guest, a draft applicant and redirects to Tap', function () {
    fakeTap();
    $e = Event::factory()->create(['visa_fee' => 30]);
    guestForm($e)->call('save')->assertRedirect('https://checkout.tap.company/pay/x');   // guestForm(): Livewire::test(ApplicantForm::class, ['event' => $e]) with valid fields, scan, photo, confirmed, emailConfirmation
    $u = User::sole();
    expect($u->isGuest())->toBeTrue()->and($u->applicants()->sole()->status)->toBe(ApplicantStatus::PendingPayment)
        ->and(session('guest_applicant_id'))->toBe($u->applicants()->sole()->id);
});
it('requires the email to be typed twice identically', function () {
    guestForm(Event::factory()->create())->set('emailConfirmation', 'other@example.com')->call('save')->assertHasErrors('emailConfirmation');
});
it('asks to sign in when the email has an account', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    guestForm(Event::factory()->create(), email: 'taken@example.com')->call('save')
        ->assertHasErrors(['form.email'])->assertSee('This email already has an account. Please sign in to apply.');
    expect(Applicant::count())->toBe(0);
});
it('limits guest submissions to 5 per hour per IP', function () {
    fakeTap(); $e = Event::factory()->create();
    foreach (range(1, 5) as $i) { guestForm($e, email: "g{$i}@example.com", passport: "P{$i}")->call('save')->assertHasNoErrors(); }
    guestForm($e, email: 'g6@example.com', passport: 'P6')->call('save')->assertSee('Too many applications from this network. Please try again later.');
    expect(Applicant::count())->toBe(5);
});
it('shows the guest note and the event logo on the guest form', function () {
    $e = Event::factory()->create(['logo_path' => 'event-logos/x.png']);
    $this->get(route('guest.apply', $e))->assertOk()->assertSee("No account needed. We'll contact you by email or WhatsApp.")
        ->assertSee('event-logos/x.png')->assertSee(route('register'));
});
```

- [ ] **Step 2: Run and see them fail.** Run `php artisan test tests/Feature/GuestApplyTest.php`. Expected: FAIL (routes undefined).

- [ ] **Step 3: Implement.**
  - **Routes.** `guest` middleware redirects signed-in users to `dashboard`, which satisfies test 3.
  - **Guest form mode in `ApplicantForm`:**
    - add rule `'emailConfirmation' => $this->isGuest() ? ['required', 'same:form.email'] : []`;
    - in `render()`, use `->layout($this->isGuest() ? 'components.layouts.guest' : 'components.layouts.app')`.
  - **Guest `save()`:**
    1. `RateLimiter::tooManyAttempts('guest-apply:'.request()->ip(), 5)`: add the error and return.
    2. Validate.
    3. `GuestAccount::forEmail(form.email, form.full_name)`: if `null`, add the error on `form.email` and return.
    4. Create the applicant on that user.
    5. `RateLimiter::hit(key, 3600)`.
    6. `session(['guest_applicant_id' => $applicant->id])`.
    7. `PaymentService::start($user, $event, collect([$applicant]))` and redirect to the returned URL.
    8. On `RequestException|ConnectionException`: `report()` it, then add the error `'payment'` => "The payment gateway is unavailable. Please try again in a few minutes." and set `$this->retryApplicantId`. The view then shows the Task 4 retry button instead of the submit button.
  - The signed-in branch of `save()` is unchanged.
  - **Views.** Add the `emailConfirmation` field under Email (label "Confirm email") and the guest note at the top, both only in guest mode. Add the login/register links.

- [ ] **Step 4: Run and confirm they pass,** then run `php artisan test`.

- [ ] **Step 5: Commit:** `feat: apply and pay without an account`

---

### Task 4: Tap return and retry for guests

**Files:**
- Modify: `app/Services/TapClient.php` (redirect URL), `routes/web.php`, `app/Http/Controllers/CheckoutReturnController.php`, `resources/views/checkout/return.blade.php`
- Create: `app/Http/Controllers/GuestRetryController.php`
- Test: `tests/Feature/GuestCheckoutReturnTest.php`

**Interfaces:**
- Consumes: session `guest_applicant_id` (Task 3), `User::isGuest()` (Task 2).
- Produces:
  - `TapClient::createCharge` redirect becomes `URL::signedRoute('checkout.return', $payment)` for everyone.
  - Route `checkout.return` drops its `auth`/`applicant` middleware. The controller allows the request when `$request->hasValidSignature()` OR `Gate::allows('view', $payment)`, else `abort(403)`.
  - Route `guest.retry`: `POST /apply/retry/{applicant}`, handled by `GuestRetryController`.
  - The return view gets `$isGuest = $payment->user->isGuest()`.

- [ ] **Step 1: Write the failing tests**
```php
it('shows a guest their payment result via the signed return url', function () {
    fakeTap('CAPTURED'); [$payment] = guestPayment();      // helper: guest user + draft applicant + Initiated payment with tap_charge_id
    $this->get(URL::signedRoute('checkout.return', $payment))->assertOk()->assertSee('Payment successful')
        ->assertDontSee(route('dashboard'))->assertDontSee('Download invoice');
});
it('rejects an unsigned or tampered guest return url', function () {
    [$payment] = guestPayment();
    $this->get(route('checkout.return', $payment))->assertForbidden();
    $this->get(URL::signedRoute('checkout.return', $payment).'x')->assertForbidden();
});
it('still lets a signed-in applicant open their unsigned return url', function () { /* existing behaviour; actingAs owner → 200 */ });
it('offers Try payment again to the same guest session after a failure and restarts checkout', function () {
    fakeTap('DECLINED'); [$payment, $applicant] = guestPayment();
    $this->withSession(['guest_applicant_id' => $applicant->id])->get(URL::signedRoute('checkout.return', $payment))
        ->assertSee('Try payment again')->assertSee(route('guest.retry', $applicant));
    fakeTap();
    $this->withSession(['guest_applicant_id' => $applicant->id])->post(route('guest.retry', $applicant))
        ->assertRedirect('https://checkout.tap.company/pay/x');
});
it('refuses a retry from another session or for a non-draft applicant', function () {
    [, $applicant] = guestPayment();
    $this->post(route('guest.retry', $applicant))->assertForbidden();
    $applicant->update(['status' => ApplicantStatus::Submitted]);
    $this->withSession(['guest_applicant_id' => $applicant->id])->post(route('guest.retry', $applicant))->assertForbidden();
});
it('lets a guest retry when Tap was down at submit', function () {
    Http::fake(['api.tap.company/*' => Http::response([], 503)]);
    guestForm(Event::factory()->create())->call('save')->assertHasErrors('payment')->assertSee('Try payment again');
    expect(Applicant::sole()->status)->toBe(ApplicantStatus::Draft);
});
```

- [ ] **Step 2: Run and see them fail.** Run `php artisan test tests/Feature/GuestCheckoutReturnTest.php`.

- [ ] **Step 3: Implement.**
  - **`GuestRetryController`:**
    1. `abort_unless(session('guest_applicant_id') === $applicant->id && $applicant->user->isGuest() && $applicant->status === ApplicantStatus::Draft, 403)`.
    2. `redirect()->away($payments->start($applicant->user, $applicant->event, collect([$applicant])))`.
    3. On a gateway exception, go back with error "The payment gateway is unavailable. Please try again in a few minutes."
  - **Return view, for guests:**
    - no dashboard or invoice links;
    - the success text says the receipt and invoice were emailed;
    - failure shows a POST form button "Try payment again", only when `session('guest_applicant_id')` matches one of the payment's applicants, plus the support email.
  - Update existing CheckoutTest/TapClientTest expectations for the signed redirect URL.

- [ ] **Step 4: Run and confirm they pass,** then run `php artisan test`.

- [ ] **Step 5: Commit:** `feat: guest payment result page and retry`

---

### Task 5: Guests claiming their account

**Files:**
- Modify: `resources/views/livewire/auth/register.blade.php`, `resources/views/livewire/auth/reset-password.blade.php`
- Test: `tests/Feature/GuestClaimTest.php`

**Interfaces:**
- Consumes: `User::isGuest()` (Task 2).

- [ ] **Step 1: Write the failing tests**
```php
it('tells a former guest to use Forgot password when registering', function () {
    User::factory()->create(['email' => 'g@example.com', 'password' => null]);
    Volt::test('auth.register')->set('name', 'G')->set('email', 'g@example.com')->set('password', 'Secret-12345')->set('password_confirmation', 'Secret-12345')
        ->call('register')->assertHasErrors(['email'])
        ->assertSee("You applied before without an account. Use 'Forgot password?' on the sign-in page to set a password for this email.");
});
it('lets a guest set a password via reset, marks the email verified and shows their applications', function () {
    $u = User::factory()->unverified()->create(['email' => 'g@example.com', 'password' => null]);
    Applicant::factory()->for($u)->create();
    $token = Password::createToken($u);
    Volt::test('auth.reset-password', ['token' => $token])->set('email', 'g@example.com')
        ->set('password', 'Secret-12345')->set('password_confirmation', 'Secret-12345')->call('resetPassword')->assertHasNoErrors();
    $u->refresh();
    expect($u->isGuest())->toBeFalse()->and($u->email_verified_at)->not->toBeNull();
    $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee($u->applicants()->first()->full_name);
});
```

- [ ] **Step 2: Run and see them fail.**

- [ ] **Step 3: Implement.**
  - **Register:** before the `unique` validation, check for a guest with that email (lowercase). If found, `addError('email', <copy above>)` and return.
  - **Reset:** add `'email_verified_at' => $user->email_verified_at ?? now()` to the `forceFill`.

- [ ] **Step 4: Run and confirm they pass,** then run `php artisan test`.

- [ ] **Step 5: Commit:** `feat: guests can claim their account with Forgot password`

---

### Task 6: Staff handling of guest applications

**Files:**
- Create: `app/Services/ApplicantFiles.php` (move `ApplicantForm::store()` here)
- Modify: `app/Livewire/ApplicantForm.php` (use the service), `app/Filament/Resources/Applicants/ApplicantResource.php` (badge), `app/Filament/Resources/Applicants/Pages/ViewApplicant.php` (new action), `app/Policies/ApplicantPolicy.php`
- Test: `tests/Feature/Filament/GuestApplicantStaffTest.php`

**Interfaces:**
- Produces:
  - `ApplicantFiles::store(UploadedFile $file): string`, the same body as today's private `store()`: `applicants/{uuid}.pdf|.jpg`, images through `ImageSanitizer::toJpeg`.
  - `ApplicantPolicy::correct(User $user, Applicant $applicant): bool`: `isCaseworker($user)` and the status is not `VisaIssued` or `Rejected`.

- [ ] **Step 1: Write the failing tests**
```php
it('shows a Guest badge for applications from passwordless accounts', function () {
    $guest = Applicant::factory()->for(User::factory()->state(['password' => null]))->status(ApplicantStatus::Submitted)->create();
    $member = Applicant::factory()->status(ApplicantStatus::Submitted)->create();
    Livewire::actingAs(User::factory()->processor()->create())->test(ListApplicants::class)
        ->assertTableColumnStateSet('account', 'Guest', $guest)->assertTableColumnStateNotSet('account', 'Guest', $member);
});
it('lets a processor correct details and replace photo and passport, logging it', function () {
    Storage::fake(config('visa.disk'));
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['photo_path' => 'applicants/old.jpg']);
    Storage::disk(config('visa.disk'))->put('applicants/old.jpg', 'x');
    $staff = User::factory()->processor()->create();
    Livewire::actingAs($staff)->test(ViewApplicant::class, ['record' => $a->id])
        ->callAction('correct', ['full_name' => 'Fixed Name', 'photo' => UploadedFile::fake()->image('p.jpg'), 'note' => 'New photo via WhatsApp'])
        ->assertHasNoActionErrors();
    $a->refresh();
    expect($a->full_name)->toBe('Fixed Name')->and($a->photo_path)->not->toBe('applicants/old.jpg')
        ->and(Storage::disk(config('visa.disk'))->exists('applicants/old.jpg'))->toBeFalse()
        ->and($a->statusLogs()->latest('id')->first())->note->toBe('Corrected by staff: New photo via WhatsApp')->user_id->toBe($staff->id);
});
it('hides Correct application from finance and on issued visas', function () { /* finance → assertActionHidden('correct'); processor on VisaIssued → hidden */ });
```

- [ ] **Step 2: Run and see them fail.**

- [ ] **Step 3: Implement.**
  - **Table column:** `TextColumn::make('account')->state(fn (Applicant $r) => $r->user->isGuest() ? 'Guest' : null)->badge()->color('warning')`. Eager-load `user`.
  - **ViewApplicant action `correct`:**
    - label "Correct application", visible when `Gate::allows('correct', $record)`;
    - prefilled with full name, email, mobile, WhatsApp, nationality, date of birth, passport number, issuing country and issue/expiry dates;
    - optional `FileUpload` `passport_scan` (jpg, png, pdf; 5120 KB) and `photo` (jpg, png; 5120 KB), with `->storeFiles(false)` so files go through `ApplicantFiles::store`;
    - required `note`.
  - **Action body:**
    1. update the fields;
    2. store any new files and delete the old ones;
    3. create a `StatusLog` row with `from_status = to_status = current status`, `user_id = staff`, `note = 'Corrected by staff: '.$note`.

    Do not call `transitionTo`: the status doesn't change, so no notification is sent.

- [ ] **Step 4: Run and confirm they pass,** then run `php artisan test`.

- [ ] **Step 5: Commit:** `feat: Guest badge and staff correction of applications`

---

### Task 7: End-to-end check

- [ ] **Step 1:** Run `npm run build` and `php artisan test`. Expected: all pass.
- [ ] **Step 2: Check in the browser** with the dev server:
  1. Upload a logo to an event and see it on the dashboard and the form.
  2. Sign out, then go to Sign-in → "Apply without an account" → event → fill the guest form.
  3. Pay through Tap sandbox, then reach the guest result page.
  4. In the staff panel, see the "Guest" badge and use "Correct application".
- [ ] **Step 3:** Push the branch, open the PR and ask before merging.
