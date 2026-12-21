<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Enums\MatrixLevel;
use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveStrategyNote;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\ScriptDecisionService;
use App\Modules\Strategy\Services\ScriptLanguageService;
use App\Modules\Strategy\Services\ScriptLineService;
use App\Modules\Strategy\Services\ScriptService;
use App\Modules\Strategy\Services\ScriptStatusService;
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
 * PL-3.3 — local data for the walk of script review and copy from a previous wave. It RUNS {@see Pl32bWalkSeeder} first (same agencies,
 * same logins, flags left OFF) and then puts the scripts of "Scripts Wave 1" in every state, through the services the screens call:
 *
 *   - Lucia's first script: version 1 sent and APPROVED, then EDITED ("approved version 1, edited since"); her second: APPROVED too.
 *   - Martin's first script: version 1 CHANGES REQUESTED (the comment is the hostile string), version 2 SENT (Client review).
 *       His second: INTERNAL REVIEW. His third: DRAFT. Each of his scripts has an internal note; one carries the hostile string.
 *   - Tomáš's script (the hostile text): sent, Client review.   Astrid (Nordics): one APPROVED script and one DRAFT: the Nordics are ONE SCRIPT SHORT of done.
 *   - Slovakia is not done (Martin's scripts; Katarina has no live script), so the wave is not done.
 *
 * And a second wave of the brand, "Autumn Source Wave", READY TO BE COPIED: the same two market codes, USPs, personas, matrix cells with
 * message lines, concepts with links and images (one concept Approved, so the copy shows decisions never travel).
 *
 *     php artisan db:seed --class='Database\Seeders\Pl33WalkSeeder'
 *
 * GUARDED to local + testing. Idempotent. THROWAWAY DATABASES ONLY. Remove with {@see Pl33WalkCleanupSeeder}. Touches no feature flag.
 */
final class Pl33WalkSeeder extends Seeder
{
    public const string SOURCE_WAVE = 'Autumn Source Wave';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl33WalkSeeder is only allowed in local and testing environments.');
        }

        $this->call(Pl32bWalkSeeder::class);

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        if (DB::table('wave_script_versions')->where('wave_id', $wave->id)->exists()) {
            $this->say('PL-3.3 walk data is already there.');

            return;
        }
        $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();

        $this->scripts($brand, $wave, $admin);
        $this->sourceWave($agency, $brand, $wave, $admin);

        $this->say('PL-3.3 walk data: script versions '.DB::table('wave_script_versions')->where('wave_id', $wave->id)->count().', source wave "'.self::SOURCE_WAVE.'".');
    }

    private function scripts(Brand $brand, Wave $wave, User $admin): void
    {
        $send = app(ScriptVersionService::class);
        $decide = app(ScriptDecisionService::class);
        $status = app(ScriptStatusService::class);

        // Lucia 1: v1 approved, then edited. Lucia 2: approved.
        $l1 = $this->script($wave, 'Lucia Horváthová', 0);
        $send->send($brand, $wave, $admin, $l1->ulid);
        $decide->record($brand, $wave, $admin, $l1->ulid, 1, ['status' => 'approved', 'reason' => 'Recorded for the walk', 'client_name' => 'Anna K.', 'note' => 'Lovely, go ahead.', 'expected_latest_number' => 1]);
        $line = WaveScriptLine::query()->withoutGlobalScopes()->where('script_id', $l1->id)->orderBy('position')->firstOrFail();
        app(ScriptLineService::class)->update($brand, $wave, $admin, $l1->ulid, $line->ulid, ['texts' => ['en' => 'Lunch for the whole floor: edited after the client approved version 1.']], $line->revision);
        $l2 = $this->script($wave, 'Lucia Horváthová', 1);
        $send->send($brand, $wave, $admin, $l2->ulid);
        $decide->record($brand, $wave, $admin, $l2->ulid, 1, ['status' => 'approved', 'reason' => 'Recorded for the walk', 'client_name' => 'Anna K.', 'expected_latest_number' => 1]);

        // Martin 1: v1 changes requested (hostile comment), v2 sent. Martin 2: internal review. Martin 3: draft.
        $m1 = $this->script($wave, 'Martin Kováč', 0);
        $send->send($brand, $wave, $admin, $m1->ulid);
        $decide->record($brand, $wave, $admin, $m1->ulid, 1, ['status' => 'changes_requested', 'reason' => 'Recorded for the walk', 'client_name' => 'Anna K.', 'comment' => Pl32WalkSeeder::HOSTILE, 'expected_latest_number' => 1]);
        $send->send($brand, $wave, $admin, $m1->ulid);
        $m2 = $this->script($wave, 'Martin Kováč', 1);
        // Martin 3 (draft) is written too long for its 30 seconds: about 100 spoken words, so the Brief shows the amber estimate.
        $m3 = $this->script($wave, 'Martin Kováč', 2);
        $long = WaveScriptLine::query()->withoutGlobalScopes()->where('script_id', $m3->id)->orderBy('position')->firstOrFail();
        app(ScriptLineService::class)->update($brand, $wave, $admin, $m3->ulid, $long->ulid, ['texts' => ['en' => rtrim(str_repeat('Fresh lunch, fast to your desk, no queue, no fuss. ', 10))]], $long->revision);
        $status->move($brand, $wave, $admin, $m2->ulid, ScriptStatus::InternalReview, ScriptStatus::Draft);

        // Notes of a script, written straight to the table: the notes service needs the sprint flag, and the seeder never touches a flag.
        $sk = (int) DB::table('wave_markets')->where('wave_id', $wave->id)->where('code', 'SK')->value('id');
        foreach ([[$m1, 'Check the second hook with Martin before it goes out.'], [$m2, Pl32WalkSeeder::HOSTILE]] as [$script, $body]) {
            WaveStrategyNote::factory()->create(['wave_id' => $wave->id, 'agency_id' => $wave->agency_id, 'step' => 'scripts', 'market_id' => $sk, 'script_id' => $script->id, 'author_user_id' => $admin->id, 'body' => $body]);
        }

        // Tomáš (hostile text): sent, in Client review.
        $t = $this->script($wave, 'Tomáš Baláž', 0);
        $send->send($brand, $wave, $admin, $t->ulid);

        // Astrid: one approved, one draft = the Nordics are one script short.
        $a1 = $this->script($wave, 'Astrid Lindqvist', 0);
        $send->send($brand, $wave, $admin, $a1->ulid);
        $decide->record($brand, $wave, $admin, $a1->ulid, 1, ['status' => 'approved', 'reason' => 'Recorded for the walk', 'client_name' => 'Anna K.', 'expected_latest_number' => 1]);
        $slot = WaveCreator::query()->where('wave_id', $wave->id)->whereIn('creator_id', Creator::query()->where('display_name', 'Astrid Lindqvist')->select('id'))->firstOrFail();
        $a2 = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid, SeedConcept::for($slot)->ulid);

        // Astrid 2: sent and sent back with a long, multi-line comment (the banner scrolls after about eight lines).
        $send->send($brand, $wave, $admin, $a2->ulid);
        $comment = implode("\n", array_map(static fn (int $n): string => "Point {$n}: name the product in the first two seconds.", range(1, 11)));
        $decide->record($brand, $wave, $admin, $a2->ulid, 1, ['status' => 'changes_requested', 'reason' => 'Recorded for the walk', 'client_name' => 'Erik N.', 'comment' => $comment, 'expected_latest_number' => 1]);
    }

    private function script(Wave $wave, string $creator, int $nth): WaveScript
    {
        return WaveScript::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->whereNull('archived_at')
            ->whereIn('creator_id', Creator::query()->where('display_name', $creator)->select('id'))
            ->orderBy('number')->skip($nth)->firstOrFail();
    }

    /** A wave of the same brand, ready to be copied: same market codes, USPs, personas, cells, concepts, links and images. */
    private function sourceWave(Agency $agency, Brand $brand, Wave $scriptsWave, User $admin): void
    {
        if (Wave::query()->where('agency_id', $agency->id)->where('name', self::SOURCE_WAVE)->exists()) {
            return;
        }
        $wave = Wave::factory()->forBrand($agency->id, $brand->id)->withMarkets([
            ['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']],
            ['name' => 'Nordics', 'code' => 'NOR', 'countries' => ['SE', 'NO', 'DK', 'FI']],
        ])->create(['name' => self::SOURCE_WAVE, 'go_live_on' => '2026-09-01', 'created_by_user_id' => $admin->id]);

        // The Slovak market writes its scripts in Slovak as well as English (English is implicit), so a copy visibly carries it over.
        $skUlid = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        app(ScriptLanguageService::class)->set($brand, $wave, $admin, $skUlid, ['sk']);

        $usps = [];
        foreach (['Category entry points', 'Affordability', 'Selection'] as $title) {
            $usps[] = WaveUsp::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'title' => $title]);
        }
        $n = 0;
        foreach (['SK' => ['The Office Lunch Organiser', 'The Value Seeker'], 'NOR' => ['The Dark-Winter Homebody']] as $code => $titles) {
            $marketId = (int) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $code)->value('id');
            foreach ($titles as $title) {
                $persona = WavePersona::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'market_id' => $marketId, 'title' => $title]);
                WaveMatrixCell::factory()->create(['persona_id' => $persona->id, 'usp_id' => $usps[$n % 3]->id, 'level' => MatrixLevel::Priority]);
                $concept = WaveConcept::factory()->create(['persona_id' => $persona->id, 'title' => "Concept for {$title}"]);
                if ($n === 0) {
                    $concept->forceFill(['status' => 'approved'])->save();
                }
                $this->image($agency, $brand, $wave, $concept, 'reference-'.$n.'.png', 60 + $n * 10, 40 + $n * 6);
                $n++;
            }
        }
    }

    private function image(Agency $agency, Brand $brand, Wave $wave, WaveConcept $concept, string $name, int $width, int $height): void
    {
        $im = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($im, 0, 0, (int) imagecolorallocate($im, random_int(40, 220), random_int(40, 220), random_int(40, 220)));
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();

        $ulid = (string) Str::ulid();
        $key = ConceptImageStorage::imageKey(ConceptImageStorage::conceptPrefix($agency, $brand, $wave, $concept), $ulid, 'png');
        ConceptImageStorage::disk()->put($key, $bytes);
        (new WaveConceptImage)->forceFill([
            'ulid' => $ulid, 'agency_id' => $agency->id, 'wave_id' => $wave->id, 'market_id' => $concept->market_id, 'concept_id' => $concept->id,
            'storage_key' => $key, 'thumb_key' => null, 'original_filename' => $name, 'mime_type' => 'image/png', 'declared_bytes' => strlen($bytes),
            'size_bytes' => strlen($bytes), 'status' => WaveConceptImage::READY, 'expires_at' => null, 'position' => 1,
        ])->save();
    }

    private function say(string $message): void
    {
        if ($this->command instanceof Command) {
            $this->command->line($message);
        }
    }
}
