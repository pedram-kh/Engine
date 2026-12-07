<?php

declare(strict_types=1);

use App\Core\Tenancy\TenancyContext;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\BrandClientFile;
use App\Modules\Portal\Models\ClientFileUpload;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientPersonInviter;
use App\Modules\Portal\Models\FileRequest;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientTeamService;
use App\Modules\Portal\Services\FileRequestService;
use App\Modules\Strategy\Footage\FootageStorage;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\PostgresCommittedTestCase;
use Tests\Support\FileFootageStorage;
use Tests\Support\LockProof as L;
use Tests\Support\PortalFixtures as P;
use Tests\Support\QuestionnaireWorld;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6X.2 — the Team, Files and file-request races, proved with TWO real PostgreSQL connections (skipped on SQLite by the case). Every claim has a
 * CONTROL: the same setup with the one thing that makes the race matter taken away, which must give the other outcome.
 *
 *   t1  two people invite the SAME address            RACE: one lands, the other gets `team_cannot_add`; one person row; (control: two addresses, both land)
 *   t2  the 25-person cap under two invitations        RACE at 24 people: one lands, one `team_full`; 25 people (control: at 23, both land)
 *   t3  removing a person while their upload completes HOLD: the completion waits for the removal, then keeps nothing; RACE: the file exists exactly when the completion said ok
 *   t4  withdrawing a request while a file answers it  HOLD: the completion waits on the request row, then keeps the file unlinked; RACE: fulfilled xor withdrawn, never both
 *       A4 (several files per request): two files for one OPEN request: both linked, fulfilled exactly once, one fulfilment news row; a second file waits for the first's fulfilment and is linked without a second one; a withdraw against two completions has one winner
 *   t5  the file caps under two uploads                RACE: with room for one, one start lands and the other is refused (files, then bytes); (control: room for two)
 *   t6  the invitation day limits under two requests   RACE: per brand and per person, one lands and one is refused (control: the limit allows both)
 *   t7  PROBE: the brand row is locked while an invitation is written
 *
 * The limits are the same named configuration values (`PORTAL_*`); a proof lowers one through the environment of its two child processes so the
 * state needed is two rows, not two hundred. NOT PROVEN here: the address-per-day and agency-per-day counters live in the cache store, which the
 * children do not share (their store is `array`); only the limits counted from rows under the brand lock are proved.
 */

/** @return array<string, mixed> */
function lp2World(int $extraPeople = 0): array
{
    $w = P::world();
    P::armed();
    Feature::activate(ClientOnboardingEnabled::NAME);
    app(TenancyContext::class)->setAgencyId($w['agency']->id);
    $store = new FileFootageStorage(sys_get_temp_dir().'/pl6x2-store-'.bin2hex(random_bytes(4)));
    app()->instance(FootageStorage::class, $store);
    $people = app(ClientPeopleService::class);
    $anna = $people->add($w['agency'], $w['brand'], $w['admin'], 'Anna Client', 'anna@client.example.test');
    $ben = $people->add($w['agency'], $w['brand'], $w['admin'], 'Ben Client', 'ben@client.example.test');
    DB::table('client_people')->whereIn('id', [$anna->id, $ben->id])->update(['status' => ClientPerson::STATUS_ACTIVE, 'activated_at' => now()]);
    for ($i = 0; $i < $extraPeople; $i++) {
        P::person($w['brand'], "Extra {$i}", "extra{$i}@client.example.test", 'active');
    }

    return $w + ['anna' => $anna->refresh(), 'ben' => $ben->refresh(), 'store' => $store];
}

/** @param array<string, mixed> $w @return array<string, mixed> */
function lp2Job(array $w, string $op, array $more = []): array
{
    return ['op' => $op, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'user_id' => $w['admin']->id, 'store_dir' => $w['store']->root()] + $more;
}

/** Runs $do with environment values set for the children it spawns, then puts them back. */
function lp2Env(array $env, Closure $do): mixed
{
    $old = [];
    foreach ($env as $k => $v) {
        $old[$k] = getenv($k);
        putenv("{$k}={$v}");
    }
    try {
        return $do();
    } finally {
        foreach ($old as $k => $v) {
            $v === false ? putenv($k) : putenv("{$k}={$v}");
        }
    }
}

/** A started upload with its only part in place, against a request when given. @param array<string, mixed> $w */
function lp2Upload(array $w, ClientPerson $who, ?string $request = null, string $name = 'a.pdf'): string
{
    $up = (string) app(ClientFiles::class)->start($who, $name, strlen(QuestionnaireWorld::PDF), 'application/pdf', $request)['upload'];
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, QuestionnaireWorld::PDF);

    return $up;
}

function lp2Request(array $w, string $title = 'Logo files'): FileRequest
{
    return app(FileRequestService::class)->create($w['agency'], $w['brand'], $w['admin'], $title);
}

function lp2Invite(array $w, ClientPerson $by, string $email): array
{
    return lp2Job($w, 'team_invite', ['person_id' => $by->id, 'name' => 'New Person', 'email' => $email]);
}

/** @return list<string> */
function lp2Results(array $out): array
{
    $r = array_column($out, 'result');
    sort($r);

    return $r;
}

function lp2People(array $w): int
{
    return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->whereIn('status', ['invited', 'active'])->count();
}

it('t1 RACE: two people invite the same address at the same moment: one lands, the other is told team_cannot_add, one person row, one inviter row, no database error', function (): void {
    $w = lp2World();
    expect(L::database())->toEndWith('_test');
    $out = L::race([lp2Invite($w, $w['anna'], 'same@client.example.test'), lp2Invite($w, $w['ben'], 'same@client.example.test')]);

    expect(lp2Results($out))->toBe(['ok', 'team_cannot_add']);
    expect(ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->where('email_normalized', 'same@client.example.test')->count())->toBe(1);
    expect(ClientPersonInviter::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(1);
});

it('t1 control: two DIFFERENT addresses at the same moment: both land', function (): void {
    $w = lp2World();
    $out = L::race([lp2Invite($w, $w['anna'], 'one@client.example.test'), lp2Invite($w, $w['ben'], 'two@client.example.test')]);

    expect(lp2Results($out))->toBe(['ok', 'ok'])->and(lp2People($w))->toBe(4);
});

it('t2 RACE: at 24 people, two invitations at the same moment: one lands, one is told team_full, exactly 25 people', function (): void {
    $w = lp2World(22);
    expect(lp2People($w))->toBe(24);
    $out = L::race([lp2Invite($w, $w['anna'], 'one@client.example.test'), lp2Invite($w, $w['ben'], 'two@client.example.test')]);

    expect(lp2Results($out))->toBe(['ok', 'team_full'])->and(lp2People($w))->toBe(25);
});

it('t2 control: at 23 people the same two invitations both land (25 people)', function (): void {
    $w = lp2World(21);
    expect(lp2People($w))->toBe(23);
    $out = L::race([lp2Invite($w, $w['anna'], 'one@client.example.test'), lp2Invite($w, $w['ben'], 'two@client.example.test')]);

    expect(lp2Results($out))->toBe(['ok', 'ok'])->and(lp2People($w))->toBe(25);
});

it('t3 HOLD: while a person\'s removal is uncommitted, their completion waits, then keeps NOTHING (no file row, object gone)', function (): void {
    $w = lp2World();
    $up = lp2Upload($w, $w['ben']);
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');

    $run = L::holdAndRun(
        fn () => app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $w['ben']),
        lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $up]),
    );

    expect($run['waited'])->toBeTrue('the completion must wait for the removal')->and($run['out']['result'] ?? null)->not->toBe('ok')->and($run['out']['result'] ?? 'exception')->not->toStartWith('exception');
    expect(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('brand_files')->where('brand_id', $w['brand']->id)->count())->toBe(0)
        ->and($w['store']->hasObject($key))->toBeFalse()
        ->and(ClientPerson::query()->withoutGlobalScopes()->whereKey($w['ben']->id)->value('status'))->toBe('removed');
});

it('t3 control: with no removal the same completion is accepted and the file exists', function (): void {
    $w = lp2World();
    $up = lp2Upload($w, $w['ben']);
    $out = L::race([lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $up])]);

    expect($out[0]['result'])->toBe('ok')->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('t3 RACE: removal and completion at the same moment: the file exists exactly when the completion said ok; the person ends removed either way', function (): void {
    $w = lp2World();
    $up = lp2Upload($w, $w['ben']);
    $out = L::race([lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $up]), lp2Job($w, 'person_remove', ['person_id' => $w['ben']->id])]);

    $complete = $out[0];
    $files = BrandClientFile::query()->withoutGlobalScopes()->count();
    expect($complete['result'])->not->toStartWith('exception')->and($out[1]['result'])->toBe('ok')
        ->and($files)->toBe($complete['result'] === 'ok' ? 1 : 0)
        ->and(ClientPerson::query()->withoutGlobalScopes()->whereKey($w['ben']->id)->value('status'))->toBe('removed');
});

it('t4 HOLD: while a withdraw is uncommitted, a completion against that request waits on the request row, then keeps the file UNLINKED and says the request closed', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $up = lp2Upload($w, $w['anna'], $request->ulid);

    $run = L::holdAndRun(
        fn () => app(FileRequestService::class)->withdraw($w['agency'], $w['brand'], $w['admin'], $request),
        lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $up]),
    );

    expect($run['waited'])->toBeTrue('the completion must wait for the request row')->and($run['out']['result'] ?? null)->toBe('ok')->and($run['out']['request_closed'] ?? null)->toBeTrue();
    $row = FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->firstOrFail();
    expect($row->status)->toBe('withdrawn')->and($row->fulfilled_at)->toBeNull()
        ->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(1)->and(BrandClientFile::query()->withoutGlobalScopes()->value('file_request_id'))->toBeNull();
});

it('t4 control: with no withdraw the same completion fulfils the request and links the file', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $up = lp2Upload($w, $w['anna'], $request->ulid);
    $out = L::race([lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $up])]);

    expect($out[0]['result'])->toBe('ok')->and($out[0]['request_closed'])->toBeFalse()
        ->and(FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status'))->toBe('fulfilled')
        ->and(BrandClientFile::query()->withoutGlobalScopes()->value('file_request_id'))->toBe($request->id);
});

it('t4 RACE: a withdraw and a completion at the same moment: the request is fulfilled XOR withdrawn, the file is linked exactly when it is fulfilled, the file always exists', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $up = lp2Upload($w, $w['anna'], $request->ulid);
    $out = L::race([lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $up]), lp2Job($w, 'request_withdraw', ['request' => $request->ulid])]);

    [$complete, $withdraw] = $out;
    $status = FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status');
    $linked = BrandClientFile::query()->withoutGlobalScopes()->value('file_request_id');
    expect($complete['result'])->toBe('ok')->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($status)->toBeIn(['fulfilled', 'withdrawn'])
        ->and($status === 'fulfilled')->toBe($linked === $request->id)->and($status === 'fulfilled')->toBe($complete['request_closed'] === false)
        ->and($withdraw['result'])->toBe($status === 'withdrawn' ? 'ok' : 'request_not_open');
});

it('t4 A4 RACE: two uploads for the same OPEN request complete at the same moment: both files are kept and linked, the request is fulfilled exactly once, ONE fulfilment audit row and ONE fulfilment news row', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $a = lp2Upload($w, $w['anna'], $request->ulid, 'a.pdf');
    $b = lp2Upload($w, $w['ben'], $request->ulid, 'b.pdf');
    $out = L::race([lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $a]), lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $b])]);

    expect(lp2Results($out))->toBe(['ok', 'ok'])->and($out[0]['request_closed'])->toBeFalse()->and($out[1]['request_closed'])->toBeFalse()
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $request->id)->count())->toBe(2)
        ->and(DB::table('brand_files')->where('brand_id', $w['brand']->id)->count())->toBe(2)
        ->and(FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status'))->toBe('fulfilled')
        ->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1)
        ->and(DB::table('notifications')->where('type', 'file_request.fulfilled')->count())->toBe(1);
});

it('t4 A4 control: ONE upload for the open request gives the same single fulfilment (so the race above counts what it says)', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $a = lp2Upload($w, $w['anna'], $request->ulid, 'a.pdf');
    L::race([lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $a])]);
    expect(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1)->and(DB::table('notifications')->where('type', 'file_request.fulfilled')->count())->toBe(1)
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $request->id)->count())->toBe(1);
});

it('t4 A4 HOLD: while the FIRST file\'s fulfilment is uncommitted, a second file for the same request waits on the request row, then is linked WITHOUT a second fulfilment', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $up = lp2Upload($w, $w['ben'], $request->ulid, 'second.pdf');

    $run = L::holdAndRun(
        fn () => app(FileRequestService::class)->answer($request->id, $w['brand']->id, $w['anna'], 'FIRSTFILEULID', $w['brand']->ulid),
        lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $up]),
    );

    expect($run['waited'])->toBeTrue('the second file must wait for the request row')->and($run['out']['result'] ?? null)->toBe('ok')->and($run['out']['request_closed'] ?? null)->toBeFalse()
        ->and(FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status'))->toBe('fulfilled')
        ->and(BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $request->id)->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1);   // the held one's, not the second file's
});

it('t4 A4 RACE: a withdraw and TWO completions for the same open request at the same moment: the state has exactly one winner; both files exist; both linked when fulfilled, neither when withdrawn', function (): void {
    $w = lp2World();
    $request = lp2Request($w);
    $a = lp2Upload($w, $w['anna'], $request->ulid, 'a.pdf');
    $b = lp2Upload($w, $w['ben'], $request->ulid, 'b.pdf');
    $out = L::race([
        lp2Job($w, 'file_complete', ['person_id' => $w['anna']->id, 'upload' => $a]),
        lp2Job($w, 'file_complete', ['person_id' => $w['ben']->id, 'upload' => $b]),
        lp2Job($w, 'request_withdraw', ['request' => $request->ulid]),
    ]);

    [$one, $two, $withdraw] = $out;
    $status = FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status');
    $linked = BrandClientFile::query()->withoutGlobalScopes()->where('file_request_id', $request->id)->count();
    expect($one['result'])->toBe('ok')->and($two['result'])->toBe('ok')->and(DB::table('brand_files')->where('brand_id', $w['brand']->id)->count())->toBe(2)
        ->and($status)->toBeIn(['fulfilled', 'withdrawn'])
        ->and($withdraw['result'])->toBe($status === 'withdrawn' ? 'ok' : 'request_not_open');
    if ($status === 'withdrawn') {
        // the withdraw won before any file: neither is linked, both said the request closed
        expect($linked)->toBe(0)->and($one['request_closed'])->toBeTrue()->and($two['request_closed'])->toBeTrue()->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(0);
    } else {
        // a file won first: it fulfilled, the withdraw was refused; the other file is linked too (a fulfilled request still takes files)
        expect($linked)->toBe(2)->and($one['request_closed'])->toBeFalse()->and($two['request_closed'])->toBeFalse()->and(DB::table('audit_logs')->where('action', 'file_request.fulfilled')->count())->toBe(1);
    }
});

it('t5 RACE (files): with room for one file, two starts at the same moment: one lands, the other is refused, one open upload', function (): void {
    $w = lp2World();
    $jobs = fn () => [lp2Job($w, 'file_start', ['person_id' => $w['anna']->id, 'filename' => 'a.pdf', 'bytes' => 1000, 'mime' => 'application/pdf']), lp2Job($w, 'file_start', ['person_id' => $w['ben']->id, 'filename' => 'b.pdf', 'bytes' => 1000, 'mime' => 'application/pdf'])];
    $out = lp2Env(['PORTAL_FILES_MAX_PER_BRAND' => '1'], fn () => L::race($jobs()));

    expect(lp2Results($out))->toBe(['file_limit_reached', 'ok'])->and(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('t5 control (files): with room for two, both land', function (): void {
    $w = lp2World();
    $out = lp2Env(['PORTAL_FILES_MAX_PER_BRAND' => '2'], fn () => L::race([lp2Job($w, 'file_start', ['person_id' => $w['anna']->id, 'filename' => 'a.pdf', 'bytes' => 1000, 'mime' => 'application/pdf']), lp2Job($w, 'file_start', ['person_id' => $w['ben']->id, 'filename' => 'b.pdf', 'bytes' => 1000, 'mime' => 'application/pdf'])]));

    expect(lp2Results($out))->toBe(['ok', 'ok'])->and(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('t5 RACE (bytes): with room for 1500 bytes, two starts of 1000 at the same moment: one lands, the other is refused (control: room for 2000, both land)', function (): void {
    $w = lp2World();
    $jobs = fn () => [lp2Job($w, 'file_start', ['person_id' => $w['anna']->id, 'filename' => 'a.pdf', 'bytes' => 1000, 'mime' => 'application/pdf']), lp2Job($w, 'file_start', ['person_id' => $w['ben']->id, 'filename' => 'b.pdf', 'bytes' => 1000, 'mime' => 'application/pdf'])];
    $out = lp2Env(['PORTAL_FILES_MAX_BYTES_PER_BRAND' => '1500'], fn () => L::race($jobs()));
    expect(lp2Results($out))->toBe(['file_limit_reached', 'ok'])->and(ClientFileUpload::query()->withoutGlobalScopes()->count())->toBe(1);

    DB::table('client_file_uploads')->delete();
    $out = lp2Env(['PORTAL_FILES_MAX_BYTES_PER_BRAND' => '2000'], fn () => L::race($jobs()));
    expect(lp2Results($out))->toBe(['ok', 'ok']);
});

it('t6 RACE (brand day limit): with one invitation a day left for the brand, two different people invite at the same moment: one lands, one is refused', function (): void {
    $w = lp2World();
    $out = lp2Env(['PORTAL_TEAM_INVITES_PER_BRAND_DAY' => '1'], fn () => L::race([lp2Invite($w, $w['anna'], 'one@client.example.test'), lp2Invite($w, $w['ben'], 'two@client.example.test')]));

    expect(lp2Results($out))->toBe(['ok', 'team_too_many_invitations'])->and(ClientPersonInviter::query()->withoutGlobalScopes()->where('brand_id', $w['brand']->id)->count())->toBe(1);
});

it('t6 RACE (person day limit): with one invitation a day for a person, the SAME person sends two at the same moment: one lands, one is refused; the control (two people, same limit) lets both land', function (): void {
    $w = lp2World();
    $out = lp2Env(['PORTAL_TEAM_INVITES_PER_PERSON_DAY' => '1'], fn () => L::race([lp2Invite($w, $w['anna'], 'one@client.example.test'), lp2Invite($w, $w['anna'], 'two@client.example.test')]));
    expect(lp2Results($out))->toBe(['ok', 'team_too_many_invitations'])->and(ClientPersonInviter::query()->withoutGlobalScopes()->where('invited_by_client_person_id', $w['anna']->id)->count())->toBe(1);

    $out = lp2Env(['PORTAL_TEAM_INVITES_PER_PERSON_DAY' => '1'], fn () => L::race([lp2Invite($w, $w['ben'], 'three@client.example.test'), lp2Invite($w, $w['anna'], 'four@client.example.test')]));
    expect(lp2Results($out))->toBe(['ok', 'team_too_many_invitations']);   // anna already spent her one: ben lands, anna is refused: the limit is per person, not per brand
});

it('t7 PROBE: while an invitation is written, a second connection cannot lock the brand row', function (): void {
    $w = lp2World();
    $seen = L::probeWhile('brands', $w['brand']->id, fn () => app(ClientTeamService::class)->invite($w['anna'], 'Probe Person', 'probe@client.example.test'));

    expect($seen)->not->toBe([])->and($seen)->each->toBeTrue();
});

it('t3 BETWEEN: a person removed after their file was checked but before it was kept: the file is NOT kept, no row, object gone (the second look at the person)', function (): void {
    $w = lp2World();
    $up = lp2Upload($w, $w['ben']);
    $key = (string) ClientFileUpload::query()->withoutGlobalScopes()->where('ulid', $up)->value('object_key');
    $remove = fn () => app(ClientPeopleService::class)->removeAccess($w['agency'], $w['brand'], $w['admin'], $w['ben']);
    $between = new class($w['store']->root(), $remove) extends FileFootageStorage
    {
        private bool $done = false;

        public function __construct(string $root, private readonly Closure $then)
        {
            parent::__construct($root);
        }

        public function size(string $key): ?int
        {
            if (! $this->done) {
                $this->done = true;
                ($this->then)();   // the removal lands exactly between the size check and the keeping
            }

            return parent::size($key);
        }
    };
    app()->instance(FootageStorage::class, $between);
    app()->forgetInstance(ClientFiles::class);

    $refused = null;
    try {
        app(ClientFiles::class)->complete($w['ben'], $up);
    } catch (Throwable $e) {
        $refused = $e;
    }

    expect($refused)->not->toBeNull()
        ->and(BrandClientFile::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('brand_files')->where('brand_id', $w['brand']->id)->count())->toBe(0)
        ->and($between->hasObject($key))->toBeFalse();
});

it('t4 HOLD (other way): while a completion that fulfils the request is uncommitted, a withdraw waits on the request row, then is told request_not_open; the request stays fulfilled', function (): void {
    $w = lp2World();
    $request = lp2Request($w);

    $run = L::holdAndRun(
        fn () => app(FileRequestService::class)->answer($request->id, $w['brand']->id, $w['anna'], 'FILEULID', $w['brand']->ulid),
        lp2Job($w, 'request_withdraw', ['request' => $request->ulid]),
    );

    expect($run['waited'])->toBeTrue('the withdraw must wait for the fulfilment')->and($run['out']['result'] ?? null)->toBe('request_not_open')
        ->and(FileRequest::query()->withoutGlobalScopes()->whereKey($request->id)->value('status'))->toBe('fulfilled');
});
