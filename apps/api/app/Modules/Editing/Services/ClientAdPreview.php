<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PL-8 walk ruling R.6.9 (F9), plan §4.1: "Preview as client" for ads. READ ONLY: no row is written, no client session is made, nothing
 * is marked as seen. The payload is built by the portal's own builders ({@see ClientAdPortalReader::preview()}).
 *
 *  - a batch that was sent (admin, manager, staff): what the brand has now; a withdrawn batch shows the brand nothing, so it is refused;
 *  - the creators ticked in the Send dialog (admin, manager: the people who may send): what the brand WOULD get, from each ad's current
 *    version, under the same "every ad approved" rule as Send.
 *
 * `play` names, per card, the version the agency's own play route is asked for: the portal's payload carries no version id.
 */
final class ClientAdPreview
{
    public function __construct(private readonly ClientAdPortalReader $reader, private readonly ClientAdBatches $batches) {}

    /**
     * @return array{preview: array<string, mixed>, play: array<string, string>}
     *
     * @throws EditingRefused
     */
    public function ofBatch(Agency $agency, User $user, string $batchUlid): array
    {
        EditingAccess::assertTeam($user);
        $batch = ClientAdBatch::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $batchUlid)->first() ?? throw EditingRefused::notFound();
        if ($batch->state === ClientAdBatch::WITHDRAWN) {
            throw new EditingRefused(EditingRefused::BATCH_WITHDRAWN, 'This batch was withdrawn: the client no longer sees it.', 409);
        }

        return $this->present($batch, ClientAdWall::liveItems($batch));
    }

    /**
     * @param  list<string>  $jobUlids
     * @return array{preview: array<string, mixed>, play: array<string, string>}
     *
     * @throws EditingRefused
     */
    public function ofJobs(Agency $agency, User $user, string $waveUlid, array $jobUlids, string $name, ?string $note, bool $downloads): array
    {
        EditingAccess::assertManager($user);
        $wave = Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $waveUlid)->first() ?? throw EditingRefused::notFound();
        $ulids = array_values(array_unique($jobUlids));
        if ($ulids === []) {
            throw new EditingRefused(EditingRefused::BATCH_EMPTY, 'Pick at least one creator\'s ads.', 422, ['field' => 'jobs']);
        }
        $jobs = EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('wave_id', $wave->id)->whereIn('ulid', $ulids)->orderBy('id')->get();
        if ($jobs->count() !== count($ulids)) {
            throw EditingRefused::notFound();
        }
        $now = Carbon::now();
        // Never saved: ids 0 and below match no row, so no draft, comment or decision can be read for them.
        $batch = (new ClientAdBatch)->forceFill([
            'id' => 0, 'ulid' => 'preview', 'agency_id' => $agency->id, 'brand_id' => $wave->brand_id, 'wave_id' => $wave->id, 'name' => trim($name),
            'state' => ClientAdBatch::SENT, 'downloads_enabled' => $downloads, 'note' => $note === null || trim($note) === '' ? null : EditingAssignments::plain($note),
            'sent_at' => $now, 'send_count' => 1,
        ]);
        $items = [];
        foreach ($jobs as $job) {
            foreach ($this->batches->approvedAds($job) as $ad) {
                $n = count($items) + 1;
                $item = new ClientAdBatchItem([
                    'agency_id' => $agency->id, 'batch_id' => 0, 'job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => (int) $ad->current_version_id,
                    'send_number' => 1, 'client_label' => ClientAdBatches::label($ad),
                ]);
                $items[] = $item->forceFill(['id' => -$n, 'ulid' => "preview-{$n}", 'superseded_at' => null, 'created_at' => $now]);
            }
        }

        return $this->present($batch, collect($items));
    }

    /**
     * @param  Collection<int, ClientAdBatchItem>  $items
     * @return array{preview: array<string, mixed>, play: array<string, string>}
     */
    private function present(ClientAdBatch $batch, Collection $items): array
    {
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_version_id')->all())->pluck('ulid', 'id');
        $play = [];
        foreach ($items as $i) {
            $play[$i->ulid] = (string) ($versions[$i->ad_version_id] ?? '');
        }

        return ['preview' => $this->reader->preview($batch, $items), 'play' => $play];
    }
}
