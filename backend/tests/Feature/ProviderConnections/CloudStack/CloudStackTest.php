<?php

declare(strict_types=1);

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Promises\LazyPromise;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\ProviderConnections\Application\ConnectionHealthChecker;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\OperationState;
use Modules\ProviderConnections\Contracts\Exceptions\OutcomeUnknown;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRateLimited;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackAdapter;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackClient;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackSigner;
use Tests\Support\Fixtures;

/*
| Apache CloudStack adapter and API client (Phase 4) against mocked HTTP. No real CloudStack is contacted
| (Http::preventStrayRequests).
*/

const CS_API = 'https://mumbai.cloud.test/client/api';
const CS_KEY = 'mumbai-api-key';
const CS_SECRET = 'mumbai-secret-key';

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['cache.default' => 'array']);
});

function csJson(string $command, array $payload, int $status = 200, array $headers = []): LazyPromise|PromiseInterface
{
    return Http::response([strtolower($command).'response' => $payload], $status, $headers);
}

function capabilities(string $version = '4.19.1.0'): array
{
    return ['capability' => ['cloudstackversion' => $version, 'apilimitmax' => 0]];
}

function csClient(string $endpoint = CS_API, string $limiter = 'cloudstack:test', int $perSecond = 10, int $maxWait = 10): CloudStackClient
{
    return new CloudStackClient($endpoint, CS_KEY, CS_SECRET, $limiter, requestsPerSecond: $perSecond, maxThrottleWaitSeconds: $maxWait);
}

/** @return array<string, string> query parameters of a recorded request */
function sentParams(Request $request): array
{
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);

    return array_map('strval', $params);
}

function cloudStackConnection(string $name = 'CloudStack Mumbai', string $endpoint = CS_API, string $key = CS_KEY, string $secret = CS_SECRET): ProviderConnection
{
    return Fixtures::as(test()->tenant, static fn () => app(ProviderConnections::class)
        ->create('cloudstack', $name, $endpoint, ['api_key' => $key, 'secret_key' => $secret], []));
}

it('signs exactly like the CloudStack documentation example', function (): void {
    $query = CloudStackSigner::signedQuery([
        'command' => 'listUsers',
        'response' => 'json',
        'apiKey' => 'plgWJfZK4gyS3mOMTVmjUVg-X-jlWlnfaUJ9GAbBbf9EdM-kAYMmAiLqzzq1ElZLYq_u38zCm0bewzGUdP66mg',
    ], 'VDaACYb0LV9eNjTetIOElcVQkvJck_J_QljX_FcHRj87ZKiy0z0ty0ZsYBkoXkY9b7eq1EhwJaw7FF3akA3KBQ');

    expect($query)->toEndWith('&signature=TTpdDq%2F7j%2FJ58XCRHomKoQXEQds%3D');
});

it('sends signed, expiring requests with the connection\'s own key', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', capabilities())]);

    csClient()->query('listCapabilities', ['name' => 'a b']);

    Http::assertSent(function (Request $request): bool {
        $params = sentParams($request);
        $signature = $params['signature'];
        unset($params['signature']);
        ksort($params, SORT_STRING | SORT_FLAG_CASE);
        $sorted = implode('&', array_map(static fn ($k, $v) => $k.'='.CloudStackSigner::encode($v), array_keys($params), $params));

        return str_starts_with($request->url(), CS_API.'?')
            && $params['command'] === 'listCapabilities'
            && $params['apiKey'] === CS_KEY
            && $params['response'] === 'json'
            && $params['signatureVersion'] === '3'
            && strtotime($params['expires']) > time()
            && $params['name'] === 'a b'
            && hash_equals(CloudStackSigner::signature($sorted, CS_SECRET), $signature)
            && ! str_contains($request->url(), CS_SECRET);
    });
});

it('tests a configured connection through the registry and reports the version', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', capabilities('4.19.1.0'))]);

    $connection = cloudStackConnection();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($connection->provider_version)->toBe('4.19.1.0')
        ->and($connection->healthChecks()->latest('checked_at')->first()?->message)->toBe('Apache CloudStack 4.19.1.0')
        ->and($connection->capabilities()->where('supported', true)->pluck('capability')->map->value->sort()->values()->all())->toBe(['compute.instances', 'compute.provision', 'compute.recover', 'compute.resize', 'discovery.resources', 'discovery.topology', 'network.firewall', 'network.networks', 'network.public_ips', 'network.vpc', 'operations.async', 'storage.snapshots', 'storage.volumes']);
});

it('keeps every connection on its own endpoint and credentials', function (): void {
    Http::fake([
        'https://mumbai.cloud.test/*' => csJson('listCapabilities', capabilities('4.19.0.0')),
        'https://pune.cloud.test/*' => csJson('listCapabilities', capabilities('4.20.0.0')),
    ]);

    $mumbai = cloudStackConnection('CloudStack Mumbai', 'https://mumbai.cloud.test/client/api', 'key-m', 'secret-m');
    $pune = cloudStackConnection('CloudStack Pune', 'https://pune.cloud.test/client/api', 'key-p', 'secret-p');

    expect($mumbai->refresh()->provider_version)->toBe('4.19.0.0')->and($pune->refresh()->provider_version)->toBe('4.20.0.0');
    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://mumbai.cloud.test/') && sentParams($r)['apiKey'] === 'key-m');
    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://pune.cloud.test/') && sentParams($r)['apiKey'] === 'key-p');
    Http::assertNotSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://pune.cloud.test/') && sentParams($r)['apiKey'] === 'key-m');
});

it('flags versions newer than tested and refuses unsupported old ones', function (): void {
    Http::fake([
        'https://new.cloud.test/*' => csJson('listCapabilities', capabilities('4.22.0.0')),
        'https://old.cloud.test/*' => csJson('listCapabilities', capabilities('4.15.2.0')),
    ]);

    $new = cloudStackConnection('New', 'https://new.cloud.test/client/api');
    $old = cloudStackConnection('Old', 'https://old.cloud.test/client/api');

    expect($new->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($new->healthChecks()->first()?->message)->toContain('newer than tested')
        ->and($old->refresh()->status)->toBe(ConnectionStatus::Degraded)
        ->and($old->status_message)->toBe('CloudStack 4.15.2.0 is older than the supported minimum 4.18.');
});

it('reports rejected keys as an authentication failure, separately from network failures', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', ['uuidList' => [], 'errorcode' => 401, 'errortext' => 'unable to verify user credentials and/or request signature'], 401)]);

    $connection = cloudStackConnection();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::AuthFailed)
        ->and($connection->status_message)->toContain('rejected the API key or signature (401)')
        ->and($connection->healthChecks()->first()?->outcome)->toBe('auth_failed');
});

it('normalises network failures without leaking the signed URL', function (string $curlError, string $message): void {
    Http::fake(static fn () => throw new ConnectionException("cURL error {$curlError} for ".CS_API.'?apiKey='.CS_KEY.'&signature=abc'));

    try {
        csClient()->query('listCapabilities');
        $this->fail('Expected ProviderUnavailable');
    } catch (ProviderUnavailable $exception) {
        expect($exception->getMessage())->toBe($message)
            ->and($exception->getPrevious())->toBeNull()
            ->and($exception->retryable())->toBeTrue();
    }
})->with([
    'dns' => ['6: Could not resolve host', 'CloudStack host name could not be resolved.'],
    'refused' => ['7: Failed to connect', 'Could not connect to CloudStack (connection refused or no route).'],
    'tls' => ['60: SSL certificate problem', 'TLS handshake or certificate check with CloudStack failed.'],
    'read timeout' => ['28: Operation timed out', 'CloudStack did not answer in time.'],
]);

it('treats a timeout on a state-changing command as an unknown outcome, never as safe to retry', function (): void {
    Http::fake(static fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30000 ms'));

    expect(fn () => csClient()->submit('startVirtualMachine', ['id' => 'vm-1']))->toThrow(OutcomeUnknown::class);
});

it('normalises API errors, rate limits and non-CloudStack answers', function (callable $fake, string $class, string $contains): void {
    Http::fake([CS_API.'*' => $fake]);

    try {
        csClient()->query('listCapabilities');
        $this->fail("Expected {$class}");
    } catch (Throwable $exception) {
        expect($exception)->toBeInstanceOf($class)->and($exception->getMessage())->toContain($contains);
    }
})->with([
    'invalid parameter' => [fn () => csJson('listCapabilities', ['errorcode' => 431, 'errortext' => 'Unable to execute API command due to invalid value'], 431), ProviderRejected::class, '(431)'],
    'missing entity' => [fn () => csJson('listCapabilities', ['errorcode' => 431, 'errortext' => 'Invalid parameter id value=x due to incorrect long value format, or entity does not exist'], 431), ProviderNotFound::class, 'does not exist'],
    'internal error' => [fn () => csJson('listCapabilities', ['errorcode' => 530, 'errortext' => 'Internal error executing command'], 530), ProviderRejected::class, '(530)'],
    'api throttling' => [fn () => csJson('listCapabilities', ['errorcode' => 429, 'errortext' => 'There are too many API calls'], 429, ['Retry-After' => '7']), ProviderRateLimited::class, 'rate limiting'],
    'gateway page' => [fn () => Http::response('<html>Bad gateway</html>', 502), ProviderUnavailable::class, 'HTTP 502'],
    'wrong url' => [fn () => Http::response('<html>Welcome</html>', 200), ProviderUnavailable::class, 'did not return a CloudStack API response'],
]);

it('passes the Retry-After of CloudStack throttling on', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', ['errorcode' => 429, 'errortext' => 'too many'], 429, ['Retry-After' => '7'])]);

    try {
        csClient()->query('listCapabilities');
    } catch (ProviderRateLimited $exception) {
        expect($exception->retryAfterSeconds)->toBe(7);
    }
});

it('limits requests per connection without affecting other connections', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', capabilities())]);
    $busy = csClient(limiter: 'cloudstack:busy', perSecond: 2, maxWait: 0);

    $busy->query('listCapabilities');
    $busy->query('listCapabilities');
    expect(fn () => $busy->query('listCapabilities'))->toThrow(ProviderRateLimited::class);

    expect(csClient(limiter: 'cloudstack:other', perSecond: 2)->query('listCapabilities'))->toHaveKey('capability');
});

it('paces bursts instead of failing them', function (): void {
    Http::fake([CS_API.'*' => csJson('listCapabilities', capabilities())]);
    $client = csClient(limiter: 'cloudstack:paced', perSecond: 2);
    $started = microtime(true);

    foreach (range(1, 3) as $_) {
        $client->query('listCapabilities');
    }

    expect(microtime(true) - $started)->toBeGreaterThan(0.5);
    Http::assertSentCount(3);
});

it('keeps CloudStack job ids for asynchronous commands', function (): void {
    Http::fake([CS_API.'*' => Http::sequence()
        ->push(['startvirtualmachineresponse' => ['id' => 'vm-1', 'jobid' => 'job-42']])
        ->push(['updatevirtualmachineresponse' => ['virtualmachine' => ['id' => 'vm-1']]])]);

    $async = csClient()->submit('startVirtualMachine', ['id' => 'vm-1']);
    $sync = csClient()->submit('updateVirtualMachine', ['id' => 'vm-1']);

    expect($async->completed)->toBeFalse()->and($async->providerJobRef)->toBe('job-42')->and($async->resourceExternalId)->toBe('vm-1')
        ->and($sync->completed)->toBeTrue()->and($sync->providerJobRef)->toBeNull();
});

it('maps CloudStack job states', function (array $job, OperationState $state, ?string $error): void {
    Http::fake([CS_API.'*' => csJson('queryAsyncJobResult', ['jobid' => 'job-42', 'jobinstanceid' => 'vm-1', ...$job])]);
    $adapter = new CloudStackAdapter(new ConnectionSettings('conn-1', CS_API, ['api_key' => CS_KEY, 'secret_key' => CS_SECRET]));

    $status = $adapter->operationStatus('job-42');

    expect($status->state)->toBe($state)->and($status->resourceExternalId)->toBe('vm-1')->and($status->errorMessage)->toBe($error);
    Http::assertSent(fn (Request $r): bool => sentParams($r)['command'] === 'queryAsyncJobResult' && sentParams($r)['jobid'] === 'job-42');
})->with([
    'in progress' => [['jobstatus' => 0], OperationState::Running, null],
    'succeeded' => [['jobstatus' => 1, 'jobresult' => ['virtualmachine' => ['id' => 'vm-1']]], OperationState::Succeeded, null],
    'failed' => [['jobstatus' => 2, 'jobresult' => ['errorcode' => 530, 'errortext' => 'Insufficient capacity']], OperationState::Failed, 'Insufficient capacity'],
]);

it('never writes keys, secrets or signatures to logs or health history, whatever fails', function (): void {
    $logged = [];
    Log::listen(static function ($message) use (&$logged): void {
        $logged[] = $message->message.' '.json_encode($message->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });
    Http::fake([CS_API.'*' => Http::sequence()
        ->push(['listcapabilitiesresponse' => ['errorcode' => 401, 'errortext' => 'unable to verify']], 401)
        ->pushResponse(Http::response('not json', 500))
        ->whenEmpty(static fn () => throw new ConnectionException('cURL error 28 for '.CS_API.'?apiKey='.CS_KEY.'&signature=sig'))]);

    $connection = cloudStackConnection();
    $checker = app(ConnectionHealthChecker::class);
    $checker->check($connection->refresh());
    $checker->check($connection->refresh());

    $history = json_encode($connection->healthChecks()->get()->toArray()).$connection->refresh()->status_message;
    foreach ([CS_KEY, CS_SECRET, 'signature='] as $secret) {
        expect(implode("\n", $logged))->not->toContain($secret)->and($history)->not->toContain($secret);
    }
});

it('offers CloudStack as a provider type with its credential and setting fields', function (): void {
    $definition = app(ProviderAdapters::class)->types()['cloudstack'];

    expect($definition->label)->toBe('Apache CloudStack')
        ->and(array_map(fn ($f) => $f->name, $definition->credentialFields))->toBe(['api_key', 'secret_key'])
        ->and($definition->credentialFields[1]->secret)->toBeTrue()
        ->and(array_map(fn ($f) => $f->name, $definition->configFields))->toBe(['timeout_seconds', 'requests_per_second', 'verify_tls']);
});
