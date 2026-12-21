<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveConcept;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\Pl73Fixtures as R;
use Tests\Support\Pl8Fixtures as P;

/**
 * PL-8X: waves with several creators at chosen points, built by the product's own calls on top of {@see P::approved()}, and the
 * read of the wave Progress view.
 */
final class Pl8xFixtures
{
    /** How far {@see Creator()} takes a creator, in order. */
    public const array STAGES = ['added', 'agreed', 'scripted', 'briefed', 'submitted', 'footage', 'claimed', 'review', 'approved'];

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function progress(array $w, ?User $as = null, ?string $brand = null, ?string $wave = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->getJson(self::url($w, $brand, $wave));
    }

    /** @param  array<string, mixed>  $w */
    public static function url(array $w, ?string $brand = null, ?string $wave = null): string
    {
        return "/api/v1/agencies/{$w['agency']->ulid}/brands/".($brand ?? $w['brand']->ulid).'/waves/'.($wave ?? $w['wave']->ulid).'/progress';
    }

    /**
     * One step of the answer.
     *
     * @param  TestResponse<Response>  $r
     * @return array<string, mixed>
     */
    public static function step(TestResponse $r, string $key): array
    {
        return P::row($r->json('data.steps'), 'key', $key);
    }

    /**
     * The states of all steps: done `D`, in progress `P`, not started `-`; the amber one in brackets.
     *
     * @param  TestResponse<Response>  $r
     */
    public static function line(TestResponse $r): string
    {
        $out = '';
        foreach (P::rows($r->json('data.steps')) as $s) {
            $c = ['done' => 'D', 'in_progress' => 'P', 'not_started' => '-'][(string) $s['state']];
            $out .= $s['current'] === true ? "[{$c}]" : $c;
        }

        return $out;
    }

    /**
     * The rounds in short: `agency 1 closed`, `client 2 open:editor_works`.
     *
     * @param  TestResponse<Response>  $r
     * @return list<string>
     */
    public static function rounds(TestResponse $r): array
    {
        return array_values(P::rows($r->json('data.rounds'))->map(
            static fn (array $x): string => "{$x['loop']} {$x['number']} {$x['state']}".($x['waiting'] === null ? '' : ":{$x['waiting']}"),
        )->all());
    }

    /**
     * The codes of the events of one part of one round, in order.
     *
     * @param  TestResponse<Response>  $r
     * @return list<string>
     */
    public static function events(TestResponse $r, int $round, int $part = 0): array
    {
        return array_values(P::rows($r->json("data.rounds.{$round}.parts.{$part}.events"))->map(static fn (array $e): string => (string) $e['code'])->all());
    }

    /**
     * Another creator in the same wave, taken to `$stage`. The answer is `$w` with that creator's own `creator`, `slot`, `assignment`,
     * `script`, `user`, `brief`, `job`, `ads`, so every helper of the earlier fixtures works on it.
     *
     * @param  array<string, mixed>  $w
     * @return array<string, mixed>
     */
    public static function creator(array $w, string $name, string $stage = 'approved'): array
    {
        $to = (int) array_search($stage, self::STAGES, true);
        $creator = Creator::factory()->approved()->create(['is_discoverable' => true, 'display_name' => $name]);
        $assignment = CreatorFixtures::assign($w['campaign'], $creator, AssignmentStatus::Contracted);
        $slot = CreatorFixtures::slot($w, $creator);
        $c = array_merge($w, ['creator' => $creator, 'assignment' => $assignment, 'slot' => $slot, 'user' => $creator->user()->firstOrFail()]);
        if ($to >= 1) {
            Pl62Fixtures::approveCreator($c, $slot);
        }
        if ($to >= 2) {
            [$c['script']] = Pl62Fixtures::script($c, $slot, 'Hello there');
        }
        if ($to >= 3) {
            F::as($c['admin'])->postJson(Pl62Fixtures::url($c, $slot), [])->assertCreated();
            $c['brief'] = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->firstOrFail();
            $c['brief']->forceFill(['acknowledged_at' => now()])->save();
        }
        if ($to >= 4) {
            Pl63Fixtures::fillAndSubmit($c);
        }
        if ($to >= 5) {
            F::approveAll($c);
            $c['job'] = F::job($c);
        }
        if ($to >= 6) {
            F::claim($c, $c['job'])->assertOk();
        }
        if ($to >= 7) {
            $c['ads'] = [];
            foreach (A::ads($c) as $ad) {
                $c['ads'][] = (string) $ad['id'];
                R::reupload($c, (string) $ad['id']);
            }
            A::submit($c)->assertOk();
        }
        if ($to >= 8) {
            R::approveAll($c);
        }

        return $c;
    }

    /** The ulid of an ad's current version. */
    public static function current(string $ad): string
    {
        $row = EditingAd::query()->withoutGlobalScopes()->where('ulid', $ad)->firstOrFail();

        return EditingAdVersion::query()->withoutGlobalScopes()->whereKey($row->current_version_id)->firstOrFail()->ulid;
    }

    /**
     * The agency sends these ads (positions) of the creator's job back.
     *
     * @param  array<string, mixed>  $c
     * @param  list<int>  $which
     */
    public static function sendBack(array $c, array $which = [0]): void
    {
        foreach ($which as $i) {
            R::changes($c, $c['ads'][$i], self::current($c['ads'][$i]))->assertOk();
        }
    }

    /**
     * The editor makes a new version of every ad that was sent back (or is still empty), and resubmits.
     *
     * @param  array<string, mixed>  $c
     */
    public static function fix(array $c, bool $resubmit = true): void
    {
        foreach (EditingAd::query()->withoutGlobalScopes()->where('job_id', $c['job']->id)->whereIn('state', [EditingAd::CHANGES_REQUESTED, EditingAd::EMPTY])->orderBy('position')->get() as $ad) {
            R::reupload($c, $ad->ulid);
        }
        if ($resubmit) {
            R::resubmit($c)->assertOk();
        }
    }

    /**
     * One whole agency round: sent back, fixed, approved.
     *
     * @param  array<string, mixed>  $c  a creator whose job is in review
     * @param  list<int>  $which
     */
    public static function agencyRound(array $c, array $which = [0]): void
    {
        self::sendBack($c, $which);
        self::fix($c);
        R::approveAll($c);
    }

    /**
     * The brand answers the batch's current sending: changes on these items (positions), the rest approved. Returns the submission's ulid.
     *
     * @param  array<string, mixed>  $w
     * @param  list<int>  $changes
     */
    public static function clientAnswers(array $w, string $batch, array $changes = []): string
    {
        $z = P::client($w);
        P::decideAll($z, $batch, $changes);
        P::submit($z, $batch)->assertOk();

        return ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', P::batch($batch)->id)->orderByDesc('send_number')->firstOrFail()->ulid;
    }

    /**
     * One whole client round: changes asked, sent to the editor, fixed, approved by the agency, sent again.
     *
     * @param  array<string, mixed>  $c
     * @param  list<int>  $changes
     */
    public static function clientRound(array $c, string $batch, array $changes = [0]): void
    {
        P::sendToEditor($c, self::clientAnswers($c, $batch, $changes))->assertOk();
        self::fix($c);
        R::approveAll($c);
        P::sendAgain($c, $batch)->assertOk();
    }

    /**
     * Every part of Strategy complete, through the product's own calls: one market, a USP, a persona, a cell and an approved concept.
     *
     * @param  array<string, mixed>  $w
     */
    public static function finishStrategy(array $w): void
    {
        StrategyFixtures::keepMarkets($w, ['SK'])->assertOk();
        $usp = Pl25Fixtures::usps($w)[0];
        $persona = Pl25Fixtures::personas($w)[0];
        Pl25Fixtures::cell($w, 'SK', $persona, $usp)->assertOk();
        $concept = Pl25Fixtures::concept($w, 'SK', $persona);
        // Every concept of the wave: the one a script names is there already.
        WaveConcept::query()->withoutGlobalScopes()->where('wave_id', $w['wave']->id)->update(['status' => 'approved']);
        Pl25Fixtures::mark($w, 'usps')->assertSuccessful();
        Pl25Fixtures::mark($w, 'personas', 'SK')->assertSuccessful();
        Pl25Fixtures::mark($w, 'matrix', 'SK')->assertSuccessful();
    }

    public static function jobState(EditingJob $job): string
    {
        return F::fresh($job)->state;
    }
}
