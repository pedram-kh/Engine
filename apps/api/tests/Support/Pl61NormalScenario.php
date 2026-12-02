<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Push\PushMessageFactory;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailable as MailableContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * PL-6.1 S10: one fixed story on a campaign, recorded as data: every response body, every mail (subject and text), every
 * in-app row, every chat line, every status, and the NUMBER OF QUERIES of each step.
 *
 * It uses only code that exists at the pushed tip `15e742e3` (plain route calls and factories, flags by name), so the
 * same file can run in a checkout of that commit. The golden file `tests/Fixtures/pl61-normal-golden.json` was recorded there.
 * A normal campaign, and a wave campaign with the hand-off flag off, must reproduce it.
 */
final class Pl61NormalScenario
{
    private const FOUR = ['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled'];

    /** @var array<string, string> */
    private static array $ulids = [];

    private static ?string $brandSlug = null;

    /**
     * @param  string  $flags  'off', 'four' or 'all'
     * @return array<string, mixed>
     */
    public static function run(TestCase $t, bool $wave, string $flags): array
    {
        self::$ulids = [];
        CarbonImmutable::setTestNow('2026-12-02 10:00:00');
        fake()->seed(20261202);
        // The mail text carries the application name; the golden file was recorded with the developer's `.env` ("Catalyst Engine"), CI has none.
        config(['app.name' => 'Catalyst Engine']);
        Mail::fake();

        $arm = static function () use ($flags): void {
            Feature::flushCache();
            $names = $flags === 'off' ? [] : self::FOUR;
            if ($flags === 'all') {
                $names[] = 'handoff_enabled';
            }
            try {
                Feature::activate('missing_creator_mails_enabled');
            } catch (\Throwable) {
            }
            foreach (['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled', 'handoff_enabled'] as $name) {
                try {
                    in_array($name, $names, true) ? Feature::activate($name) : Feature::deactivate($name);
                } catch (\Throwable) {
                    // A flag that does not exist at the old commit.
                }
            }
        };

        $agency = Agency::factory()->createOne(['name' => 'Bright Harbour']);
        $brand = Brand::factory()->forAgency($agency->id)->createOne(['name' => 'Bolt Food']);
        self::$brandSlug = $brand->slug;
        $factory = $wave ? Campaign::factory()->forWave() : Campaign::factory();
        $campaign = $factory->listed()->createOne(['agency_id' => $agency->id, 'brand_id' => $brand->id, 'name' => 'Spring wave', 'budget_currency' => 'EUR']);
        $admin = User::factory()->agencyAdmin($agency)->createOne(['name' => 'Ana Admin', 'email' => 'ana@example.test']);

        $people = [];
        foreach (['A' => 'de', 'B' => 'en', 'C' => 'fr', 'D' => 'en'] as $key => $lang) {
            $user = User::factory()->creator()->createOne(['name' => "Creator $key", 'email' => strtolower($key).'@example.test', 'preferred_language' => $lang]);
            $creator = CreatorFactory::new()->approved()->createOne(['user_id' => $user->id, 'display_name' => "Creator $key Lopez"]);
            AgencyCreatorRelation::factory()->createOne(['agency_id' => $agency->id, 'creator_id' => $creator->id]);
            $people[$key] = ['user' => $user, 'creator' => $creator];
        }
        $userKeys = [$admin->id => 'admin'] + array_combine(array_map(fn ($p) => $p['user']->id, $people), array_keys($people));

        $steps = [];
        $mailSeen = 0;
        $notifSeen = 0;
        $msgSeen = 0;

        $record = static function (string $name, \Closure $call) use (&$steps, &$mailSeen, &$notifSeen, &$msgSeen, $arm, $userKeys): void {
            $arm();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $call();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $mails = [];
            $all = [...Mail::queued(MailableContract::class)->all(), ...Mail::sent(MailableContract::class)->all()];
            foreach (array_slice($all, $mailSeen) as $m) {
                $mails[] = [
                    'class' => (new \ReflectionClass($m))->getShortName(),
                    'outcome' => $m->outcome ?? null,
                    'subject' => $m->envelope()->subject,
                    'text' => self::scrub(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $m->render())))),
                ];
            }
            $mailSeen = count($all);

            $notifs = [];
            foreach (DB::table('notifications')->orderBy('id')->offset($notifSeen)->limit(100)->get() as $row) {
                $data = json_decode((string) $row->data, true) ?? [];
                $push = null;
                try {
                    $message = app(PushMessageFactory::class)->make(NotificationType::from($row->type), User::query()->whereKey($row->recipient_user_id)->firstOrFail(), $data, $row->ulid);
                    $push = $message === null ? null : ['title' => $message->title, 'body' => $message->body, 'data' => self::norm($message->data)];
                } catch (\Throwable $e) {
                    $push = 'error:'.get_class($e);
                }
                $notifs[] = ['to' => $userKeys[$row->recipient_user_id] ?? '?', 'type' => $row->type, 'subject_type' => $row->subject_type, 'data' => self::norm($data), 'push' => $push];
                $notifSeen++;
            }

            $chat = [];
            foreach (DB::table('messages')->orderBy('id')->offset($msgSeen)->limit(100)->get() as $row) {
                $chat[] = ['kind' => $row->kind, 'role' => $row->sender_role, 'body' => $row->body, 'event' => $row->system_event_key ?? null];
                $msgSeen++;
            }

            $steps[$name] = [
                'status' => $response->getStatusCode(),
                'body' => self::norm($response->json()),
                'queries' => $queries,
                'mails' => $mails,
                'in_app' => $notifs,
                'chat' => $chat,
            ];
        };

        $agencyBase = "/api/v1/agencies/{$agency->ulid}/campaigns/{$campaign->ulid}";
        $offer = ['agreed_fee_minor_units' => 500_000, 'agreed_fee_currency' => 'EUR'];
        $assignmentOf = static fn (string $key): CampaignAssignment => CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $campaign->id)->where('creator_id', $people[$key]['creator']->id)->firstOrFail();

        // 1. A applies on the jobs board; the board and the detail before and after.
        $record('jobs_list_before', fn () => $t->actingAs($people['A']['user'])->getJson('/api/v1/creators/me/jobs'));
        $record('job_detail_before', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/jobs/{$campaign->ulid}"));
        $record('apply', fn () => $t->actingAs($people['A']['user'])->postJson("/api/v1/creators/me/jobs/{$campaign->ulid}/apply", []));
        $record('job_detail_applied', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/jobs/{$campaign->ulid}"));

        // 2. The agency accepts the application (an offer); the creator reads it.
        $application = CampaignApplication::query()->where('campaign_id', $campaign->id)->where('creator_id', $people['A']['creator']->id)->firstOrFail();
        $record('accept_application', fn () => $t->actingAs($admin)->postJson("$agencyBase/applications/{$application->ulid}/accept", $offer));
        $a = $assignmentOf('A');
        $record('creator_list', fn () => $t->actingAs($people['A']['user'])->getJson('/api/v1/creators/me/assignments'));
        $record('creator_detail', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/assignments/{$a->ulid}"));
        $record('job_detail_accepted', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/jobs/{$campaign->ulid}"));
        $record('jobs_list_accepted', fn () => $t->actingAs($people['A']['user'])->getJson('/api/v1/creators/me/jobs'));

        // 3. A accepts the invitation; the chat line; the agency writes, the creator reads.
        $record('creator_accept', fn () => $t->actingAs($people['A']['user'])->postJson("/api/v1/creators/me/assignments/{$a->ulid}/accept"));
        $record('creator_detail_after_accept', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/assignments/{$a->ulid}"));
        $record('agency_message_send', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments/{$a->ulid}/messages", ['body' => 'Welcome aboard']));
        $record('creator_messages', fn () => $t->actingAs($people['A']['user'])->getJson("/api/v1/creators/me/assignments/{$a->ulid}/messages"));
        $record('agency_assignments_list', fn () => $t->actingAs($admin)->getJson("$agencyBase/assignments"));

        // 4. B is invited directly, declines, is re-invited (the same row), and an invite to a live row is a no-op.
        $record('invite', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments", ['creator_id' => $people['B']['creator']->ulid] + $offer));
        $b = $assignmentOf('B');
        $record('creator_decline', fn () => $t->actingAs($people['B']['user'])->postJson("/api/v1/creators/me/assignments/{$b->ulid}/decline", []));
        $record('re_invite_after_decline', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments", ['creator_id' => $people['B']['creator']->ulid] + $offer));
        $record('invite_again_idempotent', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments", ['creator_id' => $people['B']['creator']->ulid] + $offer));

        // 5. C applies and is rejected.
        $record('apply_c', fn () => $t->actingAs($people['C']['user'])->postJson("/api/v1/creators/me/jobs/{$campaign->ulid}/apply", []));
        $appC = CampaignApplication::query()->where('campaign_id', $campaign->id)->where('creator_id', $people['C']['creator']->id)->firstOrFail();
        $record('reject_application', fn () => $t->actingAs($admin)->postJson("$agencyBase/applications/{$appC->ulid}/reject", []));
        $record('job_detail_rejected', fn () => $t->actingAs($people['C']['user'])->getJson("/api/v1/creators/me/jobs/{$campaign->ulid}"));

        // 6. D is invited, the row is cancelled by the erasure reason, and another invite changes nothing.
        $record('invite_d', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments", ['creator_id' => $people['D']['creator']->ulid] + $offer));
        $d = $assignmentOf('D');
        DB::table('campaign_assignments')->where('id', $d->id)->update(['status' => 'cancelled', 'cancelled_reason' => 'creator_account_erased']);
        $record('invite_after_erasure', fn () => $t->actingAs($admin)->postJson("$agencyBase/assignments", ['creator_id' => $people['D']['creator']->ulid] + $offer));

        // 7. The normal draft submit, the agency board and the agency card list: the same answers as before.
        $record('draft_submit', fn () => $t->actingAs($people['A']['user'])->postJson("/api/v1/creators/me/assignments/{$a->ulid}/drafts", []));
        $record('agency_board', fn () => $t->actingAs($admin)->getJson("$agencyBase/board"));

        // The rows the story leaves behind.
        $final = [];
        foreach (DB::table('campaign_assignments')->where('campaign_id', $campaign->id)->orderBy('id')->get() as $row) {
            $key = array_search($row->creator_id, array_map(fn ($p) => $p['creator']->id, $people), true);
            $final[$key] = ['status' => $row->status, 'cancelled_reason' => $row->cancelled_reason ?? null, 'fee' => $row->agreed_fee_minor_units, 'previously_declined' => (bool) ($row->previously_declined ?? false)];
        }
        $blocks = DB::table('creator_availability_blocks')->count();
        $audit = DB::table('audit_logs')->whereIn('action', ['assignment.invited', 'assignment.accepted', 'assignment.declined', 'assignment.re_invited', 'assignment.contracted', 'assignment.cancelled', 'campaign_application.accepted', 'campaign_application.rejected'])->orderBy('id')->pluck('action')->all();

        CarbonImmutable::setTestNow();

        $schema = [];
        foreach (['campaign_assignments', 'campaign_applications', 'creator_availability_blocks', 'messages', 'message_threads'] as $table) {
            $schema[$table] = [
                'columns' => Schema::getColumnListing($table),
                // Postgres only: an expression index (the messages full-text index, made by an older migration for that engine) lists no
                // columns and does not exist on sqlite; it is left out so one golden serves both engines.
                'indexes' => collect(Schema::getIndexes($table))->filter(fn ($i) => $i['columns'] !== [])->map(fn ($i) => ($i['primary'] ? 'primary' : $i['name']).':'.implode(',', $i['columns']))->sort()->values()->all(),
            ];
        }

        return ['steps' => $steps, 'final_rows' => $final, 'availability_blocks' => $blocks, 'audit_actions' => $audit, 'schema' => $schema];
    }

    /**
     * Every transition method of the machine that existed at `15e742e3`, tried from every status: what status it leads to, or "refused".
     *
     * @return array<string, array<string, string>>
     */
    public static function edges(): array
    {
        $methods = ['decline', 'counter', 'reinvite', 'reofferAfterDecline', 'accept', 'contract', 'startProducing', 'submitDraft', 'requestRevision', 'approve', 'rejectDraft', 'completeOnApproval', 'markPosted', 'verifyLive', 'manuallyVerify', 'returnForResubmit', 'holdPayment', 'releasePayment', 'cancel'];
        $agency = Agency::factory()->createOne();
        $brand = Brand::factory()->forAgency($agency->id)->createOne();
        $campaign = Campaign::factory()->listed()->createOne(['agency_id' => $agency->id, 'brand_id' => $brand->id]);
        $machine = app(CampaignAssignmentStateMachine::class);
        $out = [];
        foreach (AssignmentStatus::cases() as $status) {
            foreach ($methods as $method) {
                $creator = CreatorFactory::new()->approved()->createOne();
                $assignment = CampaignAssignment::factory()->createOne(['campaign_id' => $campaign->id, 'creator_id' => $creator->id, 'status' => $status->value]);
                $args = [];
                foreach ((new \ReflectionMethod($machine, $method))->getParameters() as $param) {
                    $type = (string) $param->getType();
                    $args[] = match (true) {
                        str_contains($type, 'CampaignAssignment') => $assignment,
                        str_contains($type, 'User') => null,
                        $type === 'int' => 100,
                        $type === 'string' => str_ends_with(strtolower($param->getName()), 'currency') ? 'EUR' : 'reason',
                        str_contains($type, 'string') => null,
                        str_contains($type, 'array') => str_starts_with($type, '?') ? null : [],
                        default => $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
                    };
                }
                try {
                    $result = $machine->{$method}(...$args);
                    $out[$status->value][$method] = $result->status->value;
                } catch (\Throwable $e) {
                    $out[$status->value][$method] = 'refused:'.(new \ReflectionClass($e))->getShortName();
                }
            }
        }

        return $out;
    }

    /** The brand slug in the golden file (recorded at `15e742e3`), turned into the same placeholder the run uses. */
    public static function scrubBrandSlug(string $text): string
    {
        return str_replace('saunders-ltd-90058', 'BRAND', $text);
    }

    /**
     * The board answers its automations in no stated order (no ORDER BY), so on Postgres the order follows the table's physical
     * layout, which depends on what ran before in the same database. The comparison therefore puts the automations in event
     * order and leaves out their own id and target column id (both are numbered by order of appearance); what each automation
     * does (event, action, enabled, condition) is still compared. Applied to the run and to the golden file alike.
     */
    public static function canonicalBoard(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::canonicalBoard(...), $value);
        if (array_is_list($value)) {
            $slots = array_keys(array_filter($value, static fn ($v): bool => is_array($v) && ($v['type'] ?? null) === 'board_automations'));
            $items = array_map(static function (int $i) use ($value): array {
                $item = $value[$i];
                $item['id'] = 'AUTOMATION';
                unset($item['attributes']['target_column_id']);

                return $item;
            }, $slots);
            usort($items, static fn (array $a, array $b): int => strcmp((string) ($a['attributes']['event_key'] ?? ''), (string) ($b['attributes']['event_key'] ?? '')));
            foreach ($slots as $n => $slot) {
                $value[$slot] = $items[$n];
            }
        }

        return $value;
    }

    /** @param  mixed  $value */
    private static function norm($value, ?string $key = null): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                // The campaign type is the one thing a wave campaign legitimately shows differently.
                if ($k === 'campaign_type') {
                    continue;
                }
                $out[$k] = self::norm($v, is_string($k) ? $k : $key);
            }

            return $out;
        }
        if (is_int($value) && $key !== null && ($key === 'id' || str_ends_with($key, '_id'))) {
            return 'N';
        }
        if (is_string($value)) {
            return self::scrub($value);
        }

        return $value;
    }

    private static function scrub(string $text): string
    {
        $text = preg_replace_callback('/\b[0-9A-HJKMNP-TV-Z]{26}\b/', static function (array $m): string {
            return self::$ulids[$m[0]] ??= 'ULID'.(count(self::$ulids) + 1);
        }, $text) ?? $text;
        $text = preg_replace('/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})?/', 'TS', $text) ?? $text;

        // The brand factory makes its slug with `fake()->unique()`, whose memory lasts for the whole test process, so the slug
        // depends on what ran before (whole-suite order). It shows in the logo path and the website address; it is not compared.
        if (self::$brandSlug !== null) {
            $text = str_replace(self::$brandSlug, 'BRAND', $text);
        }

        return preg_replace('/\?X-Amz-[^"\s]*/', '?SIGNED', $text) ?? $text;
    }
}
