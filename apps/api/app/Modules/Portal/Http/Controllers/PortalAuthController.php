<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Errors\ErrorResponse;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Services\PortalCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * The portal's sign-in (PL-4.1): ask for a code, give the code, "who am I", sign out. Every answer to "ask for a code" is the
 * same 202 for a listed and an unlisted address (and for an unknown portal address, and with the flag off); every failure to
 * give a code is the same 422. The only distinguishable answer is a request limit (429), which counts unlisted addresses too.
 */
final class PortalAuthController
{
    public function __construct(private readonly PortalCodes $codes) {}

    public function requestCode(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'key' => ['required', 'string', 'max:64'],
            'email' => ['required', 'string', 'max:400'],
        ])->validate();

        if (! $this->codes->request($request, $data['key'], $data['email'])) {
            return ErrorResponse::single($request, Response::HTTP_TOO_MANY_REQUESTS, 'portal.too_many_requests', 'Too many tries just now. Wait a little and try again.');
        }

        return response()->json(['data' => ['status' => 'ok']], Response::HTTP_ACCEPTED);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'key' => ['required', 'string', 'max:64'],
            'email' => ['required', 'string', 'max:400'],
            'code' => ['required', 'string', 'max:16'],
        ])->validate();

        $person = $this->codes->verify($request, $data['key'], $data['email'], $data['code']);
        if ($person === null) {
            // One answer for a wrong code, an old code, a dead code, a locked person, an unlisted address, a bad key and a limit.
            return ErrorResponse::single($request, Response::HTTP_UNPROCESSABLE_ENTITY, 'portal.code_invalid', 'That code did not work. Check it, or ask for a new one.');
        }

        return $this->payload($person);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->payload($request->attributes->get('client_person'));
    }

    public function signOut(Request $request): Response
    {
        $this->codes->signOut($request, $request->attributes->get('client_person'));

        return response()->noContent();
    }

    private function payload(ClientPerson $person): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $person->ulid,
            'type' => 'client_people',
            'attributes' => [
                'name' => $person->getAttributeValue('name'),
                'email' => $person->getAttributeValue('email'),
                'status' => $person->status,
                'brand_name' => Brand::withTrashed()->whereKey($person->brand_id)->value('name'),
                // The person's own brand address (they are signed in on it): the portal app keeps a person on their own brand's link.
                'portal_key' => BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $person->brand_id)->value('public_key'),
            ],
        ]]);
    }
}
