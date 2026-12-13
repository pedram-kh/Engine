<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 (plan §3.1, §3.6, §4.1): the AGENCY side of client batches: list a wave's batches, send a new batch, read one, switch its
 * downloads, withdraw it. Who: admin and manager write; admin, manager and staff read; an editor (and anyone outside the agency) gets the
 * same 404 as a batch that does not exist (the editor wall also refuses these routes before they run).
 *
 * Send: every job must be agency-APPROVED (job `approved`, every live ad `approved` with a version) and none of its ads may sit in
 * another batch that is with the client; locks: the jobs (by id, FOR UPDATE, the PL-7 job lock), then the new rows. The version sent is
 * each ad's current version AT SEND, written once on the item and never updated.
 *
 * Withdraw: the batch row FOR UPDATE; refused once the brand submitted the current sending (`batch.submitted`) and when already withdrawn.
 * Mails, bells and board moves of a send are PL-8 Part 2. Audit rows hold ids, counts and a flag: never a name, a note or a link.
 */
final class ClientAdBatches
{
    public const int NAME_MAX = 80;

    public const int NOTE_MAX = 2000;

    public const int LABEL_MAX = 40;

    /**
     * @return array{wave: array<string, mixed>, batches: list<array<string, mixed>>}
     *
     * @throws EditingRefused
     */
    public function list(Agency $agency, User $user, string $waveUlid): array
    {
        EditingAccess::assertTeam($user);
        $wave = $this->wave($agency, $waveUlid);
        $batches = ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->orderByDesc('id')->get();

        return ['wave' => ['id' => $wave->ulid, 'name' => $wave->name], 'batches' => $this->present($batches)];
    }

    /**
     * @param  list<string>  $jobUlids
     * @return array<string, mixed> the batch as {@see show()} reads it
     *
     * @throws EditingRefused
     */
    public function send(Agency $agency, User $user, string $waveUlid, string $name, array $jobUlids, bool $downloads, ?string $note): array
    {
        EditingAccess::assertManager($user);
        $wave = $this->wave($agency, $waveUlid);
        $cleanName = self::text($name, self::NAME_MAX, 'name');
        $cleanNote = $note === null || trim($note) === '' ? null : self::text($note, self::NOTE_MAX, 'note');
        $ulids = array_values(array_unique(array_filter($jobUlids, 'is_string')));
        if ($ulids === []) {
            throw new EditingRefused(EditingRefused::BATCH_EMPTY, 'Pick at least one creator\'s ads.', 422, ['field' => 'jobs']);
        }
        $jobs = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('wave_id', $wave->id)->whereIn('ulid', $ulids)->pluck('id')->all();
        if (count($jobs) !== count($ulids)) {
            throw EditingRefused::notFound();   // a job of another wave or agency, or none: the same 404
        }
        $brand = Brand::query()->withoutGlobalScopes()->whereKey($wave->brand_id)->first() ?? throw EditingRefused::notFound();
        if (! self::brandHasPeople($brand)) {
            throw new EditingRefused(EditingRefused::BATCH_NO_PEOPLE, 'Nobody at the brand has access to the portal yet. Invite someone first.', 409);
        }

        try {
            $batch = DB::transaction(function () use ($agency, $user, $wave, $brand, $jobs, $cleanName, $cleanNote, $downloads): ClientAdBatch {
                // PL-8 Part 2: the wave first (lock order wave, batch, card, job): the board rule below moves the creators' cards.
                $lockedWave = Wave::query()->withoutGlobalScopes()->whereKey($wave->id)->lockForUpdate()->firstOrFail();
                $locked = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $jobs)->orderBy('id')->lockForUpdate()->get();
                $ads = [];
                foreach ($locked as $job) {
                    $ads[$job->id] = $this->approvedAds($job);
                }
                $busy = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('client_ad_batch_items.job_id', $jobs)->whereNull('client_ad_batch_items.superseded_at')
                    ->join('client_ad_batches', 'client_ad_batches.id', '=', 'client_ad_batch_items.batch_id')->where('client_ad_batches.state', ClientAdBatch::SENT)->exists();
                if ($busy) {
                    throw new EditingRefused(EditingRefused::BATCH_JOB_IN_LIVE_BATCH, 'A creator\'s ads are already with the client in another batch.', 409);
                }
                if (self::nameTaken($wave->id, $cleanName)) {
                    throw new EditingRefused(EditingRefused::BATCH_NAME_TAKEN, 'Another batch of this wave has this name.', 409, ['field' => 'name']);
                }
                $now = Carbon::now();
                $batch = ClientAdBatch::query()->create([
                    'agency_id' => $agency->id, 'brand_id' => $brand->id, 'wave_id' => $wave->id, 'name' => $cleanName, 'state' => ClientAdBatch::SENT,
                    'downloads_enabled' => $downloads, 'note' => $cleanNote, 'sent_by_user_id' => $user->id, 'sent_at' => $now, 'send_count' => 1, 'revision' => 1,
                ]);
                $count = 0;
                foreach ($locked as $job) {
                    foreach ($ads[$job->id] as $ad) {
                        ClientAdBatchItem::query()->create([
                            'agency_id' => $agency->id, 'batch_id' => $batch->id, 'job_id' => $job->id, 'ad_id' => $ad->id,
                            'ad_version_id' => (int) $ad->current_version_id, 'send_number' => 1, 'client_label' => self::label($ad),
                        ]);
                        $count++;
                    }
                }
                Audit::log(
                    action: AuditAction::ClientAdBatchSent,
                    actor: $user,
                    subject: $batch,
                    metadata: ['batch_id' => $batch->id, 'wave_id' => $wave->id, 'item_count' => $count, 'job_count' => count($locked)],
                    agencyId: $agency->id,
                );
                // PL-8 Part 2 (plan §9, §10): the creators' cards In edits → Client review; the brand's people get the mail after commit.
                ClientAdBoard::sent($lockedWave, $locked, $batch, $user);
                $batchId = $batch->id;
                DB::afterCommit(static fn () => app(ClientAdNotifier::class)->batchSent($batchId, false));

                return $batch;
            });
        } catch (UniqueConstraintViolationException) {
            // Two sends of one name at once: the partial unique index decides; the loser hears what the check says.
            throw new EditingRefused(EditingRefused::BATCH_NAME_TAKEN, 'Another batch of this wave has this name.', 409, ['field' => 'name']);
        }

        return $this->read($batch);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function show(Agency $agency, User $user, string $batchUlid): array
    {
        EditingAccess::assertTeam($user);

        return $this->read($this->batch($agency, $batchUlid));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function setDownloads(Agency $agency, User $user, string $batchUlid, bool $enabled, int $revision): array
    {
        EditingAccess::assertManager($user);
        $found = $this->batch($agency, $batchUlid);

        $batch = DB::transaction(function () use ($found, $user, $enabled, $revision): ClientAdBatch {
            $b = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($b->revision !== $revision) {
                throw new EditingRefused(EditingRefused::STALE, 'This batch changed since you opened it. Reload and try again.', 409, ['revision' => $b->revision]);
            }
            if ($b->state === ClientAdBatch::WITHDRAWN) {
                throw new EditingRefused(EditingRefused::BATCH_WITHDRAWN, 'This batch was withdrawn.', 409);
            }
            if ($b->downloads_enabled !== $enabled) {
                $b->forceFill(['downloads_enabled' => $enabled, 'revision' => $b->revision + 1])->save();
                Audit::log(action: AuditAction::ClientAdBatchDownloadsChanged, actor: $user, subject: $b, metadata: ['batch_id' => $b->id, 'enabled' => $enabled], agencyId: $b->agency_id);
            }

            return $b;
        });

        return $this->read($batch);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function withdraw(Agency $agency, User $user, string $batchUlid): array
    {
        EditingAccess::assertManager($user);
        $found = $this->batch($agency, $batchUlid);

        $batch = DB::transaction(function () use ($found, $user): ClientAdBatch {
            $wave = Wave::query()->withoutGlobalScopes()->whereKey($found->wave_id)->lockForUpdate()->firstOrFail();   // PL-8 Part 2: the board rule
            $b = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($b->state === ClientAdBatch::WITHDRAWN) {
                throw new EditingRefused(EditingRefused::BATCH_WITHDRAWN, 'This batch was already withdrawn.', 409);
            }
            // Ruling R.5.9 (2026-12-10): a batch that has EVER had a Submit, in any sending, cannot be withdrawn, so ads the client
            // approved never leave the library through a withdraw. (Until then only the current sending's Submit was checked.)
            if (ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $b->id)->exists()) {
                throw new EditingRefused(EditingRefused::BATCH_SUBMITTED, 'The client already sent feedback on this batch. Answer it through a revision round.', 409);
            }
            $b->forceFill(['state' => ClientAdBatch::WITHDRAWN, 'withdrawn_by_user_id' => $user->id, 'withdrawn_at' => Carbon::now(), 'revision' => $b->revision + 1])->save();
            Audit::log(action: AuditAction::ClientAdBatchWithdrawn, actor: $user, subject: $b, metadata: ['batch_id' => $b->id, 'send_number' => $b->send_count], agencyId: $b->agency_id);
            ClientAdBoard::withdrawn($wave, $b, $user);

            return $b;
        });

        return $this->read($batch);
    }

    /**
     * PL-8 Part 2 (plan §3.5 step 5, §6): "Send again" (admin, manager). Locks: the wave, the batch FOR UPDATE (Submit takes the same
     * row, so either Submit wins and this proceeds, or this moved the sending and Submit hears `submit.stale`), then the jobs by id.
     * Refused while the brand has not submitted the current sending (`batch.awaiting_client`), when a job is not agency-approved
     * (`batch.job_not_approved`) and when no ad has a newer version than the one the client has (`batch.nothing_new`). A new item with
     * the next sending number for each ad with a newer version (or with no live item yet); the old item gets `superseded_at`; unchanged
     * items stay live as they are. The batch's `send_count` grows; cards back to Client review; one mail to the brand's people.
     *
     * @return array<string, mixed> the batch as {@see show()} reads it
     *
     * @throws EditingRefused
     */
    public function sendAgain(Agency $agency, User $user, string $batchUlid): array
    {
        EditingAccess::assertManager($user);
        $found = $this->batch($agency, $batchUlid);

        $batch = DB::transaction(function () use ($found, $user): ClientAdBatch {
            $wave = Wave::query()->withoutGlobalScopes()->whereKey($found->wave_id)->lockForUpdate()->firstOrFail();
            $b = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($b->state === ClientAdBatch::WITHDRAWN) {
                throw new EditingRefused(EditingRefused::BATCH_WITHDRAWN, 'This batch was withdrawn.', 409);
            }
            if (! ClientAdWall::submitted($b)) {
                throw new EditingRefused(EditingRefused::BATCH_AWAITING_CLIENT, 'The client has not sent feedback on the current sending yet.', 409);
            }
            $live = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $b->id)->whereNull('superseded_at')->get()->keyBy('ad_id');
            $jobIds = $live->pluck('job_id')->unique()->all();
            $locked = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $jobIds)->orderBy('id')->lockForUpdate()->get();
            $next = $b->send_count + 1;
            $now = Carbon::now();
            $made = 0;
            foreach ($locked as $job) {
                foreach ($this->approvedAds($job) as $ad) {
                    $old = $live->get($ad->id);
                    if ($old !== null && $old->ad_version_id === (int) $ad->current_version_id) {
                        continue;   // unchanged: stays live with its earlier sending and decision
                    }
                    $old?->forceFill(['superseded_at' => $now])->save();
                    ClientAdBatchItem::query()->create([
                        'agency_id' => $b->agency_id, 'batch_id' => $b->id, 'job_id' => $job->id, 'ad_id' => $ad->id,
                        'ad_version_id' => (int) $ad->current_version_id, 'send_number' => $next, 'client_label' => self::label($ad),
                    ]);
                    $made++;
                }
            }
            if ($made === 0) {
                throw new EditingRefused(EditingRefused::BATCH_NOTHING_NEW, 'No ad has a newer approved version than the one the client has.', 409);
            }
            // R.X.5 (tech-debt 191): the current sending's own time and sender; `sent_at` and `sent_by_user_id` keep the first one.
            $b->forceFill(['send_count' => $next, 'last_sent_at' => $now, 'last_sent_by_user_id' => $user->id, 'revision' => $b->revision + 1])->save();
            Audit::log(action: AuditAction::ClientAdBatchSentAgain, actor: $user, subject: $b, metadata: ['batch_id' => $b->id, 'send_number' => $next, 'item_count' => $made], agencyId: $b->agency_id);
            ClientAdBoard::sent($wave, $locked, $b, $user);
            $batchId = $b->id;
            DB::afterCommit(static fn () => app(ClientAdNotifier::class)->batchSent($batchId, true));

            return $b;
        });

        return $this->read($batch);
    }

    /** A person of the brand who can sign in: not removed and not erased (invited people count: their first sign-in activates them). */
    public static function brandHasPeople(Brand $brand): bool
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('status', '!=', ClientPerson::STATUS_REMOVED)
            ->whereNull('erased_at')->exists();
    }

    /** The neutral name shown to the client (never a file name, never the editor). */
    public static function label(EditingAd $ad): string
    {
        $code = $ad->code === null ? '' : trim((string) preg_replace('/[^\p{L}\p{N} ]/u', '', $ad->code));

        return mb_substr($code !== '' ? 'Hook '.$code : 'Ad '.$ad->position, 0, self::LABEL_MAX);
    }

    /**
     * The live ads of a job, each agency-approved with a version; otherwise `batch.job_not_approved`. Send and Send again call it with the
     * job locked; the preview (R.6.9) only reads.
     *
     * @return Collection<int, EditingAd>
     *
     * @throws EditingRefused
     */
    public function approvedAds(EditingJob $job): Collection
    {
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->get();
        $ready = $job->state === EditingJob::APPROVED && $ads->isNotEmpty()
            && $ads->every(static fn (EditingAd $a): bool => $a->state === EditingAd::APPROVED && $a->current_version_id !== null);
        if (! $ready) {
            throw new EditingRefused(EditingRefused::BATCH_JOB_NOT_APPROVED, 'Every ad of a creator must be approved before it goes to the client.', 409, ['job' => $job->ulid]);
        }

        return $ads;
    }

    private static function nameTaken(int $waveId, string $name): bool
    {
        return ClientAdBatch::query()->withoutGlobalScopes()->where('wave_id', $waveId)->where('state', ClientAdBatch::SENT)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists();
    }

    /** @throws EditingRefused */
    private static function text(string $value, int $max, string $field): string
    {
        $text = EditingAssignments::plain($value);
        if ($text === null || mb_strlen($text) > $max) {
            throw new EditingRefused(EditingRefused::INVALID, "The {$field} is 1 to {$max} characters.", 422, ['field' => $field]);
        }

        return $text;
    }

    /** @throws EditingRefused */
    private function wave(Agency $agency, string $ulid): Wave
    {
        return Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $ulid)->first() ?? throw EditingRefused::notFound();
    }

    /** @throws EditingRefused */
    private function batch(Agency $agency, string $ulid): ClientAdBatch
    {
        return ClientAdBatch::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $ulid)->first() ?? throw EditingRefused::notFound();
    }

    /**
     * @param  Collection<int, ClientAdBatch>  $batches
     * @return list<array<string, mixed>>
     */
    private function present(Collection $batches): array
    {
        $ids = $batches->pluck('id')->all();
        $live = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('batch_id', $ids)->whereNull('superseded_at')
            ->whereNotIn('ad_id', ClientAdWall::retiredAds())   // R.5.14: a retired ad's item does not count
            ->selectRaw('batch_id, count(*) as n, count(distinct job_id) as j')->groupBy('batch_id')->get()->keyBy('batch_id');
        $people = User::query()->whereIn('id', $batches->pluck('sent_by_user_id')->merge($batches->pluck('withdrawn_by_user_id'))->merge($batches->pluck('last_sent_by_user_id'))->filter()->unique()->all())
            ->get(['id', 'ulid', 'name'])->keyBy('id');
        $person = static function (?int $id) use ($people): ?array {
            $u = $id === null ? null : $people->get($id);

            return $u === null ? null : ['id' => $u->ulid, 'name' => $u->name];
        };

        $status = ClientAdBatchProgress::forAgency($batches);

        return array_values($batches->map(static fn (ClientAdBatch $b): array => [
            'id' => $b->ulid,
            'name' => $b->name,
            'state' => $b->state,
            'status' => $status[$b->id],   // R.6.5: the word that names the next action
            'downloads_enabled' => $b->downloads_enabled,
            'note' => $b->note,
            'send_count' => $b->send_count,
            'revision' => $b->revision,
            'sent_at' => $b->sent_at->toIso8601String(),
            'sent_by' => $person($b->sent_by_user_id),
            // R.X.5: the sending that is with the client now, once the batch was sent again; NULL on a first sending.
            'last_sent_at' => $b->last_sent_at?->toIso8601String(),
            'last_sent_by' => $person($b->last_sent_by_user_id),
            'withdrawn_at' => $b->withdrawn_at?->toIso8601String(),
            'withdrawn_by' => $person($b->withdrawn_by_user_id),
            'item_count' => (int) ($live->get($b->id)->n ?? 0),
            'job_count' => (int) ($live->get($b->id)->j ?? 0),
        ])->all());
    }

    /** @return array<string, mixed> */
    private function read(ClientAdBatch $batch): array
    {
        $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($batch->id)->firstOrFail();
        $items = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereNull('superseded_at')
            ->orderBy('job_id')->orderBy(ClientAdWall::place())->orderBy('id')->get();
        $ads = EditingAd::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_id')->all())->get()->keyBy('id');
        $versionIds = $items->pluck('ad_version_id')->merge($ads->pluck('current_version_id'))->filter()->unique()->all();
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $versionIds)
            ->get(['id', 'ulid', 'number', 'spec_hash', 'reported_duration_ms', 'reported_width', 'reported_height', 'container'])->keyBy('id');
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('job_id')->unique()->all())->get(['id', 'ulid', 'creator_id', 'state'])->keyBy('id');
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->pluck('display_name', 'id');
        $thumbs = AdThumbnailLinks::forVersions(array_values(array_map('intval', $items->pluck('ad_version_id')->all())));
        $words = ClientAdApprovals::decisions($items);
        $version = static function (?int $id) use ($versions): ?array {
            $v = $id === null ? null : $versions->get($id);

            return $v === null ? null : [
                'id' => $v->ulid, 'number' => $v->number, 'duration_ms' => $v->reported_duration_ms, 'width' => $v->reported_width,
                'height' => $v->reported_height, 'container' => $v->container,
            ];
        };

        // R.5.14: a retired ad's item stays in the agency's view (marked "Retired") but does not count for the batch being finished.
        $counting = $items->filter(static fn (ClientAdBatchItem $i): bool => $ads->get($i->ad_id)?->state !== EditingAd::RETIRED);

        return $this->present(collect([$batch]))[0] + [
            // PL-8 Part 2: a batch is closed when the brand approved every live item (plan §3.5 step 6); R.5.14: retired ones left out.
            'client_approved' => $counting->isNotEmpty() && $counting->every(static fn (ClientAdBatchItem $i): bool => ($words[$i->id] ?? null) === 'approved'),
            'items' => array_values($items->map(static function (ClientAdBatchItem $i) use ($ads, $jobs, $creators, $thumbs, $version, $versions, $words, $batch): array {
                $ad = $ads->get($i->ad_id);
                $job = $jobs->get($i->job_id);
                $sentHash = $versions->get($i->ad_version_id)?->spec_hash;

                return [
                    'id' => $i->ulid,
                    'label' => $i->client_label,
                    'send_number' => $i->send_number,
                    'job' => $job?->ulid,
                    'ad' => $ad?->ulid,
                    'creator' => ['name' => $job === null ? null : ($creators[$job->creator_id] ?? null)],
                    'sent_version' => $version($i->ad_version_id),
                    'current_version' => $version($ad?->current_version_id),
                    'newer_version' => $ad !== null && $ad->current_version_id !== null && $ad->current_version_id !== $i->ad_version_id,
                    'thumbnail_url' => $thumbs[$i->ad_version_id] ?? null,
                    'in_sending' => ClientAdWall::inSending($batch, $i),
                    'client_decision' => $words[$i->id] ?? null,
                    // R.5.14: the ad was retired (its hook left the script); the client no longer sees this item.
                    'retired' => $ad?->state === EditingAd::RETIRED,
                    // R.6.2: the agency may write internal comments for the editor on this version now (held until "Send to editor").
                    'internal_open' => ($words[$i->id] ?? null) === 'changes_requested' && $job !== null && $ad !== null
                        && ClientFeedbackWaiting::submissionId($job, $ad, $i->ad_version_id) !== null,
                    // R.5.13: the hook's words changed after this version was sent (its hook hash differs from the ad's now).
                    'hook_changed' => $ad !== null && $sentHash !== null && $ad->state !== EditingAd::RETIRED && $ad->spec_hash !== $sentHash,
                ];
            })->all()),
            'submissions' => ClientAdFeedback::submissions($batch, false),
        ];
    }
}
