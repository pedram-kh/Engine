<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Support\StagingRows;
use Database\Seeders\Support\WalkBytes;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-7.1 walk data, on top of the PL-6X.2 walk (which it runs first). Throwaway databases only: it refuses "catalyst" and
 * "catalyst_demo" and any environment but local and testing. Every editing state is made by the product's own calls (real requests
 * through the application kernel as the person who would make them, or the services the requests call).
 *
 * What the walk finds (agency A, brand Bolt Food, "Scripts Wave 1"):
 * - EDITORS: Edna and Eli in agency A, Erik in agency B (accounts used nowhere else, as an editor needs).
 * - A SECOND ADMIN in agency A, Ava (ruling 2026-12-08), so removing an admin can be walked; agency A then has two admins.
 * - JOBS: Filip's job is IN THE POOL; Hana's job was ASSIGNED to Edna by Max (manager); Dana's job was CLAIMED (started) by Eli and
 *   then her script changed under him ("Send update" with new words: the job says the script changed); Nora's two jobs are ON HOLD
 *   (a re-film was asked after her footage was approved, before anyone took the jobs).
 * - The wave's EDITING SPEC is saved (9:16 and 1:1, 15 to 30 seconds, subtitles, placement, end card, due 7 days before go-live).
 * - Bolt Food's EDITING KIT has two files (a logo and a music file, small synthetic files sent to the real store).
 * - Agency B has exactly one admin (Bea): the walk's "the last admin cannot be removed".
 *
 * FLAGS: the six PL-6X.2 walk flags plus `editing_enabled` and `member_removal_enabled` are ON when it is done (this database only).
 * The password is NOT in this file: `walk:seed-pl71 {password}` sets it for every walk account of both agencies for one run.
 * Undo with {@see Pl71WalkCleanupSeeder} (BEFORE the PL-6X.2 clean-up).
 */
final class Pl71WalkSeeder extends Seeder
{
    /** The three new walk people are on reserved example domains (RFC 2606 `.test`), so no mail can ever leave for them. */
    public const string EDNA = 'edna@pl71-walk.example.test';

    public const string ELI = 'eli@pl71-walk.example.test';

    public const string ERIK = 'erik@pl71-walk-b.example.test';

    public const array EDITORS = [self::EDNA, self::ELI, self::ERIK];

    /** Pedram's ruling of 2026-12-08: a second admin in agency A, so a removed ADMIN can be walked and tested like the other roles. */
    public const string AVA = 'ava@pl71-walk.example.test';

    /** Every account this seeder makes (passwords, the sign-in table and the clean-up go by this list). */
    public const array PEOPLE = [...self::EDITORS, self::AVA];

    /** Set by the command for one run; never stored. */
    public static ?string $password = null;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl71WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl71WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        Pl6x2WalkSeeder::$password = self::$password;
        try {
            $this->call(Pl6x2WalkSeeder::class);
        } finally {
            Pl6x2WalkSeeder::$password = null;
        }

        if (DB::table('editing_jobs')->exists()) {
            $this->say('PL-7.1 walk data is already there.');
            $this->flagsOn();
            $this->setPasswords();

            return;
        }
        $this->flagsOn();

        $agencyA = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $manager = User::query()->where('email', Pl32WalkSeeder::MANAGER_EMAIL)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agencyA->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agencyA->id)->where('name', 'Scripts Wave 1')->firstOrFail();

        $edna = $this->editor($agencyA, self::EDNA, 'Edna Editor');
        $eli = $this->editor($agencyA, self::ELI, 'Eli Editor');
        $this->editor($agencyB, self::ERIK, 'Erik Editor');
        if (! User::query()->where('email', self::AVA)->exists()) {
            StagingRows::user(self::AVA, 'Ava Admin', Hash::make(Str::random(40)), UserType::AgencyUser, $agencyA, AgencyRole::AgencyAdmin);
        }

        $base = "/api/v1/agencies/{$agencyA->ulid}/editing";

        // Filip (submitted in the PL-6.3 walk): every clip approved now → his job is made and waits in the pool.
        $filip = $this->who($wave, 'filip');
        $this->approveAll($wave, $admin, $filip);

        // Hana (approved in the PL-6.3 walk, before editing existed): her job is made the way an approval makes it; then Max assigns Edna.
        $hana = $this->who($wave, 'hana');
        DB::transaction(function () use ($hana, $admin): void {
            $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $hana['slot']->id)->lockForUpdate()->firstOrFail();
            $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->lockForUpdate()->firstOrFail();
            EditingJobs::follow($brief, $submission, EditingJobs::CAUSE_APPROVED, $admin);
        });
        $hanaJob = $this->job($hana);
        $this->request($manager, 'POST', "{$base}/jobs/{$hanaJob->ulid}/assign", ['editor' => $edna->ulid, 'revision' => $hanaJob->revision]);

        // Dana (a brief update after clips in the PL-6.3 walk): clips approved → job; Eli claims it; then her script changes under him.
        $dana = $this->who($wave, 'dana');
        $this->approveAll($wave, $admin, $dana);
        $this->request($eli, 'POST', "{$base}/jobs/{$this->job($dana)->ulid}/claim");
        $this->newApprovedVersion($brand, $wave, $admin, $dana['slot']);
        app(HandoffSendService::class)->update($brand, $wave, $agencyA, $admin, $dana['slot']->ulid);
        $this->flagsOn();

        // Nora (two approved scripts, not submitted in the PL-6.3 walk): submitted, approved (two jobs), then a re-film asked → on hold.
        $nora = $this->who($wave, 'nora');
        app(FootageSubmitService::class)->submit($nora['creator'], $nora['user'], $nora['assignment'], true);
        $this->flagsOn();
        $this->approveAll($wave, $admin, $nora);
        $first = $this->clips($wave, $nora, 'approved')[0];
        app(FootageReviewService::class)->refilm($wave, $admin, $nora['slot']->ulid, $first['clip']['id'], 'One more take of the first hook, please, with the bag in frame.');
        $this->flagsOn();

        // The wave's editing spec, saved by the admin.
        $spec = $this->request($admin, 'GET', "{$base}/waves/{$wave->ulid}/settings");
        $this->request($admin, 'PUT', "{$base}/waves/{$wave->ulid}/settings", [
            'aspect_ratios' => ['9:16', '1:1'], 'min_seconds' => 15, 'max_seconds' => 30, 'subtitles' => 'Burned in, white with a dark outline',
            'placement' => 'Lower third, clear of the logo', 'end_card' => 'Bolt Food logo, 2 seconds', 'edits_due_days_before_go_live' => 7,
            'revision' => (int) ($spec['data']['revision'] ?? 0),
        ]);

        // Bolt Food's editing kit: two small files through the kit's own upload calls and the real store.
        $this->kitFile($admin, $base, $brand, 'bolt-food-logo.svg', 'logo', '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40"><rect width="120" height="40" fill="#e8562a"/><text x="10" y="26" fill="#fff" font-family="sans-serif">Bolt Food</text></svg>', 'image/svg+xml');
        $this->kitFile($admin, $base, $brand, 'bolt-food-sting.wav', 'music', WalkBytes::wav(), 'audio/wav');

        $this->setPasswords();
        $admins = DB::table('agency_users')->where('agency_id', $agencyB->id)->where('role', AgencyRole::AgencyAdmin->value)->whereNotNull('accepted_at')->whereNull('deleted_at')->count();
        $this->say("PL-7.1 walk data: editors Edna and Eli (agency A) and Erik (agency B); Filip in the pool; Hana assigned to Edna; Dana claimed by Eli, script changed; Nora on hold (two jobs); spec saved; kit with two files. Agency B admins: {$admins}.");
    }

    private function editor(Agency $agency, string $email, string $name): User
    {
        $existing = User::query()->where('email', $email)->first();

        return $existing ?? StagingRows::user($email, $name, Hash::make(Str::random(40)), UserType::AgencyUser, $agency, AgencyRole::AgencyEditor);
    }

    /** @return array{user: User, creator: Creator, slot: WaveCreator, assignment: string} */
    private function who(Wave $wave, string $local): array
    {
        $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
        $creator = Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $wave->campaign_id)->where('creator_id', $creator->id)->firstOrFail();

        return ['user' => $user, 'creator' => $creator, 'slot' => $slot, 'assignment' => (string) $assignment->ulid];
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function job(array $c): EditingJob
    {
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $c['slot']->id)->firstOrFail();

        return EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->orderBy('id')->firstOrFail();
    }

    /** @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c */
    private function approveAll(Wave $wave, User $admin, array $c): void
    {
        foreach ($this->clips($wave, $c, 'uploaded') as $file) {
            app(FootageReviewService::class)->approve($wave, $admin, $c['slot']->ulid, $file['clip']['id']);
            $this->flagsOn();
        }
        // Staging walk, part 4: the new jobs are held; the admin releases them to the pool, as "Release all" does.
        $brief = HandoffBrief::query()->withoutGlobalScopes()->where('wave_creator_id', $c['slot']->id)->firstOrFail();
        $jobs = EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->pluck('ulid')->all();
        $agency = Agency::query()->withoutGlobalScopes()->findOrFail($wave->agency_id);
        $this->request($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/editing/waves/{$wave->ulid}/release", ['jobs' => $jobs]);
    }

    /**
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c
     * @return list<array<string, mixed>>
     */
    private function clips(Wave $wave, array $c, string $state): array
    {
        $files = [];
        foreach (app(FootageReviewService::class)->view($wave, $c['slot']->ulid)['slots'] as $block) {
            foreach (['video', 'voice'] as $lane) {
                if (($block[$lane]['clip'] ?? null) !== null && $block[$lane]['state'] === $state) {
                    $files[] = $block[$lane];
                }
            }
        }

        return $files;
    }

    private function newApprovedVersion(Brand $brand, Wave $wave, User $admin, WaveCreator $slot): void
    {
        $script = WaveScript::withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
            app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => [
                'en' => 'Lunch for the whole floor, ready in six minutes', 'sk' => 'Obed pre celé poschodie, za šesť minút', 'hu' => 'Ebéd az egész emeletnek (walk 7.1)',
            ]]], (int) $hook->revision);
        }
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
    }

    private function kitFile(User $admin, string $base, Brand $brand, string $name, string $kind, string $bytes, string $mime): void
    {
        $start = $this->request($admin, 'POST', "{$base}/brands/{$brand->ulid}/kit/uploads", ['filename' => $name, 'size' => strlen($bytes), 'mime' => $mime, 'kind' => $kind]);
        $upload = (string) $start['data']['upload'];
        $partBytes = (int) $start['data']['part_bytes'];
        $parts = $this->request($admin, 'POST', "{$base}/kit/uploads/{$upload}/parts", ['parts' => range(1, (int) $start['data']['part_count'])]);
        foreach ($parts['data']['parts'] as $part) {
            $r = Http::withBody(substr($bytes, ((int) $part['number'] - 1) * $partBytes, (int) $part['bytes']), 'application/octet-stream')->put((string) $part['url']);
            if (! $r->successful()) {
                throw new RuntimeException('Pl71WalkSeeder: the store refused a kit part ('.$r->status().'). Is the store running?');
            }
        }
        $this->request($admin, 'POST', "{$base}/kit/uploads/{$upload}/complete");
    }

    /**
     * One real request through the application kernel, as the given user.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(User $user, string $method, string $uri, array $payload = []): array
    {
        $this->flagsOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $payload === [] ? null : (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl71WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagsOn();
        $body = json_decode((string) $response->getContent(), true);

        return is_array($body) ? $body : [];
    }

    private function flagsOn(): void
    {
        Feature::flushCache();
        foreach ([...Pl6x2WalkSeeder::FLAGS, EditingEnabled::NAME, MemberRemovalEnabled::NAME] as $flag) {
            Feature::activate($flag);
        }
    }

    private function setPasswords(): void
    {
        if (self::$password === null || self::$password === '') {
            return;
        }
        DB::table('users')->where(static fn ($q) => $q->where('email', 'like', '%'.Pl32WalkSeeder::DOMAIN)->orWhere('email', 'like', '%'.Pl32WalkSeeder::DOMAIN_B)->orWhereIn('email', self::PEOPLE))
            ->update(['password' => Hash::make(self::$password)]);
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
