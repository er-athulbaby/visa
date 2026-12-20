<?php

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Models\Event;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('returns a public url for an event logo and null without one', function () {
    expect(Event::factory()->create()->logoUrl())->toBeNull();

    $event = Event::factory()->create(['logo_path' => 'event-logos/x.png']);

    expect($event->logoUrl())->toEndWith('/storage/event-logos/x.png');
});

it('shows the logo on the dashboard event card and the form header', function () {
    $event = Event::factory()->create(['logo_path' => 'event-logos/x.png']);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSee('event-logos/x.png')
        ->assertSee('alt="'.e($event->name).' logo"', false);
    $this->actingAs($user)->get(route('applicants.create', $event))->assertSee('event-logos/x.png');
});

it('renders no logo image when the event has none', function () {
    Event::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('event-logos/');
});

it('lets staff upload a png logo and rejects svg', function () {
    Storage::fake('public');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = User::factory()->admin()->create();
    $fields = ['name' => 'Gulf Games', 'slug' => 'gulf-games', 'start_date' => now()->addMonth()->toDateString(),
        'end_date' => now()->addMonths(2)->toDateString(), 'application_deadline' => now()->addMonth()->toDateString(),
        'visa_fee' => 30, 'vat_rate' => 0, 'is_open' => true];

    Livewire::actingAs($admin)->test(CreateEvent::class)
        ->fillForm($fields + ['logo_path' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
        ->call('create')
        ->assertHasFormErrors(['logo_path']);

    Livewire::actingAs($admin)->test(CreateEvent::class)
        ->fillForm($fields + ['logo_path' => UploadedFile::fake()->image('logo.png')])
        ->call('create')
        ->assertHasNoFormErrors();

    $path = Event::where('slug', 'gulf-games')->sole()->logo_path;
    expect($path)->toStartWith('event-logos/');
    Storage::disk('public')->assertExists($path);
});
