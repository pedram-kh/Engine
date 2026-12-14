<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Validation\ValidationException;

/**
 * What the person who asked chose for this one run (PL-9.2). `product` is a text that person typed, `speaker` says something about a creator:
 * neither is written on the run's line. They travel in the job, which is stored encrypted, and are gone when it is done.
 */
final readonly class Asked
{
    public const WOMAN = 'woman';

    public const MAN = 'man';

    /** Ruling T1: "not said". The model is told to avoid forms that show a gender, and the draft says that nobody told it. */
    public const NOT_SAID = 'not_said';

    public const SPEAKERS = [self::WOMAN, self::MAN, self::NOT_SAID];

    /**
     * @param  WaveConcept|null  $concept  scripts: what it is written from
     * @param  string|null  $product  scripts and translations (ruling T2): one line that names the product; null: the one the brand gives
     * @param  string|null  $speaker  translations (ruling T1): one of {@see self::SPEAKERS}
     * @param  int|null  $seconds  a new script: how long the video is
     * @param  bool  $again  translations (ruling D2): not only what is empty, but also the AI text that nobody touched
     * @param  bool  $hasFile  USPs: a file was picked (its bytes are read only by the job)
     * @param  string|null  $pdf  USPs: the bytes of that file
     */
    public function __construct(
        public ?WaveConcept $concept = null,
        public ?string $product = null,
        public ?string $speaker = null,
        public ?int $seconds = null,
        public bool $hasFile = false,
        public ?string $pdf = null,
        public bool $again = false,
    ) {}

    /** @throws ValidationException when a run that needs it was asked without a speaker: the person has to pick, nothing is guessed */
    public function speaker(): string
    {
        return in_array($this->speaker, self::SPEAKERS, true) ? $this->speaker
            : throw ValidationException::withMessages(['speaker' => 'Say who speaks: a woman, a man, or not said.']);
    }

    public function seconds(): int
    {
        return $this->seconds ?? StrategyLimits::SCRIPT_DURATION_DEFAULT;
    }
}
