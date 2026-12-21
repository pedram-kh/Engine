<?php

declare(strict_types=1);

namespace App\Modules\Boards\Models;

use App\Core\Concerns\HasUlid;
use App\Core\Tenancy\BelongsToAgency;
use App\Modules\Boards\Database\Factories\BoardCardFactory;
use App\Modules\Campaigns\Models\CampaignAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One card per CampaignAssignment (Sprint 12 Chunk 1, D-1/D-5). See
 * docs/03-DATA-MODEL.md §10 and docs/10-BOARD-AUTOMATION.md §4.
 *
 * Tenancy (D-2): directly addressable (the move + movements endpoints), so it
 * carries a denormalized `agency_id` + BelongsToAgency.
 *
 * The `assignment_id` UNIQUE backs firstOrCreate idempotency across the
 * CreateBoardCard invite listener + the lazy GET card-heal (D-5).
 *
 * `position` is present per §10 but INERT in P1 (intra-column ordering is P2): every card holds 0, so it orders nothing.
 * The order the board answers in is {@see self::scopeInColumnOrder()}.
 *
 * @property int $id
 * @property string $ulid
 * @property int $board_id
 * @property int $column_id
 * @property int $agency_id
 * @property int $assignment_id
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class BoardCard extends Model
{
    use BelongsToAgency;

    /** @use HasFactory<BoardCardFactory> */
    use HasFactory;

    use HasUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'board_id',
        'column_id',
        'agency_id',
        'assignment_id',
        'position',
    ];

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * @return BelongsTo<BoardColumn, $this>
     */
    public function column(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'column_id');
    }

    /**
     * @return BelongsTo<CampaignAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CampaignAssignment::class, 'assignment_id');
    }

    /**
     * @return HasMany<BoardCardMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(BoardCardMovement::class, 'card_id');
    }

    /**
     * The one fixed order of a column's cards (tech-debt 122): by the time the card entered the column it is in, then by the
     * movement that brought it there, then by id.
     * That time is the card's last movement INTO its present column, or, for a card that never moved there (or whose column
     * a board reset replaced, which writes no movement), the time the card was made. Without a stated order PostgreSQL
     * answers in the table's physical order, which changes when a row is updated. Read inside the same query: no extra one.
     *
     * @param  Builder<BoardCard>  $query
     */
    public function scopeInColumnOrder(Builder $query): void
    {
        $query
            ->orderByRaw(
                'COALESCE((SELECT MAX(m.created_at) FROM board_card_movements m'
                .' WHERE m.card_id = board_cards.id AND m.to_column_id = board_cards.column_id), board_cards.created_at)',
            )
            // Movement times are whole seconds: of two cards that entered in one second, the one moved first stands first.
            ->orderByRaw(
                'COALESCE((SELECT MAX(m.id) FROM board_card_movements m'
                .' WHERE m.card_id = board_cards.id AND m.to_column_id = board_cards.column_id), 0)',
            )
            ->orderBy('board_cards.id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    protected static function newFactory(): BoardCardFactory
    {
        return BoardCardFactory::new();
    }
}
