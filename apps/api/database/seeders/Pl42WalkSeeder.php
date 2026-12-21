<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\CampaignApplicationStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Creators\Models\CreatorPortfolioItem;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\BrandPortalAddress;
use App\Modules\Portal\Services\ClientPeopleService;
use App\Modules\Portal\Services\ClientSharingService;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveConceptLink;
use App\Modules\Strategy\Models\WaveConceptUsp;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Strategy\Models\WaveStrategyNote;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Strategy\Services\WaveCreatorService;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Database\Seeders\Support\SeedConcept;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PL-4.2 — local data for the walk of what the brand's people see. It RUNS {@see Pl33WalkSeeder} first (same agencies, same logins,
 * scripts in every state) and then, through the services the screens call:
 *
 *   - concepts of "Scripts Wave 1" in Slovakia (one full with a decision, one awaiting, one HALF-WRITTEN, one never put forward),
 *   - a creator who is never put forward, a photo and example links for Lucia,
 *   - SHARING: Slovakia has all six sections shared (USPs are per wave); the Nordics have only personas, matrix and creators;
 *     in Slovakia Lucia and Martin are put forward, Katarína, Tomáš and the hidden creator are not; three concepts are put forward, one is not,
 *   - people: Anna and Ben on the brand (Ben has signed in), Dora on a second brand with a wave of its own, Ines in the OTHER agency with
 *     a wave of her own: each of those waves holds a marker that must never reach Anna.
 *
 * Internal text carries MARKER strings (the `CANARY_*` constants): notes, a draft edited after a version was sent, a hypothesis, a matrix
 * rationale, decision notes and comments, an unticked creator and concept. The tests prove no marker reaches a client payload.
 *
 * Every address is made up, on the reserved `client.example.test` domain; nothing is sent. Touches NO feature flag.
 *
 *     php artisan db:seed --class='Database\Seeders\Pl42WalkSeeder'
 *
 * GUARDED to local + testing, and refuses the database named `catalyst`. Idempotent. THROWAWAY DATABASES ONLY. Remove with {@see Pl42WalkCleanupSeeder}.
 */
final class Pl42WalkSeeder extends Seeder
{
    public const string ANNA = 'anna@client.example.test';

    public const string BEN = 'ben@client.example.test';

    public const string DORA = 'dora@client.example.test';

    public const string INES = 'ines@client.example.test';

    public const string HIDDEN_CREATOR = 'CANARY_HIDDEN_CREATOR';

    /** Markers: internal text that must never reach a client. */
    public const array CANARY = [
        'CANARY_NOTE', 'CANARY_NOTE_REPLY', 'CANARY_DRAFT', 'CANARY_HYPOTHESIS', 'CANARY_PRODUCT', 'CANARY_PAYOFF', 'CANARY_RATIONALE', 'CANARY_CREATIVE_ANGLE',
        'CANARY_COPY_SEED', 'CANARY_DECISION_NOTE', 'CANARY_DECISION_COMMENT', 'CANARY_CLIENT_NAME', 'CANARY_UNTICKED_CONCEPT', self::HIDDEN_CREATOR,
        'CANARY_OTHER_BRAND', 'CANARY_ARCHIVED', 'CANARY_OTHER_AGENCY', 'CANARY_CREATOR_BIO', 'CANARY_CREATOR_HANDLE',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl42WalkSeeder is only allowed in local and testing environments.');
        }
        if (DB::connection()->getDatabaseName() === 'catalyst') {
            throw new RuntimeException('Pl42WalkSeeder never runs against the database named "catalyst".');
        }

        $this->call(Pl33WalkSeeder::class);

        $agencyA = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
        $brand = Brand::query()->where('agency_id', $agencyA->id)->where('name', 'Bolt Food')->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agencyA->id)->where('name', 'Scripts Wave 1')->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();

        if (ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', self::ANNA)->exists()) {
            $this->emptyAndFullScripts($agencyA, $wave);   // added after the first walk: safe to run on a database that already has the rest
            $this->say('PL-4.2 walk data is already there.');

            return;
        }

        DB::transaction(function () use ($agencyA, $agencyB, $brand, $wave, $admin): void {
            $this->strategy($agencyA, $brand, $wave, $admin);
            $this->creators($agencyA, $brand, $wave, $admin);
            $this->sharing($brand, $wave, $admin);
            $this->people($agencyA, $agencyB, $brand, $admin);
            $this->emptyAndFullScripts($agencyA, $wave);
        });

        $this->say('PL-4.2 walk data: Slovakia shares all six sections, the Nordics three; Anna and Ben sign in at '.app(BrandPortalAddress::class)->url(app(BrandPortalAddress::class)->ensure($brand)->public_key).'. Flags are OFF (turn the four on for the walk).');
    }

    /**
     * PL-4.2 fix 5, visible both ways at the walk. Martin's script 2 was SENT with an empty hook B and not a word of Hungarian (the client
     * sees hooks A and C, two language columns, no empty rows); Lucia's script 2 got a newer SENT version (v2) with text in all three languages
     * and every field filled. (A creator holds at most three scripts, Martin's script 3 stays never sent, and the Nordics do not share Scripts.)
     */
    private function emptyAndFullScripts(Agency $agency, Wave $wave): void
    {
        $content = static fn (int $number, array $languages, array $hooks, array $lines): array => [
            'v' => 1, 'script' => ['number' => $number, 'walk' => 'pl42-fix5'], 'brief' => ['setting' => 'A kitchen at lunchtime.'], 'languages' => $languages, 'hooks' => $hooks, 'lines' => $lines,
        ];
        $empty = $content(2, ['en', 'sk', 'hu'], [
            ['letter' => 'A', 'texts' => ['audio' => ['en' => 'Lunch for the whole floor?', 'sk' => 'Obed pre celé poschodie?', 'hu' => ''], 'overlay' => ['en' => 'One order']], 'visual_description' => 'Close-up of the bag.', 'images' => []],
            ['letter' => 'B', 'texts' => ['audio' => ['en' => '', 'sk' => ''], 'overlay' => []], 'visual_description' => '', 'images' => []],
            ['letter' => 'C', 'texts' => ['audio' => ['en' => 'Everyone eats.', 'sk' => 'Každý sa naje.'], 'overlay' => []], 'visual_description' => '', 'images' => []],
        ], [
            ['number' => 1, 'cta' => false, 'texts' => ['en' => 'Order once.', 'sk' => 'Objednaj raz.', 'hu' => ''], 'visual_description' => 'Wide shot.', 'broll' => [['code' => '1_1', 'description' => '']], 'images' => []],
        ]);
        $full = $content(2, ['en', 'sk', 'hu'], [
            ['letter' => 'A', 'texts' => ['audio' => ['en' => 'Lunch for the whole floor?', 'sk' => 'Obed pre celé poschodie?', 'hu' => 'Ebéd az egész emeletnek?'], 'overlay' => ['en' => 'One order', 'sk' => 'Jedna objednávka', 'hu' => 'Egy rendelés']], 'visual_description' => 'Close-up of the bag.', 'images' => []],
        ], [
            ['number' => 1, 'cta' => true, 'texts' => ['en' => 'Order once.', 'sk' => 'Objednaj raz.', 'hu' => 'Rendelj egyszer.'], 'visual_description' => 'Wide shot.', 'broll' => [['code' => '1_1', 'description' => 'Hands unpacking the bags.']], 'images' => []],
        ]);
        foreach ([['Martin Kováč', 2, $empty], ['Lucia Horváthová', 2, $full]] as [$name, $number, $body]) {
            $slot = WaveCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('creator_id', Creator::query()->where('display_name', $name)->select('id'))->firstOrFail();
            $script = WaveScript::query()->withoutGlobalScopes()->where('wave_creator_id', $slot->id)->where('number', $number)->first()
                ?? WaveScript::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'market_id' => $slot->market_id, 'creator_id' => $slot->creator_id, 'wave_creator_id' => $slot->id, 'number' => $number, 'concept_id' => SeedConcept::for($slot)->id]);
            // Idempotent: the version this seeder adds carries a marker.
            $latest = WaveScriptVersion::query()->withoutGlobalScopes()->where('script_id', $script->id)->orderByDesc('number')->first();
            if (($latest->content['script']['walk'] ?? null) !== 'pl42-fix5') {
                WaveScriptVersion::factory()->create(['script_id' => $script->id, 'creator_id' => $slot->creator_id, 'content' => $body]);
            }
        }
    }

    private function strategy(Agency $agency, Brand $brand, Wave $wave, User $admin): void
    {
        $sk = (int) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('id');
        $persona = WavePersona::withoutGlobalScopes()->where('wave_id', $wave->id)->where('market_id', $sk)->orderBy('slot')->firstOrFail();
        $usp = WaveUsp::withoutGlobalScopes()->where('wave_id', $wave->id)->orderBy('position')->firstOrFail();

        // Internal on the strategy: a creative angle, a copy seed and a matrix rationale (the scripts' brief can read the rationale).
        $usp->forceFill(['creative_angle' => 'CANARY_CREATIVE_ANGLE', 'copy_seed' => 'CANARY_COPY_SEED'])->save();
        DB::table('wave_matrix_cells')->where('wave_id', $wave->id)->update(['rationale' => 'CANARY_RATIONALE']);
        $note = WaveStrategyNote::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'step' => 'concepts', 'market_id' => $sk, 'author_user_id' => $admin->id, 'body' => 'CANARY_NOTE: internal note on the concepts.']);
        // PL-5.1 S9: a reply to an internal note (agency only) carries its own marker: it must reach no portal read or write.
        WaveStrategyNote::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'step' => 'concepts', 'market_id' => $sk, 'author_user_id' => $admin->id, 'parent_note_id' => $note->id, 'body' => 'CANARY_NOTE_REPLY: reply to an internal note.']);

        // A draft edited AFTER the version was sent: the client sees the sent copy, never this.
        DB::table('wave_script_lines')->whereIn('script_id', DB::table('wave_scripts')->where('wave_id', $wave->id)->select('id'))->update(['visual_description' => 'CANARY_DRAFT']);
        DB::table('wave_script_hooks')->whereIn('script_id', DB::table('wave_scripts')->where('wave_id', $wave->id)->select('id'))->update(['visual_description' => 'CANARY_DRAFT']);

        // An archived script that was once sent: it is gone from the client view.
        $lucia = self::luciaSlot($wave);
        $archived = WaveScript::factory()->archived()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'market_id' => $lucia->market_id, 'creator_id' => $lucia->creator_id, 'number' => 3]);
        WaveScriptVersion::factory()->create(['script_id' => $archived->id, 'content' => ['v' => 1, 'script' => [], 'languages' => ['en'], 'hooks' => [['letter' => 'A', 'texts' => ['en' => 'CANARY_ARCHIVED']]], 'lines' => []]]);

        $full = WaveConcept::factory()->create([
            'persona_id' => $persona->id, 'title' => 'One Order, No Drama', 'funnel_stage' => 'mofu', 'funnel_note' => 'consideration',
            'angle' => 'Lunch for the whole floor in one order.', 'primary_message' => 'Everyone eats well, you only order once.',
            'hook' => 'Eight people, three diets, one order.', 'format_visual' => 'Office kitchen, handheld.', 'key_points' => ['0 € delivery on your first 3 orders', 'No hidden service fee'],
            'cta' => 'Order in the Bolt app',
            'product' => 'CANARY_PRODUCT', 'payoff' => 'CANARY_PAYOFF', 'hypothesis' => 'CANARY_HYPOTHESIS',
        ]);
        WaveConceptUsp::query()->create(['agency_id' => $agency->id, 'wave_id' => $wave->id, 'market_id' => $sk, 'concept_id' => $full->id, 'usp_id' => $usp->id, 'position' => 1]);
        $this->image($agency, $brand, $wave, $full, 'office-moodboard.png');
        (new WaveConceptLink)->forceFill(['ulid' => (string) Str::ulid(), 'agency_id' => $agency->id, 'wave_id' => $wave->id, 'market_id' => $sk, 'concept_id' => $full->id, 'url' => 'https://www.tiktok.com/@example/video/1', 'title' => 'Office lunch trend example', 'position' => 1])->save();
        // The client decided "approved": the names, note and comment are the agency's record and never go to the client.
        $this->decide($full, $sk, 'approved', 'CANARY_CLIENT_NAME', 'CANARY_DECISION_NOTE', null);

        $fair = WaveConcept::factory()->create(['persona_id' => $persona->id, 'title' => 'The Fair Price Feast', 'angle' => 'A fair price for a feast.', 'hook' => 'More food for less than you think.']);
        $this->decide($fair, $sk, 'changes_requested', 'CANARY_CLIENT_NAME', null, 'CANARY_DECISION_COMMENT');
        // Half-written: a title and nothing else. It is put forward as it is.
        WaveConcept::factory()->create(['persona_id' => $persona->id, 'title' => 'Half-written idea']);
        // Never put forward.
        $hidden = WaveConcept::factory()->create(['persona_id' => $persona->id, 'title' => 'CANARY_UNTICKED_CONCEPT', 'hypothesis' => 'CANARY_HYPOTHESIS']);
        $this->image($agency, $brand, $wave, $hidden, 'hidden-board.png');
    }

    private static function luciaSlot(Wave $wave): WaveCreator
    {
        return WaveCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('creator_id', Creator::query()->where('display_name', 'Lucia Horváthová')->select('id'))->firstOrFail();
    }

    private function creators(Agency $agency, Brand $brand, Wave $wave, User $admin): void
    {
        $lucia = Creator::query()->where('display_name', 'Lucia Horváthová')->firstOrFail();
        $lucia->forceFill(['region' => 'Bratislava', 'date_of_birth' => now()->subYears(29)->subDays(40)->toDateString(), 'bio' => 'CANARY_CREATOR_BIO'])->save();
        $photo = 'creators/'.$lucia->ulid.'/avatar-walk.png';
        Storage::disk('media')->put($photo, $this->png(1200, 1500));
        $lucia->forceFill(['avatar_path' => $photo])->save();
        foreach ([[1, 'https://www.instagram.com/p/walk-1'], [2, 'https://www.tiktok.com/@walk/video/2'], [3, 'http://insecure.example.test/video'], [4, 'https://www.youtube.com/watch?v=walk4']] as [$pos, $url]) {
            CreatorPortfolioItem::factory()->create(['creator_id' => $lucia->id, 'external_url' => $url, 'position' => $pos, 'title' => 'CANARY_CREATOR_HANDLE']);
        }

        // A creator in the wave who is never put forward, with the marker as the name.
        $campaign = $wave->campaign()->firstOrFail();
        $hidden = app(Pl32WalkSeeder::class)->creator($agency, $admin, 'hidden', self::HIDDEN_CREATOR, 'SK', ['tech']);
        app(Pl32WalkSeeder::class)->applied($campaign, $hidden, CampaignApplicationStatus::Accepted);
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        app(WaveCreatorService::class)->add($brand, $wave, $admin, $sk, [$hidden->ulid], null);
    }

    private function sharing(Brand $brand, Wave $wave, User $admin): void
    {
        $svc = app(ClientSharingService::class);
        $market = static fn (string $code): string => (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', $code)->value('ulid');
        $sk = $market('SK');
        $nor = $market('NOR');

        $svc->setSection($brand, $wave, $admin, ShareSection::Usps, null, true);
        foreach ([ShareSection::Personas, ShareSection::Matrix, ShareSection::Concepts, ShareSection::Creators, ShareSection::Scripts] as $s) {
            $svc->setSection($brand, $wave, $admin, $s, $sk, true);
        }
        foreach ([ShareSection::Personas, ShareSection::Matrix, ShareSection::Creators] as $s) {
            $svc->setSection($brand, $wave, $admin, $s, $nor, true);
        }

        foreach (['Lucia Horváthová', 'Martin Kováč', 'Astrid Lindqvist'] as $name) {
            $slot = WaveCreator::withoutGlobalScopes()->where('wave_id', $wave->id)->whereIn('creator_id', Creator::query()->where('display_name', $name)->select('id'))->firstOrFail();
            $svc->setCreator($brand, $wave, $admin, $slot->ulid, true);
        }
        foreach (WaveConcept::withoutGlobalScopes()->where('wave_id', $wave->id)->whereNotIn('title', ['CANARY_UNTICKED_CONCEPT', SeedConcept::TITLE])->get() as $concept) {
            $svc->setConcept($brand, $wave, $admin, $concept->ulid, true);
        }
    }

    private function people(Agency $agencyA, Agency $agencyB, Brand $brand, User $adminA): void
    {
        $people = app(ClientPeopleService::class);
        $address = app(BrandPortalAddress::class);
        $address->ensure($brand);

        $people->add($agencyA, $brand, $adminA, 'Anna Client', self::ANNA);
        $ben = $people->add($agencyA, $brand, $adminA, 'Ben Client', self::BEN);
        DB::table('client_people')->where('id', $ben->id)->update(['status' => ClientPerson::STATUS_ACTIVE, 'activated_at' => now()]);

        // Another brand of the same agency, with a wave of its own and a shared marker.
        $snacks = Brand::query()->where('agency_id', $agencyA->id)->where('name', 'Bolt Snacks')->first()
            ?? Brand::factory()->forAgency($agencyA->id)->create(['name' => 'Bolt Snacks', 'slug' => 'pl42-bolt-snacks', 'color' => 'orange']);
        $address->ensure($snacks);
        $people->add($agencyA, $snacks, $adminA, 'Dora Client', self::DORA);
        $this->otherWave($agencyA, $snacks, $adminA, 'Snacks Wave', 'CANARY_OTHER_BRAND');

        // The other agency: a person, a brand with a wave of its own and a shared marker.
        $brandB = Brand::query()->where('agency_id', $agencyB->id)->orderBy('id')->firstOrFail();
        $adminB = User::query()->where('email', Pl32WalkSeeder::B_ADMIN_EMAIL)->firstOrFail();
        $address->ensure($brandB);
        $people->add($agencyB, $brandB, $adminB, 'Ines Client', self::INES);
        $this->otherWave($agencyB, $brandB, $adminB, 'Other Agency Wave', 'CANARY_OTHER_AGENCY');
    }

    private function otherWave(Agency $agency, Brand $brand, User $admin, string $name, string $marker): void
    {
        $wave = Wave::factory()->forBrand($agency->id, $brand->id)->withMarkets([['name' => 'Slovakia', 'code' => 'SK', 'countries' => ['SK']]])->create(['name' => $name, 'created_by_user_id' => $admin->id]);
        WaveUsp::factory()->create(['wave_id' => $wave->id, 'agency_id' => $agency->id, 'title' => $marker]);
        app(ClientSharingService::class)->setSection($brand, $wave, $admin, ShareSection::Usps, null, true);
    }

    private function decide(WaveConcept $concept, int $marketId, string $status, string $client, ?string $note, ?string $comment): void
    {
        (new WaveConceptDecision)->forceFill([
            'ulid' => (string) Str::ulid(), 'agency_id' => $concept->agency_id, 'wave_id' => $concept->wave_id, 'market_id' => $marketId, 'concept_id' => $concept->id,
            'status' => $status, 'client_name' => $client, 'note' => $note, 'comment' => $comment, 'source' => 'agency', 'recorded_at' => now()->subDay(),
        ])->save();
        $concept->forceFill(['status' => $status])->save();
    }

    private function image(Agency $agency, Brand $brand, Wave $wave, WaveConcept $concept, string $name): void
    {
        $bytes = $this->png(1600, 1000);
        $ulid = (string) Str::ulid();
        $key = ConceptImageStorage::imageKey(ConceptImageStorage::conceptPrefix($agency, $brand, $wave, $concept), $ulid, 'png');
        ConceptImageStorage::disk()->put($key, $bytes);
        (new WaveConceptImage)->forceFill([
            'ulid' => $ulid, 'agency_id' => $agency->id, 'wave_id' => $wave->id, 'market_id' => $concept->market_id, 'concept_id' => $concept->id,
            'storage_key' => $key, 'thumb_key' => null, 'original_filename' => $name, 'mime_type' => 'image/png', 'declared_bytes' => strlen($bytes),
            'size_bytes' => strlen($bytes), 'status' => WaveConceptImage::READY, 'expires_at' => null, 'position' => 1,
        ])->save();
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function png(int $width, int $height): string
    {
        // PL-5.1: a real-sized picture (the long side is at least 1200 px) with a diagonal-ish gradient and a frame, so a crop or a stretch shows.
        $im = imagecreatetruecolor($width, $height);
        $bands = 64;
        for ($i = 0; $i < $bands; $i++) {
            $t = $i / ($bands - 1);
            $c = (int) imagecolorallocate($im, max(0, min(255, (int) (62 + 150 * $t))), max(0, min(255, (int) (207 - 90 * $t))), max(0, min(255, (int) (158 + 60 * $t))));
            imagefilledrectangle($im, 0, (int) floor($i * $height / $bands), $width, (int) ceil(($i + 1) * $height / $bands), $c);
        }
        $frame = (int) imagecolorallocate($im, 255, 255, 255);
        imagerectangle($im, 4, 4, $width - 5, $height - 5, $frame);
        imageline($im, 0, 0, $width, $height, $frame);
        imageline($im, 0, $height, $width, 0, $frame);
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
