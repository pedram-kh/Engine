<?php

declare(strict_types=1);

namespace Database\Seeders\Guide;

use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Agencies\Services\MemberRemoval;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl73WalkSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 08 of the picture guide, "Editing": the seeder's steps
 * - "pool": Ada approves every clip of Mira's footage, so her editing job is made, ready and with no editor yet (08-04, 08-05, 08-07).
 *   Fred Former, a staff member of the agency, is there too: the platform admin's remove box is opened on him and cancelled (08-20).
 *   Ada and Pat turn on two-step sign-in: Team asks it of anyone who opens it (08-01), the admin app of every platform admin (08-20,
 *   10-12, 10-13).
 *   (The step "job", in GuideWalkSeeder, then gives the job to Edna, who asks a question that Ada answers: the pilot 08-08.)
 * - "review": Edna uploads the three ads and sends them to the agency; Ada has not looked yet (08-11, 08-12). Pat, the platform
 *   admin, removes Fred from the agency, so Fred is a former member with no workspace (08-19). Ada sends the editor's invitation she
 *   typed in 08-01 to Eli, a new address (08-02 is the page of its link).
 * - "revision": Ada asks for a change on one ad, Hook B, with a note, so a round opens for Edna (08-13, 08-14). Hook A and Hook C
 *   are not decided yet.
 * - "delivered": Edna uploads a second version of Hook B and resubmits; then Ada approves every ad: the job is approved and its ads
 *   are ready for the client, nothing is sent (08-15, 08-16; stage 09's 09-01 to 09-03). The step "batch" (GuideWalkSeeder) sends
 *   them to Oatvane.
 *
 * In a file of its own so that the helper of stage 08 edits only this file while the helpers of stages 09 and 10 edit theirs
 * (Pedram's ruling of 2026-12-16). Used by Database\Seeders\GuideWalkSeeder, whose properties and private helpers it uses. A
 * private helper added here starts with `s08`. stepPool() is the first line of the former step "job"; stepReview() and stepDelivered()
 * are the first lines of the former step "batch" (2026-12-16, batch C). Every action is the product's own call (the removal of Fred:
 * the product's own MemberRemoval service, which the admin app's Remove calls).
 */
trait GuideStage08
{
    /** The former member of 08-19 (and the member of 08-20's remove box). Invented. */
    public const string S08_FRED = 'fred@guide.example.test';

    /** Ada's note on Hook B at the step "revision": the answer she gave Edna in the job's questions (08-08), not yet in the ad. */
    public const string S08_CHANGES_NOTE = 'The price is only spoken at the end. Put it on screen as well, for the last two seconds, as we agreed in the questions.';

    /** The editor Ada invites (08-01, 08-02): a new address, as an editor's must be. Invented. */
    public const string S08_ELI = 'eli@guide.example.test';

    /** Why Pat removes Fred (the admin app asks for a reason; it stays in the audit log only). Invented. */
    private const string S08_FRED_REASON = 'Fred left the agency at the end of November.';

    private function stepPool(): void
    {
        // Mira read her brief, filmed and submitted her footage at the step "footage" (stage 07, Guide\GuideStage07).
        $this->p73->approveClips($this->theWave(), $this->admin, $this->mira());
        // A staff member who will leave (08-19, 08-20). Made the way world() makes Ada's team.
        if (! User::query()->where('email', self::S08_FRED)->exists()) {
            User::factory()->agencyStaff($this->agency)->create(['email' => self::S08_FRED, 'name' => 'Fred Former', 'password' => Hash::make(Str::random(40))]);
        }
        $this->s08TwoStep($this->admin);
        $this->s08TwoStep(User::query()->where('email', self::PAT)->firstOrFail());
    }

    /**
     * Two-step sign-in on for `$user`, as the product's own test helper makes an enrolled admin
     * (App\TestHelpers\Http\Controllers\CreateAdminUserController, `enrolled`, copied: R5): a fresh secret from TwoFactorService,
     * confirmed now, its one placeholder recovery code. The secret is never read or written down; the run gets each sign-in's code from
     * the product's test-only route `POST /api/v1/_test/totp` (make.sh gives the guide's API a test-helper token of its own).
     */
    private function s08TwoStep(User $user): void
    {
        if ($user->two_factor_confirmed_at !== null) {
            return;
        }
        $user->forceFill([
            'two_factor_secret' => app(TwoFactorService::class)->generateSecret(),
            'two_factor_recovery_codes' => ['$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345'],
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    private function stepReview(): void
    {
        $job = $this->p73->job($this->mira());
        // Ada gave Edna the job at the step "job", so it is hers already: "Start" (claim) is only for a job taken from the open pool.
        // The pictures 08-09 and 08-10 upload ads in the page itself (the step "job"): an ad that has a version already keeps it.
        $uploaded = $this->s08Uploaded($job);
        foreach ($this->p73->adIds($this->edna, $this->base, $job) as $adId) {
            if (! ($uploaded[$adId] ?? false)) {
                $this->p73->upload($this->edna, $this->base, $adId, Pl73WalkSeeder::V1, 18_000);
            }
        }
        $this->p73->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/submit");

        // Pat removes Fred from the agency (the box of 08-20, confirmed): his membership ends and he is told by e-mail.
        $fred = User::query()->where('email', self::S08_FRED)->firstOrFail();
        $pat = User::query()->where('email', self::PAT)->firstOrFail();
        app(MemberRemoval::class)->remove($this->agency, $pat, $fred, self::S08_FRED_REASON);

        // Ada sends Eli the editor's invitation (the window of 08-01, sent), by the product's own call: Eli is e-mailed the link.
        if (! AgencyUserInvitation::query()->where('agency_id', $this->agency->id)->where('email', self::S08_ELI)->exists()) {
            $this->request($this->admin, 'POST', "/api/v1/agencies/{$this->agency->ulid}/invitations", ['email' => self::S08_ELI, 'role' => 'agency_editor']);
        }
    }

    private function stepRevision(): void
    {
        $job = $this->p73->job($this->mira());
        // Hook B (the second ad): Ada asks for a change with a note; Hook A and Hook C wait, not decided. The change opens the job's
        // round for Edna (EditingReview: the job reads "Changes requested", Edna gets a bell and one e-mail).
        $ads = $this->p73->current($this->edna, $this->base, $job);
        $this->p73->decide($this->admin, $this->base, $ads[1], 'changes', self::S08_CHANGES_NOTE);
    }

    private function stepDelivered(): void
    {
        $job = $this->p73->job($this->mira());
        // Edna uploads the second version of the ad sent back (20 s, the price on screen) and resubmits the job.
        $page = $this->p73->request($this->edna, 'GET', "{$this->base}/jobs/{$job->ulid}/ads");
        foreach ((array) ($page['data']['ads'] ?? []) as $ad) {
            if (($ad['state'] ?? null) === EditingAd::CHANGES_REQUESTED) {
                $this->p73->upload($this->edna, $this->base, (string) $ad['id'], Pl73WalkSeeder::V2, 20_000);
            }
        }
        $this->p73->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/resubmit");
        // Ada approves every ad (Hook B in its new version): the job is approved. Nothing is sent to Oatvane here.
        foreach ($this->p73->current($this->edna, $this->base, $job) as $ad) {
            $this->p73->decide($this->admin, $this->base, $ad, 'approve');
        }
    }

    /**
     * Whether each ad of the job has a version already, by the ad's id.
     *
     * @return array<string, bool>
     */
    private function s08Uploaded(EditingJob $job): array
    {
        $page = $this->p73->request($this->edna, 'GET', "{$this->base}/jobs/{$job->ulid}/ads");
        $out = [];
        foreach ((array) ($page['data']['ads'] ?? []) as $ad) {
            $out[(string) $ad['id']] = ($ad['current_version'] ?? null) !== null;
        }

        return $out;
    }

    /**
     * Whether the example has reached the step "pool": Mira's editing job exists (it is made when her footage is approved).
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedPool(array $ids): bool
    {
        return $ids['job'] !== null;
    }

    /**
     * Whether the example has reached the step "review": Edna has sent the job's ads to the agency (or later).
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedReview(array $ids): bool
    {
        return $ids['job'] !== null && EditingJob::query()->withoutGlobalScopes()->where('ulid', $ids['job'])
            ->whereIn('state', [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED, EditingJob::APPROVED])->exists();
    }

    /**
     * Whether the example has reached the step "revision": the agency has asked for a change on an ad of the job, so a round of
     * changes was opened by the agency (open, or resubmitted later).
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedRevision(array $ids): bool
    {
        if ($ids['job'] === null) {
            return false;
        }
        $job = EditingJob::query()->withoutGlobalScopes()->where('ulid', $ids['job'])->value('id');

        return $job !== null && EditingRound::query()->withoutGlobalScopes()->where('job_id', $job)
            ->where('reason', EditingRound::REASON_CHANGES)->where('opened_by_kind', EditingRound::BY_AGENCY)->exists();
    }

    /**
     * Whether the example has reached the step "delivered": the agency has approved the job.
     *
     * @param  array<string, string|null>  $ids
     */
    private static function reachedDelivered(array $ids): bool
    {
        return $ids['job'] !== null && EditingJob::query()->withoutGlobalScopes()->where('ulid', $ids['job'])->where('state', EditingJob::APPROVED)->exists();
    }

    /**
     * The ids stage 08's pictures need beyond GuideWalkSeeder::ids(), by name (null where the example has not got there): Fred's
     * account (the row of 08-20's members card).
     *
     * @return array<string, string|null>
     */
    private static function ids08(?Wave $wave, ?WaveCreator $slot): array
    {
        $fred = User::query()->where('email', self::S08_FRED)->value('ulid');

        return ['fred' => is_string($fred) ? $fred : null];
    }
}
