<?php

declare(strict_types=1);

namespace App\Modules\Ai\Drafting;

use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Services\AiRefused;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * WHERE a draft belongs inside its wave (PL-9.2): the wave itself (USPs), one market (matrix, concepts), a creator's place with or without the
 * script that is there (scripts), or one language of a script (translation). One run at a time per place; a new answer replaces the drafts that
 * wait in the SAME place and no other.
 */
final readonly class Place
{
    public function __construct(
        public ?WaveMarket $market = null,
        public ?WaveCreator $slot = null,
        public ?WaveScript $script = null,
        public ?string $language = null,
    ) {}

    /** The place of a run or a draft, read again from the database: a row that went away since is null. */
    public static function of(AiRun|AiDraft $row): self
    {
        return new self(
            $row->market_id === null ? null : WaveMarket::query()->where('wave_id', $row->wave_id)->find($row->market_id),
            $row->wave_creator_id === null ? null : WaveCreator::query()->where('wave_id', $row->wave_id)->find($row->wave_creator_id),
            $row->script_id === null ? null : WaveScript::query()->where('wave_id', $row->wave_id)->find($row->script_id),
            $row->language,
        );
    }

    /** @return array{market_id: int|null, wave_creator_id: int|null, script_id: int|null, language: string|null} */
    public function columns(): array
    {
        return ['market_id' => $this->market?->id, 'wave_creator_id' => $this->slot?->id, 'script_id' => $this->script?->id, 'language' => $this->language];
    }

    /** The place in one word of ids, kept on a run after its creator or script is gone; null for the wave or a market alone. */
    public function key(): ?string
    {
        return $this->slot === null && $this->script === null ? null : implode(':', [$this->slot->id ?? 0, $this->script->id ?? 0, $this->language ?? '-']);
    }

    /**
     * The same place as it stands now.
     *
     * @throws AiRefused when the creator's place or the script went away since: a run for a script that is gone does not become one for a new script
     */
    public function again(): self
    {
        $slot = $this->slot?->fresh();
        $script = $this->script?->fresh();
        if (($this->slot !== null && $slot === null) || ($this->script !== null && $script === null)) {
            throw AiRefused::scriptGone();
        }

        return new self($this->market, $slot, $script, $this->language);
    }

    /**
     * Only the runs, or the drafts, of exactly this place.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function only(Builder $query): Builder
    {
        foreach ($this->columns() as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        return $query;
    }
}
