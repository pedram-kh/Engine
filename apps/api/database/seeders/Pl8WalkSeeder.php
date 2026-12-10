<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-8 walk data, on top of the PL-7.3 walk (which it runs first). Throwaway databases only: it refuses "catalyst" and "catalyst_demo"
 * and any environment but local and testing. It switches client ad review on in THIS database only, then the walk admin sends
 * "Review Wave 2" (Wanda's fully approved ads, real videos in the object store) to Bolt Food's portal as a client batch, through the
 * product's own request, with downloads on and a note. Everything after that is left to the walk: the brand reviews and submits in
 * the portal, the agency reads the feedback, sends it to the editor and sends again.
 */
final class Pl8WalkSeeder extends Seeder
{
    public const string BATCH = 'Review Wave 2 · first look';

    public static ?string $password = null;

    /** The agency browser spec sends the batch itself: the world is built without it (`walk:seed-pl8 --without-batch`). */
    public static bool $withoutBatch = false;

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
        if (self::$withoutBatch) {
            $this->say('PL-8 walk data without a batch: the agency sends it.');

            return;
        }
        if (DB::table('client_ad_batches')->exists()) {
            $this->say('PL-8 walk data is already there.');

            return;
        }

        $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $wave = Wave::query()->where('agency_id', $agency->id)->where('name', Pl73WalkSeeder::WAVE_2)->firstOrFail();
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

        $this->request($admin, 'POST', "/api/v1/agencies/{$agency->ulid}/editing/waves/{$wave->ulid}/client-batches", [
            'name' => self::BATCH,
            'jobs' => [$job],
            'downloads_enabled' => true,
            'note' => 'Here are Wanda\'s first ads for Slovakia. Tell us what you think of the hooks.',
        ]);
        $this->say('PL-8 walk data: "'.self::BATCH.'" sent to Bolt Food\'s portal (downloads on). Client ad review is on in this database only.');
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function request(User $user, string $method, string $uri, array $payload): array
    {
        $this->flagOn();
        Auth::guard('web')->setUser($user);
        $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], (string) json_encode($payload));
        $response = app(Kernel::class)->handle($request);
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("Pl8WalkSeeder: {$method} answered {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 300));
        }
        $this->flagOn();
        $body = json_decode((string) $response->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /** Every flag of the walks below, and client ad review, in this throwaway database only. */
    private function flagOn(): void
    {
        Feature::flushCache();
        Feature::activate(ClientAdReviewEnabled::NAME);
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
