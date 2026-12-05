<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire\Http;

use App\Core\Errors\ErrorResponse;
use App\Modules\Portal\Http\PortalResponse;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Questionnaire\QuestionnaireRefused;
use App\Modules\Portal\Questionnaire\Services\QuestionnairePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PL-6X.1: how a refusal of the questionnaire is answered. A 404 is the portal's ONE fixed body (nothing says whether the target does not
 * exist, is another brand's, or was never sent). A 409 `answer_changed` carries the other person's allow-listed answer. Everything else is a
 * plain code and a plain sentence. Nothing a client wrote is ever put in a message.
 */
trait RespondsToQuestionnaire
{
    private function refused(Request $request, QuestionnaireRefused $e, ?ClientPerson $viewer = null): JsonResponse
    {
        $headers = $viewer === null ? [] : ['Cache-Control' => PortalResponse::NO_STORE];
        if ($e->status === 404) {
            return $viewer === null
                ? ErrorResponse::single($request, 404, 'not_found', 'Not found.')
                : PortalResponse::notFound();
        }
        $meta = $e->meta;
        if ($e->errorCode === QuestionnaireRefused::ANSWER_CHANGED && $viewer !== null) {
            $meta = ['theirs' => QuestionnairePresenter::conflict($meta['theirs'] ?? null, $viewer)];
        } else {
            unset($meta['theirs']);
        }

        return ErrorResponse::single($request, $e->status, $e->errorCode, $e->getMessage(), meta: $meta === [] ? null : $meta, headers: $headers);
    }
}
