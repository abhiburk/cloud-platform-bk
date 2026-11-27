<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

function fakeHorizon(?string $status): void
{
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->allows('all')->andReturn($status === null ? [] : [(object) ['name' => 'host-1', 'status' => $status]]);
    app()->instance(MasterSupervisorRepository::class, $repository);
}

it('reports liveness without checking dependencies', function (): void {
    $this->get('/up')->assertOk()->assertExactJson(['status' => 'ok'])->assertHeader('Cache-Control', 'no-store, private');
});

it('is ready when database, redis, queue workers and scheduler all work', function (): void {
    fakeHorizon('running');
    SchedulerCheck::beat();

    $this->get('/ready')->assertOk()->assertExactJson([
        'status' => 'ready',
        'checks' => ['database' => 'ok', 'redis' => 'ok', 'queue' => 'ok', 'scheduler' => 'ok'],
    ]);
});

it('is not ready when no queue worker runs', function (?string $status): void {
    fakeHorizon($status);
    SchedulerCheck::beat();

    $this->get('/ready')->assertStatus(503)->assertJsonPath('checks.queue', 'fail');
})->with(['no supervisor' => [null], 'paused' => ['paused']]);

it('is not ready when the scheduler heartbeat is stale', function (): void {
    fakeHorizon('running');
    SchedulerCheck::beat();
    Date::setTestNow(Date::now()->addMinutes(5));

    $this->get('/ready')->assertStatus(503)->assertJsonPath('checks.scheduler', 'fail');
});

it('is not ready when the database fails, and never leaks the error', function (): void {
    fakeHorizon('running');
    SchedulerCheck::beat();
    DB::shouldReceive('selectOne')->andThrow(new RuntimeException('could not connect to server at 10.0.0.5'));

    $response = $this->get('/ready')->assertStatus(503)->assertJsonPath('checks.database', 'fail');

    expect($response->getContent())->not->toContain('10.0.0.5');
});
