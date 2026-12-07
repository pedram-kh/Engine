<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Question;
use App\Modules\Portal\Questionnaire\QuestionnaireDefinition;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireFiles;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\ClientFiles;
use App\Modules\Portal\Services\ClientTeamService;
use App\Modules\Portal\Services\FileRequestService;
use App\Modules\Strategy\Footage\FootageCreatorService;
use App\Modules\Strategy\Footage\FootageExtras;
use Closure;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PL-6X.1: the scenes both the walk seeder and the staging seed make, by the product's OWN calls (the services the app calls), never by
 * writing rows. Parts of a file reach the store by `$put` (a real HTTP PUT on a walk or staging machine; the in-memory store in tests).
 */
final class OnboardingScenes
{
    /** Tests replace how a part reaches the store: `fn (string $url, string $bytes): void`. */
    public static ?Closure $put = null;

    /** @param  ?Closure(string): string  $email  the address of the example contact in an answer (the staging seed gives the operator's pattern) */
    public function __construct(private readonly ?Closure $email = null) {}

    /** The questionnaire sent, nobody has answered yet. */
    public function sent(Agency $agency, Brand $brand, User $admin): void
    {
        $this->inAgency($agency, fn () => app(QuestionnaireService::class)->send($agency, $brand, $admin));
    }

    /**
     * Sent, and about half of the required questions answered: the first person answers most, the second person answers two (so the
     * agency's page shows two people, and an autosave conflict can be tried between them).
     */
    public function half(Agency $agency, Brand $brand, User $admin, ClientPerson $first, ClientPerson $second): void
    {
        $this->inAgency($agency, fn () => $this->halfIn($agency, $brand, $admin, $first, $second));
    }

    /** Sent, every required question answered (files by the real flow), and submitted. */
    public function submitted(Agency $agency, Brand $brand, User $admin, ClientPerson $person): void
    {
        $this->inAgency($agency, fn () => $this->submittedIn($agency, $brand, $admin, $person));
    }

    /**
     * PL-6X.2: what the Team and Files pages show, by the product's OWN services: one colleague added by `$inviter` (a client person), two
     * client files, one open and one fulfilled file request. The fulfilled request is answered by the first file.
     *
     * @param  string  $colleagueEmail  the address of the colleague the client adds
     */
    public function clientPages(Agency $agency, Brand $brand, User $admin, ClientPerson $inviter, string $colleagueEmail): void
    {
        $this->team($agency, $inviter, $colleagueEmail);
        $this->filesAndRequests($agency, $brand, $admin, $inviter);
    }

    /** PL-6X.2: `$inviter` (a client person) adds one colleague, by the team service. */
    public function team(Agency $agency, ClientPerson $inviter, string $colleagueEmail): void
    {
        $this->inAgency($agency, fn () => app(ClientTeamService::class)->invite($inviter, 'Added Colleague', $colleagueEmail));
    }

    /** PL-6X.2: two Client files sent by `$uploader` and two file requests, one open and one answered by the first file. */
    public function filesAndRequests(Agency $agency, Brand $brand, User $admin, ClientPerson $uploader): void
    {
        $this->inAgency($agency, function () use ($agency, $brand, $admin, $uploader): void {
            $requests = app(FileRequestService::class);
            $fulfilled = $requests->create($agency, $brand, $admin, 'Price list');
            $requests->create($agency, $brand, $admin, 'Product photos');
            $this->filesUpload($uploader, 'price-list.pdf', 'application/pdf', WalkBytes::pdf(), $fulfilled->ulid);
            $this->filesUpload($uploader, 'campaign-photo.jpg', 'image/jpeg', WalkBytes::jpg());
        });
    }

    /**
     * PL-6X.2 (staging, B6): one file WITH a note (the Files page's "Add a note for your agency"), and one request answered by TWO files
     * (the first fulfils it, the second is "Add another file"). Real calls, as the client person.
     */
    public function noteAndTwoFiles(Agency $agency, Brand $brand, User $admin, ClientPerson $uploader): void
    {
        $this->inAgency($agency, function () use ($agency, $brand, $admin, $uploader): void {
            $request = app(FileRequestService::class)->create($agency, $brand, $admin, 'Brand photos');
            $this->filesUpload($uploader, 'brand-photo-1.jpg', 'image/jpeg', WalkBytes::jpg(), $request->ulid);
            $this->filesUpload($uploader, 'brand-photo-2.jpg', 'image/jpeg', WalkBytes::jpg(), $request->ulid);
            $this->filesUpload($uploader, 'logo-notes.pdf', 'application/pdf', WalkBytes::pdf(), null, 'This is the logo on a white background; the dark one follows next week.');
        });
    }

    /** One Client file through the real three calls. */
    public function clientFile(ClientPerson $person, string $question): void
    {
        $bytes = WalkBytes::pdf();
        $files = app(QuestionnaireFiles::class);
        $start = $files->start($person, $question, 'brand-guidelines.pdf', strlen($bytes), 'application/pdf');
        $parts = $files->signParts($person, $start['upload'], range(1, (int) $start['part_count']))['parts'];
        foreach ($parts as $part) {
            $this->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $files->complete($person, $start['upload']);
    }

    /**
     * One voice take on the first hook slot that has no clip yet (audio is allowed on hook and line slots).
     *
     * @param  array{user: User, creator: Creator, assignment: string}  $c
     */
    public function audioOnSlot(array $c): void
    {
        $svc = app(FootageCreatorService::class);
        $slot = null;
        foreach ($svc->view($c['creator'], $c['assignment'])['slots'] as $s) {
            if (($s['kind'] ?? null) !== 'broll' && $s['state'] === 'empty') {
                $slot = $s;
                break;
            }
        }
        if ($slot === null) {
            throw new RuntimeException('OnboardingScenes: no empty hook or line slot for the voice take.');
        }
        $this->voiceTake($c, $slot['id']);
    }

    /**
     * A1: a voice take (WAV) on a block that ALREADY has a video: the first hook or line with a video and no voice file yet, so the
     * block holds both files side by side.
     *
     * @param  array{user: User, creator: Creator, assignment: string}  $c
     */
    public function voiceBesideVideo(array $c): void
    {
        foreach (app(FootageCreatorService::class)->view($c['creator'], $c['assignment'])['slots'] as $s) {
            if (($s['kind'] ?? null) !== 'broll' && ($s['video']['state'] ?? 'empty') !== 'empty' && ($s['voice'] ?? null) === null) {
                $this->voiceTake($c, $s['id']);

                return;
            }
        }
        throw new RuntimeException('OnboardingScenes: no hook or line with a video and no voice file yet.');
    }

    /**
     * Extra files on the first script: `$count` files, a mix of photo, audio and (the first) a note.
     *
     * @param  array{user: User, creator: Creator, assignment: string}  $c
     */
    public function extras(array $c, int $count): void
    {
        $extras = app(FootageExtras::class);
        $creatorService = app(FootageCreatorService::class);
        $scriptUlid = (string) ($creatorService->view($c['creator'], $c['assignment'])['extras']['scripts'][0]['id'] ?? '');
        if ($scriptUlid === '') {
            throw new RuntimeException('OnboardingScenes: the creator has no script to add extra files to.');
        }
        $kinds = [
            ['jpg', 'photo-%d.jpg', 'image/jpeg', WalkBytes::jpg()],
            ['wav', 'voice-%d.wav', 'audio/wav', WalkBytes::wav()],
            ['mp3', 'voice-%d.mp3', 'audio/mpeg', WalkBytes::mp3()],
            ['m4a', 'voice-%d.m4a', 'audio/mp4', WalkBytes::m4a()],
        ];
        for ($i = 1; $i <= $count; $i++) {
            [, $name, $mime, $bytes] = $kinds[$i % count($kinds)];
            $start = $extras->start($c['creator'], $c['user'], $c['assignment'], $scriptUlid, [
                'size' => strlen($bytes), 'filename' => sprintf($name, $i), 'mime' => $mime, 'note' => $i === 1 ? 'The product on the kitchen counter, morning light.' : null,
            ]);
            foreach ($extras->signParts($c['creator'], $c['assignment'], $start['extra'], range(1, (int) $start['part_count']))['parts'] as $part) {
                $this->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
            }
            $extras->complete($c['creator'], $c['user'], $c['assignment'], $start['extra']);
        }
    }

    /** @return array<string, mixed> a valid value for any question that is not answered with files */
    public function valueFor(Question $q): array
    {
        return match ($q->kind) {
            'people' => ['rows' => [['name' => 'Pat Example', 'role' => 'Marketing', 'email' => $this->email === null ? 'pat@client.example.test' : ($this->email)('answer-contact')]]],
            'single', 'multi' => ['choice' => [$q->options[0]]] + ($q->details === [] ? [] : ['detail' => $q->details[0]]),
            'number' => ['number' => 10],
            'text' => ['text' => 'Plain answer'],
            'link' => ['url' => 'https://example.test/a'],
            'rows' => ['rows' => [array_map(static fn (string $f): string => str_starts_with($f, 'url_') ? 'https://example.test/p' : 'Item', array_combine(array_keys($q->fields), array_keys($q->fields)))]],
            default => [],
        };
    }

    public function putPart(string $url, string $bytes): void
    {
        if (self::$put !== null) {
            (self::$put)($url, $bytes);

            return;
        }
        $r = Http::withBody($bytes, 'application/octet-stream')->put($url);
        if (! $r->successful()) {
            throw new RuntimeException('OnboardingScenes: the store refused a part ('.$r->status().').');
        }
    }

    /** One Files-page upload through the real three calls (start, parts, complete), optionally for a request. */
    private function filesUpload(ClientPerson $person, string $name, string $mime, string $bytes, ?string $requestUlid = null, ?string $note = null): void
    {
        $files = app(ClientFiles::class);
        $start = $files->start($person, $name, strlen($bytes), $mime, $requestUlid);
        foreach ($files->signParts($person, $start['upload'], range(1, (int) $start['part_count']))['parts'] as $part) {
            $this->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $files->complete($person, $start['upload'], $note);
    }

    /** @param  array{user: User, creator: Creator, assignment: string}  $c */
    private function voiceTake(array $c, string $block): void
    {
        $svc = app(FootageCreatorService::class);
        $bytes = WalkBytes::wav();
        $start = $svc->start($c['creator'], $c['user'], $c['assignment'], $block, ['size' => strlen($bytes), 'filename' => 'voice-take.wav', 'mime' => 'audio/wav']);
        foreach ($svc->signParts($c['creator'], $c['assignment'], $start['clip'], range(1, (int) $start['part_count']))['parts'] as $part) {
            $this->putPart($part['url'], substr($bytes, ($part['number'] - 1) * (int) $start['part_bytes'], (int) $part['bytes']));
        }
        $svc->complete($c['creator'], $c['user'], $c['assignment'], $start['clip']);
    }

    /**
     * What a request does: the agency's own rows are visible while the closure runs.
     *
     * @param  Closure(): mixed  $do
     */
    private function inAgency(Agency $agency, Closure $do): void
    {
        app(TenancyContext::class)->runAs($agency->id, $do);
    }

    private function halfIn(Agency $agency, Brand $brand, User $admin, ClientPerson $first, ClientPerson $second): void
    {
        $this->sent($agency, $brand, $admin);
        $service = app(QuestionnaireService::class);
        $required = array_values(array_filter(QuestionnaireDefinition::questions(), static fn (Question $q): bool => $q->required && $q->kind !== 'file' && ! $q->takesFiles()));
        $take = intdiv(count($required), 2);
        foreach ($required as $i => $q) {
            $service->answer($i < 2 ? $second : $first, $q->key, $this->valueFor($q), 0);
            if ($i + 1 >= $take) {
                break;
            }
        }
    }

    private function submittedIn(Agency $agency, Brand $brand, User $admin, ClientPerson $person): void
    {
        $this->sent($agency, $brand, $admin);
        $service = app(QuestionnaireService::class);
        foreach (QuestionnaireDefinition::questions() as $q) {
            if (! $q->required) {
                continue;
            }
            if ($q->kind === 'file') {
                $this->clientFile($person, $q->key);

                continue;
            }
            $service->answer($person, $q->key, $this->valueFor($q), 0);
            if ($q->takesFiles()) {
                $this->clientFile($person, $q->key);
            }
        }
        $service->submit($person);
    }
}
