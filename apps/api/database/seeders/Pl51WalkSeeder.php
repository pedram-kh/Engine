<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptVersionImage;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Services\ClientActor;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ClientComments;
use App\Modules\Strategy\Services\ClientCommentService;
use App\Modules\Strategy\Services\ConceptVersions;
use App\Modules\Strategy\Services\ScriptImageService;
use App\Modules\Strategy\Services\ScriptImageStorage;
use App\Modules\Strategy\Services\ScriptVersionService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Database\Seeders\Support\SeedConcept;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PL-5.1 walk data, on top of the PL-4.2 walk (which it runs first). Throwaway databases only; every address is made up on the reserved
 * test domain (`*.example.test`), and every answer, comment and copy is written through the real services, so the data is what the
 * product itself would have written.
 *
 * What the walk finds in the Slovakia market of "Scripts Wave 1" (brand Bolt Food, agency A):
 * - Concepts: "One Order, No Drama" approved (PL-4.2 data) with an open comment thread, a resolved one and a thread on its picture;
 *   "The Fair Price Feast" changes requested (PL-4.2 data) with an open thread by Ben; "Half-written idea" approved by Anna on its newest
 *   copy and then EDITED (it reads "changed since approval"); "Late-night Bites" put forward and awaiting.
 * - Creators: Lucia approved by Anna, Martin "suggest another" by Ben (with his reason), Astrid awaiting.
 * - Scripts: Martin's script 1 approved by Anna and then a newer version sent (awaiting); Lucia's script 1 changes requested by Ben, with a
 *   thread on a line; Lucia's script 2 approved on the client's behalf by the manager (a required reason, a typed name).
 * - Section answers: usps approved (Anna), personas Slovakia approved (Ben), matrix Slovakia changes requested (Ben, with a reason). Shown only; no step is marked done by them.
 * - Two client people on Bolt Food (Anna, Ben), one on Bolt Snacks (Dora), one in the second agency (Ines): from the PL-4.2 data.
 * - Internal notes with replies carrying marker strings: from the PL-4.2 data (`CANARY_NOTE`, `CANARY_NOTE_REPLY`).
 */
final class Pl51WalkSeeder extends Seeder
{
    public const string MARK = 'WALK-51';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl51WalkSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl51WalkSeeder never runs against the database named "catalyst".');
        }

        $this->call(Pl42WalkSeeder::class);

        if (DB::table('wave_client_comments')->where('body', 'like', self::MARK.'%')->exists()) {
            $this->say('PL-5.1 walk data is already there.');

            return;
        }

        $this->giveBlocksTheirRefs();

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $manager = User::query()->where('email', Pl32WalkSeeder::MANAGER_EMAIL)->firstOrFail();
        $anna = ClientActor::client((int) ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', Pl42WalkSeeder::ANNA)->value('id'));
        $ben = ClientActor::client((int) ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', Pl42WalkSeeder::BEN)->value('id'));

        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        $concept = static fn (string $title): WaveConcept => WaveConcept::withoutGlobalScopes()->where('wave_id', $wave->id)->where('title', $title)->firstOrFail();
        $slot = static fn (string $name): WaveCreator => WaveCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('creator_id', DB::table('creators')->where('display_name', $name)->select('id'))->firstOrFail();
        $script = static fn (string $name, int $number): WaveScript => WaveScript::withoutGlobalScopes()->where('wave_id', $wave->id)->whereNull('archived_at')->where('number', $number)
            ->whereIn('creator_id', DB::table('creators')->where('display_name', $name)->select('id'))->firstOrFail();

        $answers = app(ClientAnswerService::class);
        $comments = app(ClientCommentService::class);
        $sharing = app(ClientSharingService::class);

        // Concepts. A fourth one, put forward and awaiting; "Half-written idea" approved on its newest copy, then edited.
        $late = WaveConcept::factory()->create([
            'wave_id' => $wave->id, 'agency_id' => $agency->id, 'market_id' => $concept('One Order, No Drama')->market_id, 'persona_id' => WavePersona::withoutGlobalScopes()->where('wave_id', $wave->id)->where('market_id', $concept('One Order, No Drama')->market_id)->orderBy('slot')->value('id'),
            'title' => 'Late-night Bites', 'hook' => 'Hungry at midnight? One tap.',
        ]);
        $sharing->setConcept($brand, $wave, $admin, $late->ulid, true);
        $half = $concept('Half-written idea');
        // Every put-forward concept has a frozen copy (the walk's older ticks had none): "send new copy" makes it; a client answers on a copy.
        foreach (WaveConcept::withoutGlobalScopes()->where('wave_id', $wave->id)->whereNotIn('title', ['CANARY_UNTICKED_CONCEPT', SeedConcept::TITLE])->get() as $c) {
            if (ConceptVersions::latest($c) === null) {
                $answers->sendNewConceptVersion($brand, $wave, $c->ulid, $admin);
            }
        }
        $answers->concept($brand, $wave, $half->ulid, (int) ConceptVersions::latest($half)?->number, 'approved', $anna);
        $half->forceFill(['hook' => 'Added after the client approved: this is not yet sent.'])->save();

        // Creators.
        $answers->creator($brand, $wave, $slot('Lucia Horváthová')->ulid, 'approved', $anna);
        $answers->creator($brand, $wave, $slot('Martin Kováč')->ulid, 'suggest_another', $ben, 'We would like a creator who cooks on camera.');

        // Reference pictures on scripts (real-sized, so the viewer can be judged): Lucia's script 1 gets two on hook A and one on line 1 and is sent
        // again, so the client sees them; Martin's script 1 gets one on hook A (it goes out again below).
        $lucia1 = $script('Lucia Horváthová', 1);
        $martin1 = $script('Martin Kováč', 1);
        // The older walk seeder leaves a draft marker in every script's live text; a send copies live text, so give these two real text first
        // and put the marker back after the last send (the client must never see text edited after a send).
        foreach ([$lucia1, $martin1] as $s) {
            DB::table('wave_script_hooks')->where('script_id', $s->id)->update(['visual_description' => 'Opens on the kitchen counter, the bag lands.']);
            DB::table('wave_script_lines')->where('script_id', $s->id)->update(['visual_description' => 'A hand reaches for the bag, then the door.']);
        }
        // The older walk seeder leaves a draft marker in every script's live text; a send copies live text, so give these two real text first
        // and put the marker back after the last send (the client must never see text edited after a send).
        foreach ([$lucia1, $martin1] as $s) {
            DB::table('wave_script_hooks')->where('script_id', $s->id)->update(['visual_description' => 'Opens on the kitchen counter, the bag lands.']);
            DB::table('wave_script_lines')->where('script_id', $s->id)->update(['visual_description' => 'A hand reaches for the bag, then the door.']);
        }
        $this->scriptPicture($agency, $brand, $wave, $admin, $lucia1, 'hook', 1600, 1000, 'hook-a-wide.png');
        $this->scriptPicture($agency, $brand, $wave, $admin, $lucia1, 'hook', 1200, 1500, 'hook-a-tall.png');
        $this->scriptPicture($agency, $brand, $wave, $admin, $lucia1, 'line', 1600, 1000, 'line-1-frame.png');
        $this->scriptPicture($agency, $brand, $wave, $admin, $martin1, 'hook', 1600, 1000, 'martin-hook-a.png');
        app(ScriptVersionService::class)->send($brand, $wave, $admin, $lucia1->ulid);

        // Scripts: Martin's script 1 approved, then a newer version is sent; Lucia's script 1 changes requested; Lucia's script 2 on behalf.
        $answers->script($brand, $wave, $martin1->ulid, (int) WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $martin1->id)->max('number'), 'approved', $anna);
        DB::table('wave_script_hooks')->where('script_id', $martin1->id)->where('position', 1)->update(['visual_description' => 'Opens on the kitchen door, then the order lands.']);
        app(ScriptVersionService::class)->send($brand, $wave, $admin, $martin1->ulid);
        $answers->script($brand, $wave, $lucia1->ulid, (int) WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $lucia1->id)->max('number'), 'changes_requested', $ben, 'The first line is too long for a hook.');
        $lucia2 = $script('Lucia Horváthová', 2);
        $answers->script($brand, $wave, $lucia2->ulid, (int) WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $lucia2->id)->max('number'), 'approved',
            ClientActor::agency($manager, 'Anna approved it on a call, then confirmed by phone.', 'Anna Client'));

        // A draft edited AFTER the sends: the client sees the sent copies, never this.
        foreach ([$lucia1, $martin1] as $s) {
            DB::table('wave_script_hooks')->where('script_id', $s->id)->update(['visual_description' => 'CANARY_DRAFT']);
            DB::table('wave_script_lines')->where('script_id', $s->id)->update(['visual_description' => 'CANARY_DRAFT']);
        }

        // A draft edited AFTER the sends: the client sees the sent copies, never this.
        foreach ([$lucia1, $martin1] as $s) {
            DB::table('wave_script_hooks')->where('script_id', $s->id)->update(['visual_description' => 'CANARY_DRAFT']);
            DB::table('wave_script_lines')->where('script_id', $s->id)->update(['visual_description' => 'CANARY_DRAFT']);
        }

        // Section approvals (shown only).
        $view = app(SharedWaveView::class);
        $answers->section($brand, $wave, 'usps', null, (string) $view->sectionHash($wave, 'usps', null), 'approved', $anna);
        $answers->section($brand, $wave, 'personas', $sk, (string) $view->sectionHash($wave, 'personas', $sk), 'approved', $ben);
        $answers->section($brand, $wave, 'matrix', $sk, (string) $view->sectionHash($wave, 'matrix', $sk), 'changes_requested', $ben, 'Two of the cells feel wrong for Slovakia.');

        // Comment threads: on a concept (open, resolved, from two people), on a picture, on a script line, on a creator.
        $one = $concept('One Order, No Drama');
        $open = $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'concept', 'concept' => $one->ulid]), self::MARK.': can the hook be a question instead?', $anna, (string) Str::uuid());
        $comments->reply($brand, $wave, $open->ulid, 'Agree, a question reads warmer.', $ben, (string) Str::uuid());
        $comments->reply($brand, $wave, $open->ulid, self::MARK.' (agency): thanks, we will try a question hook in the next copy.', ClientActor::agency($admin), (string) Str::uuid());
        $done = $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'concept', 'concept' => $one->ulid]), self::MARK.': the CTA is fine for us.', $ben, (string) Str::uuid());
        $comments->resolve($brand, $wave, $done->ulid, ClientActor::agency($admin));
        $copyImage = WaveConceptVersionImage::query()->whereIn('version_id', DB::table('wave_concept_versions')->where('concept_id', $one->id)->select('id'))->orderByDesc('id')->first();
        if ($copyImage !== null) {
            $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'picture', 'picture_kind' => 'concept', 'concept' => $one->ulid, 'picture_ref' => (string) $copyImage->image_ulid]), self::MARK.': the colours are too cold.', $anna, (string) Str::uuid());
        }
        $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'concept', 'concept' => $concept('The Fair Price Feast')->ulid]), self::MARK.': we need a price proof here.', $ben, (string) Str::uuid());
        $line = collect((array) (WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $lucia1->id)->orderByDesc('number')->first()?->content['lines'] ?? []))->first();
        if (is_array($line) && isset($line['ref'])) {
            $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'script_line', 'script' => $lucia1->ulid, 'block_kind' => 'line', 'block_ref' => (string) $line['ref']]), self::MARK.': this line is too long.', $ben, (string) Str::uuid());
        }
        foreach (['hook', 'line'] as $ownerKind) {
            $pic = DB::table('wave_script_version_images')->where('script_id', $lucia1->id)->where('owner_kind', $ownerKind)
                ->where('version_id', WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $lucia1->id)->max('id'))->orderBy('position')->first();
            if ($pic !== null) {
                $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'picture', 'picture_kind' => 'script', 'script' => $lucia1->ulid, 'picture_ref' => (string) data_get($pic, 'ulid')]), self::MARK.': the framing of this '.$ownerKind.' picture is off.', $ben, (string) Str::uuid());
            }
        }
        $comments->post($brand, $wave, $this->anchor($wave, ['kind' => 'creator', 'creator' => $slot('Astrid Lindqvist')->ulid]), self::MARK.': is Astrid free in March?', $anna, (string) Str::uuid());

        $this->say('PL-5.1 walk data: concepts awaiting, approved, changes requested and approved-then-edited; creators approved, "suggest another" and awaiting; scripts approved-then-new-version, changes requested and on behalf; two section approvals and one section with changes requested; comment threads from Anna and Ben.');
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    /**
     * The older walk seeders wrote some script versions straight into the table, without the block ids a real "send" stores. A comment on
     * a hook or a line hangs on that id, so give those versions the ids of their hook and line rows (matched by position).
     */
    private function giveBlocksTheirRefs(): void
    {
        foreach (WaveScriptVersion::query()->withoutGlobalScopes()->get() as $version) {
            $content = (array) $version->content;
            $hooks = DB::table('wave_script_hooks')->where('script_id', $version->script_id)->pluck('ulid', 'position')->all();
            $lines = DB::table('wave_script_lines')->where('script_id', $version->script_id)->pluck('ulid', 'position')->all();
            $changed = false;
            foreach (['hooks' => $hooks, 'lines' => $lines] as $key => $rows) {
                foreach ((array) ($content[$key] ?? []) as $i => $block) {
                    if (! isset($block['ref']) && isset($block['position'], $rows[$block['position']])) {
                        $content[$key][$i]['ref'] = $rows[$block['position']];
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $version->forceFill(['content' => $content])->save();
            }
        }
    }

    private function anchor(Wave $wave, array $spec): array
    {
        return ClientComments::resolveAnchor($wave, $spec) ?? throw new RuntimeException('Pl51WalkSeeder: an anchor did not resolve: '.json_encode($spec));
    }

    /** One real-sized reference picture on the first hook or the first line of a script, through the real reservation and verify. */
    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function scriptPicture(Agency $agency, Brand $brand, Wave $wave, User $admin, WaveScript $script, string $block, int $width, int $height, string $name): void
    {
        $table = $block === 'hook' ? 'wave_script_hooks' : 'wave_script_lines';
        $owner = (string) DB::table($table)->where('script_id', $script->id)->orderBy('position')->value('ulid');
        $bytes = $this->png($width, $height);
        $service = app(ScriptImageService::class);
        $init = $service->init($agency, $brand, $wave, $admin, $script->ulid, $block, $owner, 'image/png', strlen($bytes), $name);
        ScriptImageStorage::disk()->put($init['upload_id'], $bytes);
        $service->complete($brand, $wave, $admin, $script->ulid, $init['upload_id']);
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function png(int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        $bands = 64;
        for ($i = 0; $i < $bands; $i++) {
            $t = $i / ($bands - 1);
            $c = (int) imagecolorallocate($im, max(0, min(255, (int) (210 - 150 * $t))), max(0, min(255, (int) (110 + 90 * $t))), max(0, min(255, (int) (90 + 140 * $t))));
            imagefilledrectangle($im, 0, (int) floor($i * $height / $bands), $width, (int) ceil(($i + 1) * $height / $bands), $c);
        }
        $frame = (int) imagecolorallocate($im, 255, 255, 255);
        imagerectangle($im, 4, 4, $width - 5, $height - 5, $frame);
        imageline($im, 0, 0, $width, $height, $frame);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private function say(string $message): void
    {
        if ($this->command instanceof Command) {
            $this->command->line($message);
        }
    }
}
