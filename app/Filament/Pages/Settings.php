<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Mail\TestEmail;
use App\Services\AppSettings;
use App\Services\TapClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;

/** Admin-only: email (SMTP or Microsoft 365), Tap keys and WhatsApp support numbers. See App\Services\AppSettings. */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 90;

    public const LABELS = [
        'mail_method' => 'Email method', 'mail_from_address' => 'From address', 'mail_from_name' => 'From name',
        'smtp_host' => 'SMTP server', 'smtp_port' => 'SMTP port', 'smtp_encryption' => 'SMTP encryption',
        'smtp_username' => 'SMTP username', 'smtp_password' => 'SMTP password',
        'm365_tenant_id' => 'Microsoft 365 tenant ID', 'm365_client_id' => 'Microsoft 365 client ID',
        'm365_client_secret' => 'Microsoft 365 client secret', 'tap_mode' => 'Tap mode', 'tap_simulate' => 'Simulate payments',
        'tap_test_secret_key' => 'Tap test secret key', 'tap_test_public_key' => 'Tap test public key',
        'tap_live_secret_key' => 'Tap live secret key', 'tap_live_public_key' => 'Tap live public key',
        'whatsapp_technical' => 'WhatsApp technical support number', 'whatsapp_general' => 'WhatsApp general enquiries number',
        'submission_emails' => 'New application emails',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole(Role::Admin);
    }

    public function mount(): void
    {
        $s = app(AppSettings::class);
        $method = $s->get('mail_method') ?? config('mail.default');

        $this->form->fill([
            'mail_method' => in_array($method, ['smtp', 'microsoft-graph'], true) ? $method : 'default',
            'mail_from_address' => $s->get('mail_from_address') ?? config('mail.from.address'),
            'mail_from_name' => $s->get('mail_from_name') ?? config('mail.from.name'),
            'smtp_host' => $s->get('smtp_host') ?? config('mail.mailers.smtp.host'),
            'smtp_port' => $s->get('smtp_port') ?? (string) (config('mail.mailers.smtp.port') ?: 587),
            'smtp_encryption' => $s->get('smtp_encryption') ?? 'tls',
            'smtp_username' => $s->get('smtp_username') ?? config('mail.mailers.smtp.username'),
            'm365_tenant_id' => $s->get('m365_tenant_id'),
            'm365_client_id' => $s->get('m365_client_id'),
            'tap_mode' => $s->get('tap_mode') ?? 'test',
            'tap_simulate' => $s->get('tap_simulate') === '1',
            'tap_test_public_key' => $s->get('tap_test_public_key'),
            'tap_live_public_key' => $s->get('tap_live_public_key'),
            'whatsapp_technical' => $s->get('whatsapp_technical'),
            'whatsapp_general' => $s->get('whatsapp_general'),
            'submission_emails' => $s->get('submission_emails'),
            // Secrets are never sent to the browser; blank keeps the saved one.
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $smtp = fn (Get $get) => $get('mail_method') === 'smtp';
        $m365 = fn (Get $get) => $get('mail_method') === 'microsoft-graph';

        return $schema->statePath('data')->components([
            Section::make('Email')->description('How the app sends receipts, invoices, status updates and visas.')->columns(2)->schema([
                Radio::make('mail_method')->label('Send email with')->required()->live()->columnSpanFull()
                    ->options(['microsoft-graph' => 'Microsoft 365', 'smtp' => 'SMTP (e.g. Gmail)', 'default' => 'Server default (from .env)']),
                TextInput::make('mail_from_address')->label('From address')->email()->required(fn (Get $get) => $get('mail_method') !== 'default'),
                TextInput::make('mail_from_name')->label('From name')->required(fn (Get $get) => $get('mail_method') !== 'default')->maxLength(100),

                TextInput::make('smtp_host')->label('SMTP server')->visible($smtp)->required($smtp)->placeholder('smtp.gmail.com'),
                TextInput::make('smtp_port')->label('Port')->visible($smtp)->required($smtp)->integer()->minValue(1)->maxValue(65535),
                Select::make('smtp_encryption')->label('Encryption')->visible($smtp)->required($smtp)
                    ->options(['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None']),
                TextInput::make('smtp_username')->label('Username')->visible($smtp)->required($smtp),
                $this->secret('smtp_password', 'Password')->visible($smtp),

                TextInput::make('m365_tenant_id')->label('Tenant ID')->visible($m365)->required($m365),
                TextInput::make('m365_client_id')->label('Client (application) ID')->visible($m365)->required($m365),
                $this->secret('m365_client_secret', 'Client secret')->visible($m365)
                    ->helperText(fn () => $this->savedHint('m365_client_secret').' Mails are sent as the From address, which must be the mailbox the app is allowed to use.'),
            ]),
            Section::make('New application alerts')
                ->description('Sent each time an application is submitted and paid. Admins also see it under the bell in this panel.')
                ->schema([
                    TagsInput::make('submission_emails')->label('Email these addresses')->separator(',')->splitKeys(['Tab', ',', ' '])
                        ->placeholder('Type an email and press Enter')->nestedRecursiveRules(['email', 'max:255'])
                        ->helperText('Leave empty to email every active admin.'),
                ]),
            Section::make('Payment (Tap)')->columns(2)->schema([
                Radio::make('tap_mode')->label('Mode')->required()->live()->columnSpanFull()
                    ->options(['test' => 'Test (Tap test cards, nobody is charged)', 'live' => 'Live (real payments)'])
                    ->helperText(fn (Get $get) => $get('tap_mode') === 'live'
                        ? 'Live mode: real cards are charged. Make sure a test payment worked first.'
                        : 'Test mode: use Tap\'s test cards. Switch to Live only when you are ready to take real payments.'),
                Toggle::make('tap_simulate')->label('Simulate payments (no Tap)')->columnSpanFull()
                    ->visible(fn (Get $get) => $get('tap_mode') !== 'live')
                    ->helperText('For testing before the Tap keys work: payers see a "Simulated payment" page with Pay and Fail buttons instead of Tap. No money moves; invoices are numbered TEST-…. Turned off automatically in Live mode.'),
                ...$this->tapKeys('test'),
                ...$this->tapKeys('live'),
            ]),
            Section::make('WhatsApp support')->columns(2)
                ->description('Applicants see a "WhatsApp help" button that opens a chat with these numbers. Leave a number blank to hide that category.')
                ->schema([
                    $this->whatsappNumber('whatsapp_technical', 'Technical support'),
                    $this->whatsappNumber('whatsapp_general', 'General enquiries'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save changes')->submit('form')])]),
            Section::make('Recent changes')->schema([
                View::make('filament.pages.settings-changes')->viewData(fn () => [
                    'labels' => self::LABELS,
                    'changes' => DB::table('setting_changes')->leftJoin('users', 'users.id', '=', 'setting_changes.user_id')
                        ->orderByDesc('setting_changes.id')->limit(20)
                        ->get(['setting_changes.key', 'setting_changes.created_at', 'users.name as user_name']),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $settings = app(AppSettings::class);
        $state = $this->form->getState();
        $state['tap_simulate'] = ($state['tap_simulate'] ?? false) && $state['tap_mode'] !== 'live' ? '1' : null; // never in live
        if ($state['mail_method'] === 'default') {
            $state['mail_method'] = null; // no saved method: .env decides
        }
        $settings->save($state, auth()->user());
        $settings->apply();
        Mail::purge();

        $this->data = array_merge($this->data, array_fill_keys(AppSettings::SECRETS, null));
        Notification::make()->title('Settings saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestEmail')->label('Send test email')->icon(Heroicon::OutlinedEnvelope)
                ->action(function () {
                    $to = auth()->user()->email;
                    try {
                        Mail::to($to)->send(new TestEmail);
                        Notification::make()->title("Test email sent to {$to}")->success()->send();
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Could not send the test email')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('testTap')->label('Test Tap connection')->icon(Heroicon::OutlinedCreditCard)
                ->action(function () {
                    $error = app(TapClient::class)->ping();
                    $error === null
                        ? Notification::make()->title('Tap connection OK')->success()->send()
                        : Notification::make()->title("Tap: {$error}")->danger()->send();
                }),
        ];
    }

    private function secret(string $key, string $label, bool $requiredWhenUnset = true): TextInput
    {
        return TextInput::make($key)->label($label)->password()->revealable()->autocomplete('new-password')
            ->required(fn (Get $get) => $requiredWhenUnset && app(AppSettings::class)->get($key) === null
                && ($key === 'smtp_password' ? $get('mail_method') === 'smtp' : $get('mail_method') === 'microsoft-graph'))
            ->helperText(fn () => $this->savedHint($key));
    }

    /** @return array<int, TextInput> secret + public key for one Tap mode, each checked against Tap's prefix */
    private function tapKeys(string $mode): array
    {
        $name = ucfirst($mode);

        return [
            TextInput::make("tap_{$mode}_secret_key")->label("{$name} secret key")
                ->password()->revealable()->autocomplete('new-password')
                ->startsWith(["sk_{$mode}_"])->validationMessages(['starts_with' => "This must be a Tap {$mode} secret key (starts with sk_{$mode}_)."])
                ->required(fn (Get $get) => $mode === 'live' && $get('tap_mode') === 'live'
                    && app(AppSettings::class)->get('tap_live_secret_key') === null)
                ->helperText(fn () => $this->savedHint("tap_{$mode}_secret_key")),
            TextInput::make("tap_{$mode}_public_key")->label("{$name} public key")
                ->startsWith(["pk_{$mode}_"])->validationMessages(['starts_with' => "This must be a Tap {$mode} public key (starts with pk_{$mode}_)."])
                ->helperText('Not secret. Only needed if Tap\'s card form is embedded later.'),
        ];
    }

    private function whatsappNumber(string $key, string $label): TextInput
    {
        return TextInput::make($key)->label($label)->tel()->telRegex('/.*/')->placeholder('+973 3600 1234')
            ->helperText('With the country code. The number must be on WhatsApp.')
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                $phones = PhoneNumberUtil::getInstance();
                try {
                    $valid = $phones->isValidNumber($phones->parse((string) $value)); // no default country: + is required
                } catch (NumberParseException) {
                    $valid = false;
                }
                if (! $valid) {
                    $fail('Enter a valid number with its country code, e.g. +973 3600 1234.');
                }
            });
    }

    private function savedHint(string $key): string
    {
        $masked = app(AppSettings::class)->masked($key);

        return $masked ? "Saved: {$masked}. Leave blank to keep it." : 'Not set yet.';
    }
}
