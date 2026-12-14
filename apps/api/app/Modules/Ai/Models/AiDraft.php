<?php

declare(strict_types=1);

namespace App\Modules\Ai\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Ai\Drafting\AgainstOriginal;
use App\Modules\Ai\Drafting\InternalCodes;
use App\Modules\Ai\Enums\AiDraftState;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveUsp;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One proposed text that waits for a person: one USP, one cell of the matrix (PL-9.1), one concept, one script, or one language of a script
 * (PL-9.2). Never in the live tables until a person accepts it, so nothing a client can open reads it. `content`: field => text, the fields of
 * its kind ({@see AiKind::lengths()}) and a few that hold no text (a level, a shot type); a script and a translation are flat, one field per hook
 * or line text. NULL once the text was deleted (90 days). `checks`: what its texts are checked against, worked out when the model answered
 * (`own_codes`: codes in the brand's own words; `numbers`, `words`, `speaker_not_said`, `replaces`: a translation), and `by_person`: the names of the
 * fields a person changed in it; NULL with `content`, and on a draft from before the column.
 *
 * @property int $id
 * @property string $ulid
 * @property int $agency_id
 * @property int $run_id
 * @property int $wave_id
 * @property int|null $market_id
 * @property AiKind $kind
 * @property int|null $usp_id
 * @property int|null $persona_id
 * @property int|null $wave_creator_id
 * @property int|null $script_id
 * @property string|null $language
 * @property int $position
 * @property array<string, mixed>|null $content
 * @property array<string, mixed>|null $checks
 * @property Carbon|null $edited_at
 * @property AiDraftState $state
 * @property int|null $decided_by_user_id
 * @property Carbon|null $decided_at
 * @property int|null $became_usp_id
 * @property int|null $became_cell_id
 * @property int|null $became_concept_id
 * @property int|null $became_script_id
 * @property Carbon $created_at
 * @property-read AiRun $run
 * @property-read WaveUsp|null $usp
 * @property-read WavePersona|null $persona
 * @property-read WaveUsp|null $becameUsp
 * @property-read WaveMatrixCell|null $becameCell
 * @property-read WaveConcept|null $becameConcept
 * @property-read WaveScript|null $becameScript
 * @property-read User|null $decidedBy
 */
final class AiDraft extends Model
{
    use BelongsToAgency;
    use HasUlid;

    protected $table = 'ai_drafts';

    /** @var list<string> */
    protected $fillable = [
        'agency_id', 'run_id', 'wave_id', 'market_id', 'kind', 'usp_id', 'persona_id', 'wave_creator_id', 'script_id', 'language', 'position', 'content', 'checks', 'edited_at', 'state',
        'decided_by_user_id', 'decided_at', 'became_usp_id', 'became_cell_id', 'became_concept_id', 'became_script_id',
    ];

    /** @return BelongsTo<AiRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AiRun::class, 'run_id');
    }

    /** @return BelongsTo<WaveUsp, $this> */
    public function usp(): BelongsTo
    {
        return $this->belongsTo(WaveUsp::class, 'usp_id');
    }

    /** @return BelongsTo<WavePersona, $this> */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(WavePersona::class, 'persona_id');
    }

    /** @return BelongsTo<WaveUsp, $this> */
    public function becameUsp(): BelongsTo
    {
        return $this->belongsTo(WaveUsp::class, 'became_usp_id');
    }

    /** @return BelongsTo<WaveMatrixCell, $this> */
    public function becameCell(): BelongsTo
    {
        return $this->belongsTo(WaveMatrixCell::class, 'became_cell_id');
    }

    /** @return BelongsTo<WaveConcept, $this> */
    public function becameConcept(): BelongsTo
    {
        return $this->belongsTo(WaveConcept::class, 'became_concept_id');
    }

    /** @return BelongsTo<WaveScript, $this> the script that was made, or the one that was filled or translated */
    public function becameScript(): BelongsTo
    {
        return $this->belongsTo(WaveScript::class, 'became_script_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /** @return list<string> the fields whose text does not fit (ruling R2 of 2026-12-14: kept, marked, and refused when accepted) */
    public function tooLong(): array
    {
        return $this->fieldsWhere(fn (string $text, string $field): bool => mb_strlen($text) > $this->kind->lengthOf($field));
    }

    /** @return list<string> the fields that name a USP or a persona by a code of ours (fix F6: kept, marked, and refused when accepted) */
    public function internalCodes(): array
    {
        $own = $this->checks['own_codes'] ?? [];

        return $this->fieldsWhere(static fn (string $text): bool => array_diff(InternalCodes::in($text), is_array($own) ? $own : []) !== []);
    }

    /** @return list<string> ruling T4: the fields where a number of the original is missing. Only a translation has an original. */
    public function numbersMissing(): array
    {
        return AgainstOriginal::numbersMissing($this->checks, $this->content ?? []);
    }

    /** @return list<string> ruling T3: the on-screen lines that lost a number or most of their words */
    public function onScreenToCheck(): array
    {
        return AgainstOriginal::onScreenToCheck($this->checks, $this->content ?? []);
    }

    /** @return list<string> the fields whose text a person changed in the draft: accepted, they are that person's words and carry no mark of the AI */
    public function changedByPerson(): array
    {
        return $this->listInChecks('by_person');
    }

    /** @return list<string> ruling D2, a translation: the fields that were asked for although AI text that nobody touched stands there */
    public function replacesAiText(): array
    {
        return $this->listInChecks('replaces');
    }

    /** Ruling T1: nobody said whether a woman or a man speaks. */
    public function speakerNotSaid(): bool
    {
        return ($this->checks['speaker_not_said'] ?? false) === true;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => AiKind::class, 'state' => AiDraftState::class, 'content' => 'array', 'checks' => 'array', 'position' => 'integer', 'edited_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return list<string> */
    private function listInChecks(string $key): array
    {
        $list = $this->checks[$key] ?? [];

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /**
     * The text fields of which one text (a field can hold a list of them) answers yes.
     *
     * @param  Closure(string, string): bool  $says
     * @return list<string>
     */
    private function fieldsWhere(Closure $says): array
    {
        $out = [];
        foreach ($this->content ?? [] as $field => $value) {
            if ($this->kind->lengthOf($field) === null) {
                continue;
            }
            foreach (is_array($value) ? $value : [$value] as $text) {
                if (is_string($text) && $says($text, $field)) {
                    $out[] = $field;
                    break;
                }
            }
        }

        return $out;
    }
}
