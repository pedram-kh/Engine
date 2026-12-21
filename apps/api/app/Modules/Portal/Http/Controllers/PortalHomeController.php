<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireReplies;
use App\Modules\Portal\Questionnaire\Services\QuestionnaireService;
use App\Modules\Portal\Services\FileRequestService;
use App\Modules\Portal\Services\SharedWaveView;
use App\Modules\Waves\Models\Wave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PL-6X.2 Home read: ONE payload with what needs this person. Read only, no body. The person is the signed-in one and the brand theirs; there is no
 * route parameter, so no other brand can be named. Every key is named here (an allow-list):
 *
 *   questionnaire : state (`unsent`, `open`, `submitted`), answered, total, submitted_at
 *   waves         : the wave list as the Strategy tab has it today, each with `awaiting` (items that wait for the client's answer; changes requested is
 *                   not awaiting) and `awaiting_total` over all waves
 *   requests      : the brand's OPEN file requests (id, title, requested_at), no agency person
 *   kickoff_url   : the booking link the agency saved, only when it is https, else null
 *   replies       : the questions (their codes) where the agency replied to the brand's comment and this person has not opened it yet, newest
 *                   first, and the agency's name (staging walk C1); never who at the agency wrote it, never the text
 *
 * No raw footage, no file, no agency-only value, no e-mail address of anybody. With the flag off it is the portal's one fixed 404.
 */
final class PortalHomeController
{
    public function __construct(
        private readonly SharedWaveView $view,
        private readonly QuestionnaireService $questionnaires,
        private readonly FileRequestService $requests,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! ClientOnboardingEnabled::active()) {
            return PortalResponse::notFound();
        }
        $person = $request->attributes->get('client_person');
        if (! $person instanceof ClientPerson) {
            abort(401);
        }
        $q = $this->questionnaires->homeSummary($person);

        $waves = $this->view->waves($person->agency_id, $person->brand_id)['data'];
        $total = 0;
        foreach ($waves as &$w) {
            $model = Wave::query()->where('ulid', $w['id'])->where('agency_id', $person->agency_id)->where('brand_id', $person->brand_id)->first();
            $w['awaiting'] = $model === null ? 0 : $this->view->awaiting($model);
            $total += $w['awaiting'];
        }
        unset($w);

        $url = $q['booking_url'];

        return PortalResponse::data(['data' => [
            'questionnaire' => [
                'state' => $q['state'],
                'answered' => $q['answered'],
                'total' => $q['total'],
                'submitted_at' => $q['submitted_at'],
            ],
            'waves' => $waves,
            'awaiting_total' => $total,
            'requests' => $this->requests->openFor($person->brand_id)->map(static fn ($r): array => FileRequestService::presentForClient($r))->values()->all(),
            'kickoff_url' => is_string($url) && str_starts_with(strtolower($url), 'https://') ? $url : null,
            'replies' => [
                'from' => Agency::query()->withoutGlobalScopes()->whereKey($person->agency_id)->value('name'),
                'questions' => ($questionnaire = $this->questionnaires->forBrand($person->brand_id)) === null ? [] : QuestionnaireReplies::unread($person, $questionnaire),
            ],
        ]]);
    }
}
