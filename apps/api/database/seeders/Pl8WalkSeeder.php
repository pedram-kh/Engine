<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\ClientAdConversation;
use App\Modules\Editing\Services\ClientAdDrafts;
use App\Modules\Editing\Services\ClientAdSubmit;
use App\Modules\Editing\Services\ClientAdWall;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Handoff\HandoffSendService;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-8 walk data, on top of the PL-7.3 walk (which it runs first). Throwaway databases only: it refuses "catalyst" and "catalyst_demo"
 * and any environment but local and testing. It switches client ad review on in THIS database only, then the walk admin sends
 * "Review Wave 2" (Wanda's fully approved ads, real videos in the object store) to Bolt Food's portal as a client batch, through the
 * product's own request, with downloads on and a note (walk state j).
 *
 * With `walk:seed-pl8 --walk-states` (Pedram's walk; never the browser specs, whose worlds stay as they are) it also builds the walk
 * states a to h, each on its own wave of Bolt Food with its own creator and its own batch, so one walk step cannot spoil the next, and
 * k, a wave with two approved creators that are in no batch; then the Progress view's waves l to r ({@see Pl8xWalkWaves}). Every
 * step is the product's own: the agency's requests through the application kernel as the walk admin or Edna; the brand's steps through
 * the services the portal's controller calls (ClientAdWall, ClientAdDrafts, ClientAdConversation, ClientAdSubmit) as Anna or Ben, the
 * same calls the portal makes once its sign-in has found the person. No row is written directly.
 */
final class Pl8WalkSeeder extends Seeder
{
    use Pl8xWalkWaves;

    public const string BATCH = 'Review Wave 2 · first look';

    public const string ANNA = 'anna@client.example.test';

    public const string BEN = 'ben@client.example.test';

    public static ?string $password = null;

    /** The agency browser spec sends the batch itself: the world is built without it (`walk:seed-pl8 --without-batch`). */
    public static bool $withoutBatch = false;

    /** Pedram's walk: the states a to h and k, and the Progress view's waves l to r, as well (`walk:seed-pl8 --walk-states`). */
    public static bool $walkStates = false;

    /** The Progress browser spec: "Progress Wave", in the agency's first review (`walk:seed-pl8 --without-batch --progress-wave`). */
    public static bool $progressWave = false;

    private Pl73WalkSeeder $p73;

    private Agency $agency;

    private Brand $brand;

    private User $admin;

    private User $edna;

    private string $base;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl8WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl8WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        Pl73WalkSeeder::$password = self::$password;
        try {
            $this->call(Pl73WalkSeeder::class);
        } finally {
            Pl73WalkSeeder::$password = null;
        }
        $this->flagOn();
        $this->p73 = new Pl73WalkSeeder;
        $this->agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $this->brand = Brand::query()->where('agency_id', $this->agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $this->admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $this->edna = User::query()->where('email', Pl71WalkSeeder::EDNA)->firstOrFail();
        $this->base = "/api/v1/agencies/{$this->agency->ulid}/editing";
        if (self::$withoutBatch) {
            if (self::$progressWave) {
                $this->progressStart();
            }
            $this->say('PL-8 walk data without a batch: the agency sends it.');

            return;
        }
        if (DB::table('client_ad_batches')->exists()) {
            $this->say('PL-8 walk data is already there.');

            return;
        }
        $wave = Wave::query()->where('agency_id', $this->agency->id)->where('name', Pl73WalkSeeder::WAVE_2)->firstOrFail();
        $job = (string) DB::table('editing_jobs')
            ->join('handoff_briefs', 'handoff_briefs.id', '=', 'editing_jobs.brief_id')
            ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
            ->where('wave_creators.wave_id', $wave->id)
            ->where('editing_jobs.state', 'approved')
            ->orderBy('editing_jobs.id')
            ->value('editing_jobs.ulid');
        if ($job === '') {
            throw new RuntimeException('Pl8WalkSeeder: no approved job in "'.Pl73WalkSeeder::WAVE_2.'".');
        }

        // j. Sent, nobody has looked yet (hook A carries on-screen words, R.5.22).
        $this->send($wave, $job, self::BATCH, true, 'Here are Wanda\'s first ads for Slovakia. Tell us what you think of the hooks.');
        $this->say('PL-8 walk data: "'.self::BATCH.'" sent to Bolt Food\'s portal (downloads on). Client ad review is on in this database only.');

        if (self::$walkStates) {
            $this->states();
            $this->progressStates();
        }
    }

    /** The walk states a to h (see WALK.txt in the walk folder), then the PL-7.3 re-check extra (i). */
    private function states(): void
    {
        $anna = $this->person(self::ANNA);
        $ben = $this->person(self::BEN);

        // a. Ben has started: a draft decision and a draft comment, "Not sent yet". Nobody has submitted.
        $a = $this->world('Walk a · a colleague\'s draft', 'alma', 'Alma Draft');
        $batchA = $this->send($a['wave'], $a['job']->ulid, 'a · Ben left a draft', true, null);
        $itemsA = $this->items($batchA);
        $this->decide($ben, $itemsA[0], 'changes_requested', 'The opening is too slow for us.');
        $this->clientComment($ben, $itemsA[0], 3_000, 'Can the logo come in earlier?', null);

        // b. Submitted by Anna: changes on ad 1 with a note, ads 2 and 3 approved; comments, one with a drawing, one with a reply from the
        // agency. Waiting for "Send to editor".
        $b = $this->world('Walk b · submitted', 'bela', 'Bela Submitted');
        $batchB = $this->send($b['wave'], $b['job']->ulid, 'b · submitted, waiting for Send to editor', true, null);
        $this->submitted($anna, $batchB, true);

        // c. As b, then sent to the editor: Edna's round is open with the client's comments labelled "Client".
        $c = $this->world('Walk c · with the editor', 'cyril', 'Cyril Editing');
        $batchC = $this->send($c['wave'], $c['job']->ulid, 'c · sent to the editor', true, null);
        $this->submitted($anna, $batchC, true);
        $this->sendToEditor($batchC);

        // d. As c, then Edna uploads V2 of ad 1 and resubmits; the agency approves it. Ready for "Send again".
        $d = $this->world('Walk d · ready to send again', 'dusan', 'Dusan Resent');
        $batchD = $this->send($d['wave'], $d['job']->ulid, 'd · ready for Send again', true, null);
        $this->submitted($anna, $batchD, false);
        $this->sendToEditor($batchD);
        $this->breathe();
        $adD = $this->p73->adIds($this->edna, $this->base, $d['job'])[0];
        $this->p73->upload($this->edna, $this->base, $adD, Pl73WalkSeeder::V2, 20_000);
        $this->p73->request($this->edna, 'POST', "{$this->base}/jobs/{$d['job']->ulid}/resubmit");
        $this->p73->decide($this->admin, $this->base, $this->p73->current($this->edna, $this->base, $d['job'])[0], 'approve');

        // e. and f. Fully approved by Anna and submitted; downloads on (e) and off (f).
        $e = $this->world('Walk e · approved, downloads on', 'ema', 'Ema Approved');
        $batchE = $this->send($e['wave'], $e['job']->ulid, 'e · approved, downloads on', true, null);
        $this->approveAll($anna, $batchE);
        $f = $this->world('Walk f · approved, downloads off', 'fero', 'Fero Approved');
        $batchF = $this->send($f['wave'], $f['job']->ulid, 'f · approved, downloads off', false, null);
        $this->approveAll($anna, $batchF);

        // g. Sent; then hook A's words change and the agency sends the update (R.5.13): the portal keeps the words the video was made from.
        $g = $this->world('Walk g · hook words changed', 'gita', 'Gita Hooks');
        $this->send($g['wave'], $g['job']->ulid, 'g · hook words changed after sending', true, null);
        $this->p73->changeHook($this->brand, $g['wave'], $this->admin, $g['slot'], 0);
        app(HandoffSendService::class)->update($this->brand, $g['wave'], $this->agency, $this->admin, $g['slot']->ulid);
        $this->flagOn();
        $this->p73->adIds($this->edna, $this->base, $g['job']);

        // h. Sent; then hook C leaves the script and the agency sends the update (R.5.14): ad 3 is retired inside the batch.
        $h = $this->world('Walk h · retired ad', 'hugo', 'Hugo Retired');
        $this->send($h['wave'], $h['job']->ulid, 'h · one ad retired', true, null);
        $this->dropLastHook($h['wave'], $h['slot']);

        // k. Two creators with approved ads in no batch (walk ruling R.6.8): the Send dialog has something to send, and a batch of both
        // shows the portal's page with one folder per creator.
        $k = $this->world('Walk k · free to send', 'klara', 'Klara Free');
        $this->breathe();
        $campaignK = Campaign::query()->withoutGlobalScopes()->where('agency_id', $this->agency->id)->where('name', 'Bolt Food Walk k · free to send')->firstOrFail();
        $this->p73->approvedCreator($this->agency, $this->brand, $this->admin, $this->edna, $this->base, $campaignK, $k['wave'], 'lars', 'Lars Free');
        $this->flagOn();

        // i. The PL-7.3 re-check: Dana's ad 1 has V1 (a comment with a drawing) and V2; V2 gets a comment too, so both versions carry one.
        $dana = $this->p73->job($this->p73->who(Wave::query()->where('agency_id', $this->agency->id)->where('name', 'Scripts Wave 1')->firstOrFail(), 'dana'));
        $eli = User::query()->where('email', Pl71WalkSeeder::ELI)->firstOrFail();
        $this->p73->comment($this->admin, $this->base, $this->p73->current($eli, $this->base, $dana)[0], 4_000, 'Better. Keep this cut, just lift the music a little.', null);

        $this->say('PL-8 walk states: a (Ben\'s draft), b (submitted), c (with the editor), d (ready to send again), e (approved, downloads on), f (approved, downloads off), g (hook words changed), h (retired ad), k (two creators free to send); i: a comment on Dana\'s V2.');
    }

    /**
     * A new wave of Bolt Food with one creator, her job approved by the agency (Edna's real uploads, the agency's real approvals).
     *
     * @return array{wave: Wave, job: EditingJob, slot: WaveCreator, script: WaveScript}
     */
    private function world(string $wave, string $local, string $name): array
    {
        $this->breathe();
        $w = $this->p73->fullyApprovedWave($this->agency, $this->brand, $this->admin, $this->edna, $this->base, $wave, $local, $name, 'Bolt Food '.$wave);
        $this->flagOn();

        return $w;
    }

    private function send(Wave $wave, string $job, string $name, bool $downloads, ?string $note): string
    {
        $r = $this->request($this->admin, 'POST', "{$this->base}/waves/{$wave->ulid}/client-batches", [
            'name' => $name, 'jobs' => [$job], 'downloads_enabled' => $downloads, 'note' => $note,
        ]);

        return (string) $r['data']['id'];
    }

    /** b, c, d: Anna asks for changes on ad 1 (with a note), approves ads 2 and 3, comments (one with a drawing), and submits. */
    private function submitted(ClientPerson $anna, string $batch, bool $agencyReply): void
    {
        $items = $this->items($batch);
        $this->decide($anna, $items[0], 'changes_requested', 'Make the opening faster and show the price sooner.');
        $this->decide($anna, $items[1], 'approved', null);
        $this->decide($anna, $items[2], 'approved', null);
        $drawn = $this->clientComment($anna, $items[0], 2_000, 'The logo is hard to see here.', $this->p73->rect('red', [0.55, 0.05], [0.95, 0.22]));
        $this->clientComment($anna, $items[0], 9_500, 'Cut this pause and go straight to the price.', null);
        $this->submit($anna, $batch);
        if ($agencyReply) {
            $this->request($this->admin, 'POST', "{$this->base}/client-comments/{$drawn}/replies", [
                'body' => 'Thanks. We will make the logo bigger and bring it in sooner.', 'request_id' => (string) Str::uuid(),
            ]);
        }
    }

    private function approveAll(ClientPerson $anna, string $batch): void
    {
        foreach ($this->items($batch) as $item) {
            $this->decide($anna, $item, 'approved', null);
        }
        $this->submit($anna, $batch);
    }

    private function sendToEditor(string $batch): void
    {
        $id = ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $batch)->value('id');
        $submission = (string) ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $id)->orderByDesc('id')->value('ulid');
        $this->request($this->admin, 'POST', "{$this->base}/client-submissions/{$submission}/send-to-editor", ['notes' => []]);
    }

    /**
     * Hook C (the last) leaves the script through the script editor's own service; the new version goes out, the client's yes is
     * recorded the way the agency records it, and the agency sends the update (the PL-7.3 walk does the same for a changed hook).
     */
    private function dropLastHook(Wave $wave, WaveCreator $slot): void
    {
        $script = WaveScript::withoutGlobalScopes()->where('wave_creator_id', $slot->id)->whereNull('archived_at')->orderBy('number')->firstOrFail();
        $last = WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderByDesc('position')->firstOrFail();
        app(ScriptHookService::class)->delete($this->brand, $wave, $this->admin, $script->ulid, $last->ulid);
        $version = app(ScriptVersionService::class)->send($this->brand, $wave, $this->admin, $script->ulid);
        app(ClientAnswerService::class)->script($this->brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($this->admin, 'The client said yes by phone (walk data).'));
        $this->flagOn();
        app(HandoffSendService::class)->update($this->brand, $wave, $this->agency, $this->admin, $slot->ulid);
        $this->flagOn();
        $brief = DB::table('handoff_briefs')->where('wave_creator_id', $slot->id)->value('id');
        $job = EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief)->orderBy('id')->firstOrFail();
        // The ads are brought in line with the new script on read (as in the PL-7.3 walk): ad 3 becomes retired.
        $this->request($this->edna, 'GET', "{$this->base}/jobs/{$job->ulid}/ads", []);
    }

    /** @return list<string> the ulids of the batch's live items of the current sending, in order */
    private function items(string $batch): array
    {
        $b = ClientAdBatch::query()->withoutGlobalScopes()->where('ulid', $batch)->firstOrFail();
        $out = [];
        foreach (ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $b->id)->whereNull('superseded_at')
            ->where('send_number', $b->send_count)->orderBy('id')->get() as $i) {
            $out[] = (string) $i->ulid;
        }

        return $out;
    }

    private function person(string $email): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $this->brand->id)->where('email_normalized', $email)->whereNull('removed_at')->firstOrFail();
    }

    /** The portal's decision call, as the person (the controller's own service, after the same wall). */
    private function decide(ClientPerson $p, string $item, string $decision, ?string $note): void
    {
        $found = $this->wall($p, $item);
        app(ClientAdDrafts::class)->decide($p, $found, $decision, $note, 0);
        $this->flagOn();
    }

    /**
     * @param  array<string, mixed>|null  $drawing
     * @return string the comment's id
     */
    private function clientComment(ClientPerson $p, string $item, int $atMs, string $body, ?array $drawing): string
    {
        $found = $this->wall($p, $item);
        $r = app(ClientAdConversation::class)->post($p, $found, $atMs, $body, $drawing, (string) Str::uuid());
        $this->flagOn();

        return (string) $r['id'];
    }

    private function submit(ClientPerson $p, string $batch): void
    {
        $this->asPortal();
        $b = ClientAdWall::batch($p, $batch) ?? throw new RuntimeException('Pl8WalkSeeder: the portal cannot see batch '.$batch.'.');
        app(ClientAdSubmit::class)->submit($p, $b, (int) $b->send_count, (string) Str::uuid());
        $this->flagOn();
    }

    private function wall(ClientPerson $p, string $item): ClientAdBatchItem
    {
        $this->asPortal();
        $found = ClientAdWall::item($p, $item) ?? throw new RuntimeException('Pl8WalkSeeder: the portal cannot see item '.$item.'.');

        return $found['item'];
    }

    /** A portal request starts with no agency session and no tenant (as in the PL-8 tests' portal client). */
    private function asPortal(): void
    {
        $this->flagOn();
        app('auth')->forgetGuards();
        app(TenancyContext::class)->forget();
    }

    /**
     * One real request through the application kernel, as the given agency user.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(User $user, string $method, string $uri, array $payload): array
    {
        $this->breathe();
        $this->flagOn();
        app(TenancyContext::class)->forget();
        Auth::guard('web')->setUser($user);
        $body = $payload === [] ? null : (string) json_encode($payload);
        $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], $body);
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl8WalkSeeder: {$method} {$uri} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagOn();
        $out = json_decode((string) $response->getContent(), true);

        return is_array($out) ? $out : [];
    }

    /**
     * The seed makes more uploads and writes in a minute than one person would, and the product's rate limits (counted in the cache)
     * would answer 429. The walk database's cache is emptied between steps: a throwaway cache, not product data.
     */
    private function breathe(): void
    {
        Cache::flush();
    }

    /** Every flag of the walks below, and client ad review, in this throwaway database only. */
    private function flagOn(): void
    {
        (new Pl73WalkSeeder)->flagsOn();
        Feature::activate(ClientAdReviewEnabled::NAME);
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
