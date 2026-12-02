<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Pl32WalkSeeder;
use Database\Seeders\Pl61WalkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\Support\StrategyFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S12: the walk seeder writes every state the walk needs by calling the product's own endpoints; it is idempotent, and the
 * creators can sign in. Run on throwaway databases only (the seeder refuses the database named "catalyst").
 */

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('media');
});

function walk61(): array
{
    $agency = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
    $brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
    $wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
    $campaign = Campaign::query()->withoutGlobalScopes()->findOrFail($wave->campaign_id);
    $row = static function (string $local) use ($campaign): ?object {
        return DB::table('campaign_assignments')->where('campaign_id', $campaign->id)
            ->whereIn('creator_id', DB::table('creators')->whereIn('user_id', DB::table('users')->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->select('id'))->first();
    };

    return compact('agency', 'brand', 'wave', 'campaign', 'row');
}

it('seeds every state the walk needs', function (): void {
    $this->seed(Pl61WalkSeeder::class);
    ['campaign' => $campaign, 'row' => $row] = walk61();
    $marker = fn (string $local): AssignmentCandidateMarker => AssignmentCandidateMarker::query()->where('assignment_id', $row($local)->id)->firstOrFail();

    expect($row('tomas')->status)->toBe('invited')->and(AssignmentCandidateMarker::query()->where('assignment_id', $row('tomas')->id)->exists())->toBeFalse()
        ->and($row('nina')->status)->toBeIn(['accepted', 'contracted'])->and((bool) $marker('nina')->hidden)->toBeFalse()
        ->and($row('astrid')->status)->toBeIn(['accepted', 'contracted'])->and((bool) $marker('astrid')->hidden)->toBeTrue()->and($marker('astrid')->revealed_at)->toBeNull()
        ->and($row('jana')->status)->toBe('declined')
        ->and(DB::table('campaign_applications')->where('campaign_id', $campaign->id)->where('status', 'pending')->count())->toBe(2)
        ->and(DB::table('wave_client_answers')->where('subject_kind', 'creator')->where('status', 'approved')->count())->toBe(1);

    $martinCard = BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $row('martin')->id)->firstOrFail();
    expect($martinCard->column()->withoutGlobalScopes()->firstOrFail()->stage_key)->toBe('filming');

    $normal = Campaign::query()->withoutGlobalScopes()->where('name', Pl61WalkSeeder::NORMAL_CAMPAIGN)->firstOrFail();
    expect($normal->isForWave())->toBeFalse()
        ->and(CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $normal->id)->where('status', 'invited')->count())->toBe(2)
        ->and(AssignmentCandidateMarker::query()->count())->toBe(2);
});

it('is idempotent and every creator can sign in', function (): void {
    $this->seed(Pl61WalkSeeder::class);
    $counts = fn () => [DB::table('campaign_assignments')->count(), DB::table('campaigns')->count(), DB::table('users')->count(), DB::table('assignment_candidate_markers')->count()];
    $before = $counts();
    $this->seed(Pl61WalkSeeder::class);

    expect($counts())->toBe($before);
    foreach (['lucia', 'martin', 'katarina', 'tomas', 'jana', 'astrid', 'nina'] as $local) {
        $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
        expect(Hash::check(Pl32WalkSeeder::PASSWORD, $user->password))->toBeTrue($local);
    }
});

it('the states behave as the walk expects: refused for pending, Filming; allowed for invited, accepted, silent applicant, client-approved', function (): void {
    $this->seed(Pl61WalkSeeder::class);
    ['agency' => $agency, 'brand' => $brand, 'wave' => $wave, 'row' => $row] = walk61();
    $admin = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
    $slotOf = fn (string $local) => DB::table('wave_creators')->where('wave_id', $wave->id)
        ->whereIn('creator_id', DB::table('creators')->whereIn('user_id', DB::table('users')->where('email', $local.Pl32WalkSeeder::DOMAIN)->select('id'))->select('id'))->value('ulid');
    $post = function (string $local, array $body = []) use ($agency, $brand, $wave, $admin, $slotOf) {
        Pl61Fixtures::allFlags();

        return Pl61Current::test()->actingAs($admin)->postJson(StrategyFixtures::url($agency, $brand, $wave, 'creators/'.$slotOf($local).'/not-selected'), $body);
    };

    $post('martin')->assertStatus(422)->assertJsonPath('errors.0.code', 'not_selected.in_work');
    $post('katarina')->assertStatus(422);
    $post('tomas')->assertOk();
    $post('nina')->assertOk();
    $post('astrid')->assertOk();
    $post('lucia')->assertStatus(422)->assertJsonPath('errors.0.code', 'not_selected.needs_confirmation');
    $post('lucia', ['confirm_client_approved' => true])->assertOk();
    expect(DB::table('campaign_assignments')->where('cancelled_reason', 'not_selected')->count())->toBe(4)
        ->and($row('martin')->status)->not->toBe('cancelled');
});
