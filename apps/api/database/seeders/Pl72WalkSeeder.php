<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageReviewService;
use App\Modules\Strategy\Footage\FootageSubmitService;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptHook;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ScriptHookService;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Models\Wave;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-7.2 walk data, on top of the PL-7.1 walk (which it runs first). Throwaway databases only: it refuses "catalyst" and
 * "catalyst_demo" and any environment but local and testing. Every state is made by the product's own calls: real requests through
 * the application kernel as the person who would make them (the uploads go to the real store through the links the API gives), or
 * the services those requests call. The people are the PL-7.1 walk's: two admins in agency A (the walk admin and Ava), Max the
 * manager, and the editors Edna and Eli.
 *
 * What the walk finds (agency A, Bolt Food, "Scripts Wave 1"; every job has three ads, one per hook):
 * - HANA's job (Edna): NO UPLOAD yet.
 * - DANA's job (Eli): V1 on ONE OF THREE ads (ad 1); then her hook A's words changed and "Send update" went out, so ad 1 is marked
 *   "hook changed" (the version stays).
 * - FILIP's job (claimed by Edna from the pool): V1 on EVERY ad, NOT SUBMITTED; ad 1 has TWO VERSIONS (V1, V2). Ad 1 and ad 3 are the
 *   portrait 18-second file, which MATCHES the wave's spec (9:16, 15 to 30 s); ad 2 is the landscape 8-second file, OUTSIDE it on both
 *   counts. Ad 3 has no thumbnail (the placeholder); every other version has one.
 * - EMIL's job (his footage submitted and approved here, then claimed by Eli): V1 on every ad and SUBMITTED ("In review").
 *
 * The videos are small real MP4 files in `walk-media/` (see its README). FLAGS: the PL-7.1 walk's flags stay ON (this database only).
 * The password is NOT in this file: `walk:seed-pl72 {password}` sets it for one run. Undo with {@see Pl72WalkCleanupSeeder}.
 */
final class Pl72WalkSeeder extends Seeder
{
    public const string MATCHES = 'pl72-ad-portrait-18s.mp4';

    public const string OUTSIDE = 'pl72-ad-landscape-8s.mp4';

    /** Set by the command for one run; never stored. */
    public static ?string $password = null;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl72WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl72WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        Pl71WalkSeeder::$password = self::$password;
        try {
            $this->call(Pl71WalkSeeder::class);
        } finally {
            Pl71WalkSeeder::$password = null;
        }
        $this->flagsOn();
        if (DB::table('editing_ad_versions')->exists()) {
            $this->say('PL-7.2 walk data is already there.');

            return;
        }

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $edna = User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail();
        $eli = User::query()->where('email', Pl71WalkSeeder::ELI)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $base = "/api/v1/agencies/{$agency->ulid}/editing";

        // Dana (Eli): V1 on ad 1 only; then hook A's words change and "Send update" goes out → ad 1 is marked "hook changed".
        $dana = $this->who($wave, 'dana');
        $danaAds = $this->ads($eli, $base, $this->job($dana));
        $this->upload($eli, $base, $danaAds[0], self::MATCHES, 180, 320, 18_000, true);
        $this->changeFirstHook($brand, $wave, $admin, $dana['slot']);
        app(HandoffSendService::class)->update($brand, $wave, $agency, $admin, $dana['slot']->ulid);
        $this->flagsOn();
        // Eli opens the page again: the ads are brought in line with the new script on read, which marks ad 1.
        $this->ads($eli, $base, $this->job($dana));

        // Filip (in the pool): Edna claims it; V1 on every ad (one outside the spec), V2 on ad 1; not submitted.
        $filip = $this->job($this->who($wave, 'filip'));
        $this->request($edna, 'POST', "{$base}/jobs/{$filip->ulid}/claim");
        $filipAds = $this->ads($edna, $base, $filip);
        $this->upload($edna, $base, $filipAds[0], self::MATCHES, 180, 320, 18_000, true);
        $this->upload($edna, $base, $filipAds[1], self::OUTSIDE, 320, 180, 8_000, true);
        $this->upload($edna, $base, $filipAds[2], self::MATCHES, 180, 320, 18_000, false);
        $this->upload($edna, $base, $filipAds[0], self::MATCHES, 180, 320, 18_000, true);

        // Emil (clips uploaded in an earlier walk, not sent): he sends them, the admin approves them → a job; Eli claims it, uploads
        // V1 on every ad and submits.
        $emil = $this->who($wave, 'emil');
        $this->fillFootage($emil);
        app(FootageSubmitService::class)->submit($emil['creator'], $emil['user'], $emil['assignment'], true);
        $this->flagsOn();
        foreach ($this->clips($wave, $emil, 'uploaded') as $file) {
            app(FootageReviewService::class)->approve($wave, $admin, $emil['slot']->ulid, $file['clip']['id']);
            $this->flagsOn();
        }
        $emilJob = $this->job($emil);
        // Staging walk, part 4: the new job is held; the admin releases it to the pool.
        $this->request($admin, 'POST', "{$base}/jobs/{$emilJob->ulid}/release", ['revision' => $emilJob->revision]);
        $this->request($eli, 'POST', "{$base}/jobs/{$emilJob->ulid}/claim");
        foreach ($this->ads($eli, $base, $emilJob) as $adId) {
            $this->upload($eli, $base, $adId, self::MATCHES, 180, 320, 18_000, true);
        }
        $this->request($eli, 'POST', "{$base}/jobs/{$emilJob->ulid}/submit");

        $this->say('PL-7.2 walk data: Hana (Edna) no upload; Dana (Eli) V1 on 1 of 3, hook A changed; Filip (Edna) V1 on every ad, V2 on ad 1, ad 2 outside the spec, not submitted; Emil (Eli) submitted.');
    }

    /** @return list<string> the job's ads, in order (opening the ads page makes them) */
    private function ads(User $editor, string $base, EditingJob $job): array
    {
        $page = $this->request($editor, 'GET', "{$base}/jobs/{$job->ulid}/ads");
        $ads = array_values(array_map(static fn (array $a): string => (string) $a['id'], (array) ($page['data']['ads'] ?? [])));
        if (count($ads) !== 3) {
            throw new RuntimeException('Pl72WalkSeeder: expected three ads on job '.$job->ulid.', found '.count($ads).'.');
        }

        return $ads;
    }

    /** One version of an ad, the way the browser sends it: start, the parts straight to the store, complete; then its thumbnail. */
    private function upload(User $editor, string $base, string $adId, string $file, int $width, int $height, int $ms, bool $thumbnail): void
    {
        $bytes = (string) file_get_contents(__DIR__.'/walk-media/'.$file);
        $start = $this->request($editor, 'POST', "{$base}/ads/{$adId}/uploads", ['size' => strlen($bytes), 'filename' => $file, 'mime' => 'video/mp4', 'last_modified' => null]);
        $upload = (string) $start['data']['upload'];
        $partBytes = (int) $start['data']['part_bytes'];
        $parts = $this->request($editor, 'POST', "{$base}/ad-uploads/{$upload}/parts", ['parts' => range(1, (int) $start['data']['part_count'])]);
        foreach ($parts['data']['parts'] as $part) {
            $r = Http::withBody(substr($bytes, ((int) $part['number'] - 1) * $partBytes, (int) $part['bytes']), 'application/octet-stream')->put((string) $part['url']);
            if (! $r->successful()) {
                throw new RuntimeException('Pl72WalkSeeder: the store refused a part ('.$r->status().'). Is the store running?');
            }
        }
        $done = $this->request($editor, 'POST', "{$base}/ad-uploads/{$upload}/complete", ['reported_width' => $width, 'reported_height' => $height, 'reported_duration_ms' => $ms]);
        if (! $thumbnail) {
            return;
        }
        $version = (string) $done['data']['id'];
        $jpeg = $this->jpeg($width, $height);
        $t = $this->request($editor, 'POST', "{$base}/versions/{$version}/thumbnail", ['size' => strlen($jpeg)]);
        $r = Http::withBody($jpeg, 'image/jpeg')->put((string) $t['data']['url']);
        if (! $r->successful()) {
            throw new RuntimeException('Pl72WalkSeeder: the store refused a thumbnail ('.$r->status().').');
        }
        $this->request($editor, 'POST', "{$base}/versions/{$version}/thumbnail/complete");
    }

    /** A real JPEG the size of the video's picture (a coloured card with a band), as the browser would capture it. */
    private function jpeg(int $width, int $height): string
    {
        $img = imagecreatetruecolor(max(1, $width), max(1, $height));
        if ($img === false) {
            throw new RuntimeException('Pl72WalkSeeder: GD could not make a picture.');
        }
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 62, 207, 158));
        imagefilledrectangle($img, 0, intdiv($height, 3), $width, intdiv($height, 2), (int) imagecolorallocate($img, 139, 108, 255));
        ob_start();
        imagejpeg($img, null, 80);

        return (string) ob_get_clean();
    }

    /** Hook A's words change and the client approves the new version (the step before "Send update"). */
    private function changeFirstHook(Brand $brand, Wave $wave, User $admin, WaveCreator $slot): void
    {
        $script = WaveScript::withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $hook = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->firstOrFail();
        app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => [
            'en' => 'Six minutes from order to desk (walk 7.2)', 'sk' => 'Šesť minút od objednávky po stôl', 'hu' => 'Hat perc a rendeléstől az asztalig (walk 7.2)',
        ]]], (int) $hook->revision);
        $version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
        app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (walk data).'));
        $this->flagsOn();
    }

    /**
     * The creator's empty required slots, each given a small walk clip by the same calls the creator's app makes (as the PL-6.3 walk).
     *
     * @param  array{user: User, creator: Creator, slot: WaveCreator, assignment: string}  $c
     */
    private function fillFootage(array $c): void
    {
        $svc = app(FootageCreatorService::class);
        $files = ['pl63-clip-a.mp4', 'pl63-clip-b.mp4', 'pl63-clip-c.mov'];
        foreach ($svc->view($c['creator'], $c['assignment'])['slots'] as $i => $slot) {
            if ($slot['required'] !== true || $slot['state'] !== 'empty') {
                continue;
            }
            $file = $files[$i % 3];
            $path = __DIR__.'/walk-media/'.$file;
            $bytes = (string) file_get_contents($path);
            $mime = str_ends_with($file, '.mov') ? 'video/quicktime' : 'video/mp4';
            $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $slot['id'], ['size' => strlen($bytes), 'filename' => $file, 'mime' => $mime, 'last_modified' => (int) filemtime($path) * 1000]);
            foreach ($svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'] as $part) {
                $r = Http::withBody(substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']), 'application/octet-stream')->put($part['url']);
                if (! $r->successful()) {
                    throw new RuntimeException('Pl72WalkSeeder: the store refused a clip part ('.$r->status().').');
                }
            }
            $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
            $this->flagsOn();
        }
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
            throw new RuntimeException("Pl72WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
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

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
