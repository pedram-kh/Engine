<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Database\Seeders\Support\OnboardingScenes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use RuntimeException;

/**
 * PL-6X.1 walk data, on top of the PL-6.3 walk (which it runs first). Throwaway databases only: it refuses the databases named
 * "catalyst" and "catalyst_demo" and any environment but local and testing. Every state is made by the product's own calls.
 *
 * What the walk finds:
 * - Questionnaire, three states, one per brand: UNSENT (Bolt Snacks, Dora), SENT AND HALF ANSWERED (Bolt Food: Anna answered most
 *   of the required questions, Ben two of them, so the two can meet in an autosave conflict) and SUBMITTED (the other agency's brand, Ines).
 * - Creators: EMIL has a voice take (WAV) on a hook slot and another beside his video on his first block (both files on one block); HANA's card is in editing ("In edits"), so her extras and notes are closed; FILIP (submitted) has four extra files on his first script; NORA has 30 extra
 *   files on her first script (the most a script takes: the next one is refused).
 * Undo with {@see Pl6x1WalkCleanupSeeder} (BEFORE the PL-6.3 clean-up).
 */
final class Pl6x1WalkSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Pl6x1WalkSeeder is only allowed in local and testing environments.');
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            throw new RuntimeException('Pl6x1WalkSeeder never runs against the databases named "catalyst" or "catalyst_demo".');
        }

        $this->call(Pl63WalkSeeder::class);

        if (DB::table('brand_questionnaires')->exists() || DB::table('footage_extras')->exists()) {
            $this->say('PL-6X.1 walk data is already there.');

            return;
        }

        Feature::flushCache();
        Feature::activate(ClientOnboardingEnabled::NAME);
        $scenes = new OnboardingScenes;

        $agencyA = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_A_SLUG)->firstOrFail();
        $agencyB = Agency::query()->where('slug', Pl32WalkSeeder::AGENCY_B_SLUG)->firstOrFail();
        $adminA = User::query()->where('email', Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
        $adminB = User::query()->where('email', Pl32WalkSeeder::B_ADMIN_EMAIL)->firstOrFail();
        $bolt = Brand::query()->withoutGlobalScopes()->where('agency_id', $agencyA->id)->where('name', 'Bolt Food')->firstOrFail();
        $brandB = Brand::query()->withoutGlobalScopes()->where('agency_id', $agencyB->id)->orderBy('id')->firstOrFail();

        // Half answered: Bolt Food, Anna and Ben. Submitted: the other agency's brand, Ines. Unsent: Bolt Snacks (nothing to do).
        $scenes->half($agencyA, $bolt, $adminA, $this->person($bolt, Pl42WalkSeeder::ANNA), $this->person($bolt, Pl42WalkSeeder::BEN));
        $scenes->submitted($agencyB, $brandB, $adminB, $this->person($brandB, Pl42WalkSeeder::INES));

        $scenes->audioOnSlot($this->creator('emil'));
        $scenes->extras($this->creator('filip'), 4);
        $scenes->extras($this->creator('nora'), 30);
        // A1: Emil's FIRST block (the hook with the video from the PL-6.3 walk) gets a voice take too: one block, two files.
        $scenes->voiceBesideVideo($this->creator('emil'));
        // Hana (footage approved) gets two extra files, then her card moves to "In edits": editing has started, so her extras and notes are closed.
        $hana = $this->creator('hana');
        $scenes->extras($hana, 2);
        $this->startEditing($hana['assignment']);

        $this->say('PL-6X.1 walk data: questionnaire UNSENT (Bolt Snacks), SENT AND HALF ANSWERED (Bolt Food, Anna and Ben), SUBMITTED (the other agency, Ines); Emil a voice take on a hook AND one beside his video on his first block; Hana in editing (extras and notes closed); Filip four extra files; Nora 30 extra files. Every account uses the walk password.');
    }

    private function person(Brand $brand, string $email): ClientPerson
    {
        return ClientPerson::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->where('email_normalized', mb_strtolower($email))->firstOrFail();
    }

    /** @return array{user: User, creator: Creator, assignment: string} */
    private function creator(string $local): array
    {
        $user = User::query()->where('email', $local.Pl32WalkSeeder::DOMAIN)->firstOrFail();
        $creator = Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $creator->id)->whereIn('id', DB::table('handoff_briefs')->select('assignment_id'))->orderByDesc('id')->firstOrFail();

        return ['user' => $user, 'creator' => $creator, 'assignment' => (string) $assignment->ulid];
    }

    /**
     * The card moves to the "In edits" column, so extras and notes close. PL-7.2 walk fix B2: by the product's own move for "editing
     * started" ({@see WaveCreatorBoardRules::toInEdits()}, under the wave lock, as a claim or an assignment does it), which records
     * the move and the column it came from. It was a direct write of the card's column, with no move recorded: a state the product
     * never makes, and the reason a give-back left this card in In edits on Pedram's walk (the return reads that move).
     */
    private function startEditing(string $assignmentUlid): void
    {
        $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('ulid', $assignmentUlid)->firstOrFail();
        $slotId = DB::table('handoff_briefs')->where('assignment_id', $assignment->id)->orderByDesc('id')->value('wave_creator_id');
        $slot = WaveCreator::query()->withoutGlobalScopes()->whereKey($slotId)->firstOrFail();
        DB::transaction(function () use ($slot): void {
            $wave = Wave::query()->withoutGlobalScopes()->whereKey($slot->wave_id)->lockForUpdate()->firstOrFail();
            WaveCreatorBoardRules::toInEdits($wave, $slot, null);
        });
        $card = BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $assignment->id)->firstOrFail();
        if ($card->column?->stage_key !== 'in_edits') {
            throw new RuntimeException('Pl6x1WalkSeeder: the card did not reach "In edits".');
        }
    }

    private function say(string $message): void
    {
        if ((new \ReflectionProperty($this, 'command'))->isInitialized($this)) {
            $this->command->info($message);
        }
    }
}
