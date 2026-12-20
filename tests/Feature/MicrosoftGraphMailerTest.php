<?php

use App\Models\User;
use App\Services\AppSettings;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

it('sends mail through Microsoft 365 with the saved tenant, client and mailbox', function () {
    $requests = [];
    $client = new MockHttpClient(function (string $method, string $url) use (&$requests) {
        $requests[] = "$method $url";

        return str_contains($url, '/oauth2/')
            ? new MockResponse(json_encode(['access_token' => 'tok', 'expires_in' => 3600]))
            : new MockResponse('', ['http_code' => 202]);
    });
    app()->instance(HttpClientInterface::class, $client);

    app(AppSettings::class)->save([
        'mail_method' => 'microsoft-graph', 'mail_from_address' => 'visa@boc.bh', 'mail_from_name' => 'BOC Visa Portal',
        'm365_tenant_id' => 'tenant-123', 'm365_client_id' => 'client-456', 'm365_client_secret' => 'secret-789',
    ], User::factory()->admin()->create());
    app(AppSettings::class)->apply();

    Mail::raw('Hello', fn ($m) => $m->to('someone@example.com')->subject('Hi'));

    expect($requests)->toHaveCount(2)
        ->and($requests[0])->toBe('POST https://login.microsoftonline.com/tenant-123/oauth2/v2.0/token')
        ->and($requests[1])->toBe('POST https://graph.microsoft.com/v1.0/users/visa@boc.bh/sendMail');
});

it('builds the real Microsoft 365 transport without any test wiring', function () {
    app(AppSettings::class)->save(['mail_method' => 'microsoft-graph', 'm365_tenant_id' => 't', 'm365_client_id' => 'c',
        'm365_client_secret' => 's'], User::factory()->admin()->create());
    app(AppSettings::class)->apply();

    expect(Mail::mailer('microsoft-graph')->getSymfonyTransport())->toBeInstanceOf(MicrosoftGraphApiTransport::class);
});
