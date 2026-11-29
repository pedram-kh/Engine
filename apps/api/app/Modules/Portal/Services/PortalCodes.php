<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Models\BrandPortal;
use App\Modules\Portal\Models\ClientDevice;
use App\Modules\Portal\Models\ClientLoginCode;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The one way in (PL-4.1 rulings 2 to 4): an email and a one-time code. Six digits, ten minutes, single use, five wrong
 * guesses and the code is dead, stored only as a keyed hash. A new code voids the old one. Whether an address is listed never
 * shows: the same answer, the same status, the same minimum time, and no mail and no audit row for an unknown address.
 */
final class PortalCodes
{
    public const FAILURE_WRONG = 'wrong_code';

    public const FAILURE_EXPIRED = 'expired_code';

    public const FAILURE_TOO_MANY = 'too_many_attempts';

    public const FAILURE_BLOCKED = 'blocked';

    /** @return bool false when a request limit was hit (the caller answers 429); true otherwise, listed or not. */
    public function request(Request $request, string $key, string $email): bool
    {
        $start = hrtime(true);
        try {
            $normalised = ClientEmail::normalise($email) ?? '';
            $id = sha1($key.'|'.$normalised);
            if (! $this->allow('portal:req:ip:'.$request->ip(), 'request_per_ip')
                | ! $this->allow('portal:req:portal:'.sha1($key), 'request_per_portal')
                | ! $this->allow('portal:req:email:'.$id, 'request_per_email')
                | ! $this->allow('portal:req:day:'.$id, 'request_per_email_day')) {
                return false;
            }

            $target = $this->resolve($key, $normalised);
            if ($target === null || $target->locked_until?->isFuture()) {
                return true;
            }

            $code = $this->newCode();
            $person = $target;
            DB::transaction(function () use ($person, $code): void {
                ClientLoginCode::query()
                    ->where('client_person_id', $person->id)
                    ->whereNull('consumed_at')
                    ->whereNull('voided_at')
                    ->update(['voided_at' => now()]);
                ClientLoginCode::query()->create([
                    'agency_id' => $person->agency_id,
                    'brand_id' => $person->brand_id,
                    'client_person_id' => $person->id,
                    'code_hmac' => $this->hash($person->id, $code),
                    'attempts' => 0,
                    'expires_at' => now()->addMinutes((int) config('portal.code.ttl_minutes', 10)),
                ]);
                DB::afterCommit(static fn () => event(new ClientCodeIssued($person->id, $code)));
            });

            return true;
        } finally {
            $this->pad($start);
        }
    }

    /**
     * @return ClientPerson|null the signed-in person, or null for EVERY failure (the caller answers one uniform 422).
     */
    public function verify(Request $request, string $key, string $email, string $code): ?ClientPerson
    {
        $start = hrtime(true);
        try {
            $normalised = ClientEmail::normalise($email) ?? '';
            $id = sha1($key.'|'.$normalised);
            if (! $this->allow('portal:ver:ip:'.$request->ip(), 'verify_per_ip')
                | ! $this->allow('portal:ver:email:'.$id, 'verify_per_email')) {
                return null;
            }

            $person = $this->resolve($key, $normalised);
            if ($person === null) {
                return null;
            }
            if ($person->locked_until?->isFuture()) {
                $this->fail($person, self::FAILURE_BLOCKED);

                return null;
            }

            $live = ClientLoginCode::query()
                ->where('client_person_id', $person->id)
                ->whereNull('consumed_at')
                ->whereNull('voided_at')
                ->orderByDesc('id')
                ->first();
            if ($live === null || $live->expires_at->isPast()) {
                $this->fail($person, self::FAILURE_EXPIRED);

                return null;
            }
            // Every guess is COUNTED FIRST, by the database, in one statement: `attempts = attempts + 1 ... WHERE attempts < max`.
            // At most `max` guesses can ever win that statement for one code, however many arrive at once; a guess that does
            // not is refused without being compared. (The old read-then-write let simultaneous guesses share one count.)
            $max = (int) config('portal.code.max_wrong_attempts', 5);
            $counted = ClientLoginCode::query()
                ->whereKey($live->id)
                ->whereNull('consumed_at')
                ->whereNull('voided_at')
                ->where('attempts', '<', $max)
                ->increment('attempts');
            if ($counted !== 1) {
                ClientLoginCode::query()->whereKey($live->id)->where('attempts', '>=', $max)->whereNull('voided_at')->update(['voided_at' => now()]);
                $this->fail($person, self::FAILURE_TOO_MANY);

                return null;
            }

            if (! preg_match('/^[0-9]{6}$/', $code) || ! hash_equals($live->code_hmac, $this->hash($person->id, $code))) {
                // Dead at `max`: an idempotent statement, true whichever of the simultaneous guesses ran it.
                $dead = ClientLoginCode::query()->whereKey($live->id)->where('attempts', '>=', $max)->whereNull('voided_at')->update(['voided_at' => now()]) === 1
                    || ClientLoginCode::query()->whereKey($live->id)->where('attempts', '>=', $max)->exists();
                $this->fail($person, $dead ? self::FAILURE_TOO_MANY : self::FAILURE_WRONG);

                return null;
            }

            // Single use, decided by the database: only one of two simultaneous correct answers changes a row.
            $consumed = ClientLoginCode::query()
                ->whereKey($live->id)
                ->whereNull('consumed_at')
                ->whereNull('voided_at')
                ->update(['consumed_at' => now()]);
            if ($consumed !== 1) {
                return null;
            }

            $this->signIn($request, $person);

            return $person;
        } finally {
            $this->pad($start);
        }
    }

    public function signOut(Request $request, ClientPerson $person): void
    {
        $sessionId = $request->session()->getId();
        $device = ClientDevice::query()->where('client_person_id', $person->id)->where('session_id', $sessionId)->whereNull('revoked_at')->first();
        if ($device !== null) {
            $device->forceFill(['revoked_at' => now(), 'revoke_reason' => 'sign_out', 'session_id' => null])->save();
            Audit::log(
                action: AuditAction::ClientPersonSignedOut,
                actor: $person,
                actorType: 'client_person',
                subject: $person,
                agencyId: $person->agency_id,
                after: ['client_person' => $person->ulid, 'device' => $device->ulid],
            );
        }
        Auth::guard('web_portal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function signIn(Request $request, ClientPerson $person): void
    {
        // `login()` migrates the session: a new id, and the pre-sign-in row is deleted (session fixation). A test pins it.
        Auth::guard('web_portal')->login($person, false);

        $person->forceFill([
            'status' => ClientPerson::STATUS_ACTIVE,
            'activated_at' => $person->activated_at ?? now(),
            'last_sign_in_at' => now(),
            'locked_until' => null,
        ])->save();

        $device = ClientDevice::query()->create([
            'agency_id' => $person->agency_id,
            'brand_id' => $person->brand_id,
            'client_person_id' => $person->id,
            'session_id' => $request->session()->getId(),
            'method' => 'code',
            'last_seen_at' => now(),
            'expires_at' => now()->addDays((int) config('portal.device_days', 30)),
        ]);

        RateLimiter::clear('portal:fail:person:'.$person->id);
        Audit::log(
            action: AuditAction::ClientPersonSignedIn,
            actor: $person,
            actorType: 'client_person',
            subject: $person,
            agencyId: $person->agency_id,
            after: ['client_person' => $person->ulid, 'brand' => Brand::withTrashed()->whereKey($person->brand_id)->value('ulid'), 'method' => 'code', 'device' => $device->ulid],
        );
    }

    /** A failure on a person who IS on the list: audit it, count it, lock the person after too many. */
    private function fail(ClientPerson $person, string $failure): void
    {
        Audit::log(
            action: AuditAction::ClientPersonSignInFailed,
            subject: $person,
            agencyId: $person->agency_id,
            after: ['client_person' => $person->ulid, 'failure' => $failure],
        );

        $limits = (array) config('portal.code.limits.person_failures');
        $key = 'portal:fail:person:'.$person->id;
        RateLimiter::hit($key, ((int) $limits['minutes']) * 60);
        if (RateLimiter::attempts($key) >= (int) $limits['max'] && ! $person->locked_until?->isFuture()) {
            $person->forceFill(['locked_until' => now()->addMinutes((int) config('portal.code.limits.lock_minutes', 60))])->save();
            Audit::log(
                action: AuditAction::ClientPersonSignInBlocked,
                subject: $person,
                agencyId: $person->agency_id,
                after: ['client_person' => $person->ulid, 'window' => 'hour'],
            );
        }
    }

    /** The listed, current, reachable person behind a portal key and an address; null for everything else. */
    private function resolve(string $key, string $normalised): ?ClientPerson
    {
        if ($normalised === '' || ! PortalEnabled::active() || ! BrandPortalAddress::isWellFormed($key)) {
            return null;
        }
        $portal = BrandPortal::query()->withoutGlobalScopes()->where('public_key', $key)->first();
        if ($portal === null) {
            return null;
        }
        $brand = Brand::withTrashed()->find($portal->brand_id);
        $agency = Agency::query()->find($portal->agency_id);
        if ($brand === null || $brand->trashed() || $agency === null || $agency->suspended_at !== null) {
            return null;
        }

        return ClientPerson::query()->withoutGlobalScopes()
            ->where('brand_id', $portal->brand_id)
            ->where('email_normalized', $normalised)
            ->where('status', '!=', ClientPerson::STATUS_REMOVED)
            ->whereNull('erased_at')
            ->first();
    }

    private function allow(string $key, string $limit): bool
    {
        $cfg = (array) config('portal.code.limits.'.$limit);
        $ok = ! RateLimiter::tooManyAttempts($key, (int) $cfg['max']);
        RateLimiter::hit($key, ((int) $cfg['minutes']) * 60);

        return $ok;
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function hash(int $personId, string $code): string
    {
        return hash_hmac('sha256', $personId.'|'.$code, $this->key());
    }

    private function key(): string
    {
        $configured = config('portal.code.hmac_key');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }
        $app = (string) config('app.key');
        $raw = str_starts_with($app, 'base64:') ? (string) base64_decode(substr($app, 7), true) : $app;

        return hash_hmac('sha256', 'catalyst.portal.code.v1', $raw);
    }

    /** Every code answer takes at least the configured time, plus a little jitter, listed address or not. */
    private function pad(int $startNs): void
    {
        $floor = (int) config('portal.code.min_response_ms', 0);
        if ($floor <= 0) {
            return;
        }
        $elapsedMs = (hrtime(true) - $startNs) / 1_000_000;
        $wait = $floor + random_int(0, 40) - $elapsedMs;
        if ($wait > 0) {
            usleep((int) ($wait * 1000));
        }
    }
}
