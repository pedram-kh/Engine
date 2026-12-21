<?php

declare(strict_types=1);

namespace App\Modules\Editing\Progress;

use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Editing\Services\ClientAdApprovals;
use App\Modules\Editing\Services\ClientAdBatches;
use App\Modules\Editing\Services\ClientAdBatchProgress;
use App\Modules\Editing\Services\EditingAds;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Handoff\HandoffReadiness;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\StrategyStepState;
use App\Modules\Strategy\Services\WaveCreatorSource;
use App\Modules\Strategy\Services\WaveCreatorStatus;
use App\Modules\Strategy\Services\WaveCreatorStepState;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PL-8X (pl-8x-plan.md §2, §3): reads the rows the wave Progress view is worked out from, as plain arrays. It decides nothing about
 * steps, rounds or what comes next ({@see WaveProgressPicture} does, with no database), and IT WRITES NOTHING: in particular it never makes
 * the ad rows the editor's page makes ({@see EditingAds::view()} answers them as they will be).
 *
 * Who counts (plan §2.1): a creator whose derived status is not `declined` and whose brief is not declined. Only their jobs are read; a
 * job whose script left the brief, a retired ad and a withdrawn batch never count.
 *
 * The number of queries does not depend on the number of creators, jobs, batches or rounds. With `client_ad_review_enabled` off no batch
 * table is read. No editor, client person, note, comment, file name or link is read into the facts.
 *
 * @phpstan-type CreatorFact array{slot: int, name: string|null, market: string|null, agreed: bool, scripts: int, scripts_approved: int, scripts_with_client: int, ready_for_brief: bool, briefed: bool, footage: string|null}
 * @phpstan-type AdFact array{id: int|null, state: string, made: bool, hook_changed: bool}
 * @phpstan-type JobFact array{id: int, ulid: string, slot: int, state: string, pool: bool, held: bool, ads: list<AdFact>}
 * @phpstan-type RoundFact array{id: int, job: int, number: int, open: bool, reason: string, opened_at: string, resubmitted_at: string|null, submission: int|null}
 * @phpstan-type DecisionFact array{id: int, job: int, ad: int, round: int|null, approved: bool, at: string}
 * @phpstan-type SubmissionFact array{id: int, send: int, at: string, approved: int, changes: int, forwarded_at: string|null, changed: list<array{ad: int, job: int}>}
 * @phpstan-type BatchFact array{id: int, ulid: string, name: string, word: string, send_count: int, items: list<array{ad: int, job: int, send: int, word: string|null}>, sendings: array<int, string>, submissions: list<SubmissionFact>}
 * @phpstan-type Facts array{client_review: bool, people: bool, strategy: array{usps: string, personas: string, matrix: string, concepts: string, creators: string}, creators: list<CreatorFact>, jobs: list<JobFact>, rounds: list<RoundFact>, decisions: list<DecisionFact>, batches: list<BatchFact>}
 */
final class WaveProgressFacts
{
    /** @return Facts */
    public static function read(Wave $wave, Brand $brand): array
    {
        $steps = StrategyStepState::read($wave);
        $markets = [];
        foreach ($steps[StrategyStepState::PERSONAS]['markets'] as $m) {
            $markets[$m['id']] = $m['code'];
        }

        $slots = WaveCreator::query()->where('wave_id', $wave->id)->orderBy('id')->get(['id', 'market_id', 'creator_id']);
        ['applications' => $applications, 'assignments' => $assignments] = WaveCreatorSource::maps($wave, WaveCreatorSource::campaign($wave));
        $approved = ClientAnswers::creatorApprovedByWave($wave->id);
        $scripts = WaveScript::query()->where('wave_id', $wave->id)->whereNotNull('wave_creator_id')->whereNull('archived_at')->get(['id', 'status', 'wave_creator_id'])->groupBy('wave_creator_id');
        $briefs = HandoffBrief::query()->where('wave_id', $wave->id)->get(['id', 'wave_creator_id', 'declined_at'])->keyBy('wave_creator_id');
        $footage = FootageSubmission::query()->where('wave_id', $wave->id)->pluck('state', 'brief_id');

        $byMarket = array_fill_keys(array_keys($markets), []);
        $counting = [];
        $briefSlot = [];
        foreach ($slots as $slot) {
            /** @var CampaignApplication|null $application */
            $application = $applications->get($slot->creator_id);
            /** @var CampaignAssignment|null $assignment */
            $assignment = $assignments->get($slot->creator_id);
            $status = WaveCreatorStatus::derive($application, $assignment)['status'];
            $yes = $approved[$slot->id] ?? false;
            $byMarket[$slot->market_id][] = ['status' => $status, 'approved' => $yes];
            $brief = $briefs->get($slot->id);
            if ($status === WaveCreatorStatus::DECLINED || $brief?->declined_at !== null) {
                continue;
            }
            /** @var list<WaveScript> $mine */
            $mine = array_values(($scripts->get($slot->id) ?? new Collection)->all());
            $counting[$slot->id] = [
                'slot' => $slot->id,
                'creator' => $slot->creator_id,
                'market' => $markets[$slot->market_id] ?? null,
                'agreed' => $status === WaveCreatorStatus::CONFIRMED && $yes,
                'scripts' => count($mine),
                'scripts_approved' => count(array_filter($mine, static fn (WaveScript $s): bool => $s->status === ScriptStatus::Approved)),
                'scripts_with_client' => count(array_filter($mine, static fn (WaveScript $s): bool => $s->status === ScriptStatus::ClientReview)),
                'ready_for_brief' => HandoffReadiness::decide($assignment, $brief, $yes, $mine)['ready'],
                'briefed' => $brief !== null,
                'footage' => $brief === null ? null : (($state = $footage->get($brief->id)) === null ? null : (string) $state),
            ];
            if ($brief !== null) {
                $briefSlot[$brief->id] = $slot->id;
            }
        }
        $names = Creator::query()->withoutGlobalScopes()->whereIn('id', array_column($counting, 'creator'))->pluck('display_name', 'id');
        $creators = [];
        foreach ($counting as $c) {
            $name = $names->get($c['creator']);
            unset($c['creator']);
            $creators[] = ['name' => $name === null ? null : (string) $name] + $c;
        }

        $jobRows = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('brief_id', array_keys($briefSlot))->whereNull('script_removed_at')->orderBy('id')->get();
        $view = EditingAds::view($jobRows);
        $jobs = [];
        foreach ($jobRows as $job) {
            $jobs[] = [
                'id' => $job->id, 'ulid' => $job->ulid, 'slot' => $briefSlot[$job->brief_id], 'state' => $job->state, 'pool' => EditingJobs::inPool($job), 'held' => EditingJobs::isHeld($job),
                'ads' => array_map(static fn (array $r): array => [
                    'id' => $r['ad']?->id, 'state' => $r['state'], 'made' => $r['ad']?->current_version_id !== null, 'hook_changed' => $r['ad'] !== null && $r['ad']->changed_since_upload,
                ], $view[$job->id] ?? []),
            ];
        }
        $jobIds = array_column($jobs, 'id');
        $rounds = [];
        foreach (EditingRound::query()->withoutGlobalScopes()->whereIn('job_id', $jobIds)->orderBy('job_id')->orderBy('number')->get() as $r) {
            $rounds[] = [
                'id' => $r->id, 'job' => $r->job_id, 'number' => $r->number, 'open' => $r->state === EditingRound::OPEN, 'reason' => $r->reason,
                'opened_at' => self::at($r->opened_at), 'resubmitted_at' => $r->resubmitted_at === null ? null : self::at($r->resubmitted_at), 'submission' => $r->client_submission_id,
            ];
        }
        $decisions = [];
        foreach (EditingAdDecision::query()->withoutGlobalScopes()->whereIn('job_id', $jobIds)->where('decided_by_kind', EditingAdDecision::BY_AGENCY)->orderBy('id')
            ->get(['id', 'job_id', 'ad_id', 'round_id', 'decision', 'created_at']) as $d) {
            $decisions[] = ['id' => $d->id, 'job' => $d->job_id, 'ad' => $d->ad_id, 'round' => $d->round_id, 'approved' => $d->decision === EditingAdDecision::APPROVED, 'at' => self::at($d->created_at)];
        }

        $client = ClientAdReviewEnabled::active();

        return [
            'client_review' => $client,
            'people' => $client && ClientAdBatches::brandHasPeople($brand),
            'strategy' => [
                'usps' => $steps[StrategyStepState::USPS]['state'],
                'personas' => $steps[StrategyStepState::PERSONAS]['state'],
                'matrix' => $steps[StrategyStepState::MATRIX]['state'],
                'concepts' => $steps[StrategyStepState::CONCEPTS]['state'],
                'creators' => WaveCreatorStepState::wave(array_values(array_map(WaveCreatorStepState::market(...), $byMarket)))['state'],
            ],
            'creators' => $creators,
            'jobs' => $jobs,
            'rounds' => $rounds,
            'decisions' => $decisions,
            'batches' => $client ? self::batches($wave, $jobIds) : [],
        ];
    }

    /**
     * The batches that are with the client and hold at least one ad of a counting job. The word of each is
     * {@see ClientAdBatchProgress::forAgency()}, so this view and the batch page cannot disagree.
     *
     * @param  list<int>  $jobIds
     * @return list<BatchFact>
     */
    private static function batches(Wave $wave, array $jobIds): array
    {
        $rows = ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('state', ClientAdBatch::SENT)->orderBy('id')->get();
        $ids = $rows->pluck('id')->all();
        $items = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('batch_id', $ids)->orderBy('id')->get();
        $live = $items->filter(static fn (ClientAdBatchItem $i): bool => $i->superseded_at === null);
        $decided = ClientAdApprovals::decisions($live);
        $submissions = ClientAdSubmission::query()->withoutGlobalScopes()->whereIn('batch_id', $ids)->orderBy('send_number')->get();
        $asked = EditingAdDecision::query()->withoutGlobalScopes()->whereIn('client_submission_id', $submissions->pluck('id')->all())
            ->where('decision', EditingAdDecision::CHANGES_REQUESTED)->orderBy('id')->get(['id', 'ad_id', 'job_id', 'client_submission_id'])->groupBy('client_submission_id');
        $words = ClientAdBatchProgress::forAgency($rows);
        $counts = array_fill_keys($jobIds, true);
        $out = [];
        foreach ($rows as $b) {
            $mine = [];
            foreach ($live as $i) {
                if ($i->batch_id === $b->id && isset($counts[$i->job_id])) {
                    $mine[] = ['ad' => $i->ad_id, 'job' => $i->job_id, 'send' => $i->send_number, 'word' => $decided[$i->id] ?? null];
                }
            }
            if ($mine === []) {
                continue;
            }
            // The batch stores its first and its current sending (R.X.5), not the ones between, so the date of EVERY later sending is taken
            // the same way: the first item made with that sending number.
            $sendings = [1 => self::at($b->sent_at)];
            foreach ($items as $i) {
                if ($i->batch_id === $b->id) {
                    $sendings[$i->send_number] ??= self::at($i->created_at);
                }
            }
            $subs = [];
            foreach ($submissions as $s) {
                if ($s->batch_id !== $b->id) {
                    continue;
                }
                $changed = [];
                foreach ($asked->get($s->id) ?? [] as $d) {
                    if (isset($counts[$d->job_id])) {
                        $changed[] = ['ad' => $d->ad_id, 'job' => $d->job_id];
                    }
                }
                $subs[] = [
                    'id' => $s->id, 'send' => $s->send_number, 'at' => self::at($s->submitted_at), 'approved' => $s->approved_count, 'changes' => $s->changes_count,
                    'forwarded_at' => $s->forwarded_at === null ? null : self::at($s->forwarded_at), 'changed' => $changed,
                ];
            }
            $out[] = ['id' => $b->id, 'ulid' => $b->ulid, 'name' => $b->name, 'word' => $words[$b->id], 'send_count' => $b->send_count, 'items' => $mine, 'sendings' => $sendings, 'submissions' => $subs];
        }

        return $out;
    }

    private static function at(Carbon $c): string
    {
        return $c->toIso8601String();
    }
}
