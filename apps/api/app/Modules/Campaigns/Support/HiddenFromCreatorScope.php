<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Support;

use App\Modules\Identity\Enums\UserType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * PL-6.1 R-B: every read of an assignment made while a CREATOR is the signed-in user leaves out an assignment that has not
 * been revealed to them (a silent wave application). Agencies, queues and the console are untouched: the scope acts only
 * when the default guard already holds a creator (no query to find out).
 *
 * A NOT EXISTS sub-select, so it costs no extra round trip, and for an assignment with no marker (every normal campaign)
 * it removes nothing.
 */
final class HiddenFromCreatorScope implements Scope
{
    /** @param  Builder<Model>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $guard = Auth::guard();

        if (! $guard->hasUser() || $guard->user()?->type !== UserType::Creator) {
            return;
        }

        $builder->whereNotExists(static function ($q) use ($model): void {
            $q->selectRaw('1')
                ->from('assignment_candidate_markers')
                ->whereColumn('assignment_candidate_markers.assignment_id', $model->getTable().'.id')
                ->where('assignment_candidate_markers.hidden', true)
                ->whereNull('assignment_candidate_markers.revealed_at');
        });
    }
}
