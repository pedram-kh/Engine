<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;

/**
 * PL-8X walk: the waves of the Progress view (l to r, and the start of the browser spec), used by {@see Pl8WalkSeeder}. Built by the
 * product's own calls like a to k. Every wave but q has its Strategy finished, so the amber step is where the wave really is.
 *
 * @phpstan-type Walker array{wave: Wave, job: EditingJob|null, slot: WaveCreator, script: WaveScript|null, creator: \App\Modules\Creators\Models\Creator, user: User, assignment: string}
 */
trait Pl8xWalkWaves
{
    /** The browser spec's wave: one creator, three ads in the agency's first review, no round yet. */
    public const string PROGRESS_WAVE = 'Progress Wave';

    private function progressStart(): void
    {
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave(self::PROGRESS_WAVE);
        $this->walker('review', $campaign, $wave, 'xena', 'Xena Start');
    }

    private function progressStates(): void
    {
        $anna = $this->person(self::ANNA);

        // l. Creators at different steps. Lola was agreed late and has no script yet, so the amber step is Scripts; one creator
        // declined after the brief and one was not selected: both count nowhere.
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk l · creators at different steps');
        foreach (['approved' => ['lea', 'Lea Approved'], 'review' => ['leon', 'Leon Review'], 'submitted' => ['lina', 'Lina Footage'],
            'confirmed' => ['lotte', 'Lotte Filming'], 'scripted' => ['luca', 'Luca Scripted'], 'agreed' => ['lola', 'Lola Late']] as $stage => [$local, $name]) {
            $this->walker($stage, $campaign, $wave, $local, $name);
        }
        $liam = $this->walker('briefed', $campaign, $wave, 'liam', 'Liam Declined');
        $this->request($liam['user'], 'POST', "/api/v1/creators/me/assignments/{$liam['assignment']}/brief/decline", ['reason' => 'I am away that week.']);
        $lisa = $this->walker('added', $campaign, $wave, 'lisa', 'Lisa Notselected');
        $this->request($this->admin, 'POST', $this->strategyUrl($wave, "creators/{$lisa['slot']->ulid}/not-selected"), []);

        // m. The sketch's picture: two agency rounds closed, client round 1 closed, client round 2 open with the editor.
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk m · two rounds and an open one');
        $job = $this->jobOf($this->walker('review', $campaign, $wave, 'mila', 'Mila Rounds'));
        $this->agencyRound($job, [0, 1]);
        $this->agencyRound($job, [1]);
        $this->approveRest($job);
        $batch = $this->send($wave, $job->ulid, 'm · Spring ads', true, null);
        $this->clientRound($anna, $job, $batch);
        $this->clientChanges($anna, $batch);
        $this->sendToEditor($batch);

        // n. Seven rounds: five curves are drawn, the two oldest fold into "+ 2 earlier rounds".
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk n · many rounds');
        $job = $this->jobOf($this->walker('review', $campaign, $wave, 'nela', 'Nela Rounds'));
        for ($i = 0; $i < 4; $i++) {
            $this->agencyRound($job, [0]);
        }
        $this->approveRest($job);
        $batch = $this->send($wave, $job->ulid, 'n · many rounds', true, null);
        $this->clientRound($anna, $job, $batch);
        $this->clientRound($anna, $job, $batch);
        $this->clientChanges($anna, $batch);

        // o. Three creators, each in a batch of their own: one answered (waits for Send to editor), one with the client, one withdrawn.
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk o · three batches');
        $own = fn (string $what, string $local, string $name): string => $this->send($wave, $this->jobOf($this->walker('approved', $campaign, $wave, $local, $name))->ulid, "o · {$what}", true, null);
        $answered = $own('answered', 'oda', 'Oda First');
        $own('with the client', 'otis', 'Otis Second');
        $withdrawn = $own('withdrawn', 'olga', 'Olga Third');
        $this->clientChanges($anna, $answered);
        $this->request($this->admin, 'POST', "{$this->base}/client-batches/{$withdrawn}/withdraw", []);

        // p. Every ad approved, then the words of hook A change and the agency sends the update: no round, no curve (ruling R8). The
        // agency looks at the clip again, so what is left is one ad back in its review.
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk p · hook words changed, no round');
        $petra = $this->walker('approved', $campaign, $wave, 'petra', 'Petra Words');
        $this->p73->changeHook($this->brand, $wave, $this->admin, $petra['slot'], 0);
        app(HandoffSendService::class)->update($this->brand, $wave, $this->agency, $this->admin, $petra['slot']->ulid);
        $this->flagOn();
        $this->p73->adIds($this->edna, $this->base, $this->jobOf($petra));
        $this->p73->approveClips($wave, $this->admin, $petra);

        // r. An agency round inside a client round: the agency sent the client's fix back to the editor, so both are open.
        ['campaign' => $campaign, 'wave' => $wave] = $this->progressWave('Walk r · a round inside a round');
        $job = $this->jobOf($this->walker('approved', $campaign, $wave, 'rita', 'Rita Inside'));
        $batch = $this->send($wave, $job->ulid, 'r · a round inside a round', true, null);
        $this->clientChanges($anna, $batch);
        $this->sendToEditor($batch);
        $this->fix($job);
        $this->breathe();
        $this->p73->decide($this->admin, $this->base, $this->p73->current($this->edna, $this->base, $job)[0], 'changes', 'The price is still too late.');

        // q. A wave just created: nothing done.
        $this->breathe();
        $this->p73->emptyWave($this->agency, $this->brand, $this->admin, $this->base, 'Walk q · just created', 'Bolt Food Walk q · just created');
        $this->flagOn();

        $this->say('PL-8X walk waves: l (creators at different steps), m (two agency rounds, client round 2 open), n (seven rounds), o (three batches, one withdrawn), p (hook words changed, no round), q (just created), r (an agency round inside a client round).');
    }

    /** @return array{campaign: Campaign, wave: Wave} a new wave of Bolt Food whose Strategy is finished, with no creator yet */
    private function progressWave(string $name): array
    {
        $this->breathe();
        $w = $this->p73->emptyWave($this->agency, $this->brand, $this->admin, $this->base, $name, 'Bolt Food '.$name);
        $wave = $w['wave'];
        $sk = (string) WaveMarket::withoutGlobalScopes()->where('wave_id', $wave->id)->where('code', 'SK')->value('ulid');
        $call = fn (string $method, string $path, array $body = []): array => $this->request($this->admin, $method, $this->strategyUrl($wave, $path), $body);
        $usp = (string) $call('POST', 'usps', ['title' => 'Free first delivery', 'explainer' => 'The first order comes free.', 'creative_angle' => 'Lunch at the desk', 'copy_seed' => 'Free first delivery'])['data']['id'];
        $persona = (string) $call('POST', 'personas', ['market' => $sk, 'title' => 'The office lunch organiser', 'name' => 'Zuzana', 'pronoun' => 'she'])['data']['id'];
        $call('PUT', 'matrix/cells', ['market' => $sk, 'cells' => [['persona' => $persona, 'usp' => $usp, 'level' => 'priority', 'rationale' => 'One order for the whole floor.', 'message_line' => 'Lunch for everyone, free delivery.']]]);
        $concept = (string) $call('POST', 'concepts', ['market' => $sk, 'persona' => $persona, 'title' => 'One order'])['data']['id'];
        $call('POST', "concepts/{$concept}/send");
        $call('POST', "concepts/{$concept}/decision", ['status' => 'approved', 'reason' => 'The client said yes by phone (walk data).']);
        $call('PUT', 'completions/usps');
        $call('PUT', "completions/personas?market={$sk}");
        $call('PUT', "completions/matrix?market={$sk}");

        return $w;
    }

    private function strategyUrl(Wave $wave, string $path): string
    {
        return "/api/v1/agencies/{$this->agency->ulid}/brands/{$this->brand->ulid}/waves/{$wave->ulid}/strategy/{$path}";
    }

    /** @return Walker */
    private function walker(string $stage, Campaign $campaign, Wave $wave, string $local, string $name): array
    {
        $this->breathe();
        $c = $this->p73->creatorUpTo($stage, $this->agency, $this->brand, $this->admin, $this->edna, $this->base, $campaign, $wave, $local, $name);
        $this->flagOn();

        return $c;
    }

    /** @param  Walker  $c */
    private function jobOf(array $c): EditingJob
    {
        return $c['job'] ?? throw new \RuntimeException('Pl8WalkSeeder: that creator has no editing job yet.');
    }

    /**
     * The agency sends these ads (positions) back, Edna uploads a new version of each and resubmits.
     *
     * @param  list<int>  $which
     */
    private function agencyRound(EditingJob $job, array $which): void
    {
        $this->breathe();
        $ads = $this->p73->current($this->edna, $this->base, $job);
        foreach ($which as $i) {
            $this->p73->decide($this->admin, $this->base, $ads[$i], 'changes', 'Make the opening faster.');
        }
        $this->fix($job);
    }

    /** Edna uploads a new version of every ad that was sent back and resubmits. */
    private function fix(EditingJob $job): void
    {
        $this->breathe();
        $page = $this->request($this->edna, 'GET', "{$this->base}/jobs/{$job->ulid}/ads", []);
        foreach ($page['data']['ads'] as $ad) {
            if ($ad['state'] === 'changes_requested') {
                $this->p73->upload($this->edna, $this->base, (string) $ad['id'], Pl73WalkSeeder::V2, 20_000);
            }
        }
        $this->request($this->edna, 'POST', "{$this->base}/jobs/{$job->ulid}/resubmit", []);
    }

    /** The agency approves every ad that waits for its decision. */
    private function approveRest(EditingJob $job): void
    {
        $this->breathe();
        $page = $this->request($this->edna, 'GET', "{$this->base}/jobs/{$job->ulid}/ads", []);
        foreach ($page['data']['ads'] as $ad) {
            if ($ad['state'] === 'in_review') {
                $this->p73->decide($this->admin, $this->base, ['ad' => (string) $ad['id'], 'version' => (string) $ad['current_version']], 'approve');
            }
        }
    }

    /** The brand asks for changes on the first ad of the current sending, approves the rest and submits. */
    private function clientChanges(ClientPerson $anna, string $batch): void
    {
        foreach ($this->items($batch) as $i => $item) {
            $this->decide($anna, $item, $i === 0 ? 'changes_requested' : 'approved', $i === 0 ? 'Show the price sooner.' : null);
        }
        $this->submit($anna, $batch);
    }

    /** One whole client round: changes, to the editor, a new version, approved by the agency, sent again. */
    private function clientRound(ClientPerson $anna, EditingJob $job, string $batch): void
    {
        $this->clientChanges($anna, $batch);
        $this->sendToEditor($batch);
        $this->fix($job);
        $this->approveRest($job);
        $this->request($this->admin, 'POST', "{$this->base}/client-batches/{$batch}/send-again", []);
    }
}
