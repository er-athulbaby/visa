<?php

use App\Filament\Pages\Settings;
use App\Models\Event;
use App\Models\User;
use App\Services\AppSettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function whatsapp(?string $technical, ?string $general): void
{
    app(AppSettings::class)->save(['whatsapp_technical' => $technical, 'whatsapp_general' => $general], test()->admin);
}

it('offers technical and general WhatsApp support, each with its own number, on every applicant page', function () {
    whatsapp('+973 3600 1234', '+97336005678');
    $event = Event::factory()->create();

    foreach ([route('login'), route('register'), route('guest.events'), route('guest.apply', $event)] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('Technical support')->assertSee('https://wa.me/97336001234?text=', false)
            ->assertSee('General enquiries')->assertSee('https://wa.me/97336005678?text=', false);
    }

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('https://wa.me/97336001234?text=', false)->assertSee('https://wa.me/97336005678?text=', false);
});

it('shows only the category that has a number', function () {
    whatsapp(null, '+97336005678');

    $this->get(route('guest.events'))->assertSee('General enquiries')->assertDontSee('Technical support');
});

it('shows no WhatsApp button until a number is set', function () {
    $this->get(route('guest.events'))->assertOk()->assertDontSee('wa.me')->assertDontSee('WhatsApp help');
});

it('lets an admin set and clear the numbers', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $page = fn () => Livewire::actingAs($this->admin)->test(Settings::class);

    $page()->fillForm(['mail_method' => 'default', 'whatsapp_technical' => '+973 3600 1234', 'whatsapp_general' => '+97336005678'])
        ->call('save')->assertHasNoFormErrors();
    $page()->assertSet('data.whatsapp_technical', '+973 3600 1234')->assertSet('data.whatsapp_general', '+97336005678');

    $page()->fillForm(['mail_method' => 'default', 'whatsapp_technical' => ''])->call('save')->assertHasNoFormErrors();
    expect(app(AppSettings::class)->get('whatsapp_technical'))->toBeNull()
        ->and(app(AppSettings::class)->get('whatsapp_general'))->toBe('+97336005678');
});

it('rejects a number that is not a valid international number', function (string $number) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::actingAs($this->admin)->test(Settings::class)
        ->fillForm(['mail_method' => 'default', 'whatsapp_general' => $number])->call('save')
        ->assertHasFormErrors(['whatsapp_general']);
})->with(['no country code' => '36001234', 'too short' => '+97312', 'text' => 'call us']);
