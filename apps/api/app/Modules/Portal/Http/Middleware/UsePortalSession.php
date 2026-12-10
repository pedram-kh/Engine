<?php

declare(strict_types=1);

namespace App\Modules\Portal\Http\Middleware;

use App\Core\Errors\ErrorResponse;
use App\Modules\Identity\Http\Middleware\UseAdminSessionCookie;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal's own session, chosen by path, for that request only (PL-4.1 S2, ruling 1 and 5).
 *
 * On `api/v1/portal/*` (the portal API, including its own CSRF preflight) the request gets:
 *   - its own cookie name (`catalyst_portal_session`), never the agency, creator or admin one;
 *   - its own table (`portal_sessions`) on the database driver, in every environment;
 *   - a 30-day lifetime (the absolute 30 days is enforced by the device row, see `portal.access`);
 *   - a HOST-ONLY cookie (`session.domain` null): the portal's own address, whatever SESSION_DOMAIN says for the main app.
 *     PL-8 Part P (2026-12-09) replaces this when `PORTAL_COOKIE_DOMAIN` is set: the domain comes from that setting (never from
 *     SESSION_DOMAIN) and the cookies are `Secure`; unset, it stays host-only;
 *   - its own anti-forgery cookie name `PORTAL-XSRF-TOKEN` (PL-8 Part P): `XSRF-TOKEN` is never written by a portal response.
 *
 * On every other path it does nothing at all (no config read other than the path), so the agency, creator and admin sessions
 * behave exactly as before. It is prepended globally, like {@see UseAdminSessionCookie},
 * because Sanctum's stateful pipe starts the session and reads `session.*` once: the swap has to come first.
 *
 * The portal origin (from `portal.url`) is added to Sanctum's stateful list for this request only, so Sanctum's own pipe starts
 * the session exactly once; there is no second, explicit session stack to start it twice. A request with no Origin or Referer
 * from the portal address is not stateful: no session, so every protected portal route answers 401.
 *
 * The values are put back when the request is done and the session drivers are forgotten, so a long-lived process (tests, a
 * worker) does not keep a portal-shaped session store for the next request.
 */
final class UsePortalSession
{
    public const PATH_PREFIX = 'api/v1/portal';

    public const LIFETIME_MINUTES = 43200; // 30 days

    /** PL-8 R.5.1: the error code of a portal request from a page at another address (403). */
    public const ORIGIN_REFUSED = 'portal.origin_refused';

    public function __construct(private readonly Repository $config, private readonly SessionManager $sessions) {}

    public static function shouldApply(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return $path === self::PATH_PREFIX || str_starts_with($path, self::PATH_PREFIX.'/');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::shouldApply($request)) {
            return $next($request);
        }
        // PL-8 R.5.1 (2026-12-10): before any cookie is read, a page at any other address is refused, even with a valid portal cookie.
        if (! self::originAllowed($request, $this->config)) {
            return ErrorResponse::single($request, Response::HTTP_FORBIDDEN, self::ORIGIN_REFUSED, 'This page may not call the portal.');
        }

        $keys = ['session.cookie', 'session.table', 'session.lifetime', 'session.driver', 'session.domain', 'session.secure', 'session.same_site', 'session.connection', 'session.expire_on_close', 'sanctum.stateful'];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = $this->config->get($key);
        }

        // PL-8 Part P: the portal's own domain setting, never SESSION_DOMAIN. Unset: host-only (null), as in PL-4.1.
        $domain = self::cookieDomain($this->config);

        $this->config->set('session.cookie', (string) $this->config->get('portal.session.cookie', 'catalyst_portal_session'));
        $this->config->set('session.table', 'portal_sessions');
        $this->config->set('session.lifetime', self::LIFETIME_MINUTES);
        $this->config->set('session.driver', 'database');
        $this->config->set('session.connection', null);
        $this->config->set('session.domain', $domain);
        if ($domain !== null) {
            $this->config->set('session.secure', true);
        }
        $this->config->set('session.same_site', 'lax');
        $this->config->set('session.expire_on_close', false);
        $this->config->set('sanctum.stateful', array_values(array_unique(array_merge(
            (array) ($saved['sanctum.stateful'] ?? []),
            $this->portalStatefulEntries(),
        ))));
        $this->swapSessionStore('database');

        try {
            $response = $next($request);
            $this->renameXsrfCookie($response, $domain);

            return $response;
        } finally {
            foreach ($saved as $key => $value) {
                $this->config->set($key, $value);
            }
            $this->swapSessionStore((string) $saved['session.driver']);
        }
    }

    /**
     * PL-8 R.5.1 (2026-12-10): which `Origin` may call a portal path. Accepted: no `Origin` header at all (a server-to-server call, a
     * same-origin GET in some browsers), the portal's own address (`portal.url`, i.e. `FRONTEND_PORTAL_URL`, its scheme, host and port),
     * and the API's own address as this request reached it (the same-address setups: the portal served by, or proxied through, the API's
     * host). Everything else is refused, the main and admin apps' addresses included, and the literal `null` origin. Compared as
     * scheme://host[:port] in lower case, with the default port of the scheme dropped.
     */
    public static function originAllowed(Request $request, Repository $config): bool
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null || $origin === '') {
            return true;
        }
        $given = self::normalOrigin($origin);
        if ($given === null) {
            return false;
        }
        $portal = self::normalOrigin((string) $config->get('portal.url', ''));

        return $given === $portal || $given === self::normalOrigin($request->getSchemeAndHttpHost());
    }

    /** PL-8 Part P: `PORTAL_COOKIE_DOMAIN`, or null (host-only) when it is unset or empty. */
    public static function cookieDomain(Repository $config): ?string
    {
        $domain = trim((string) $config->get('portal.cookie_domain', ''));

        return $domain === '' ? null : $domain;
    }

    /** scheme://host[:port] in lower case, the default port dropped; null when it is not an http(s) address. */
    private static function normalOrigin(string $value): ?string
    {
        $parts = parse_url(trim($value));
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        return $scheme.'://'.$host.($port === null ? '' : ':'.$port);
    }

    /**
     * PL-8 Part P (plan §2.2): Laravel's CSRF step writes `XSRF-TOKEN`; on a portal response that cookie is taken off and the same
     * (encrypted) value is written as the portal's own name with the portal's domain. So a portal response never writes
     * `XSRF-TOKEN` and can never overwrite main's or admin's token on a shared parent domain. The request side needs no change:
     * Laravel checks the `X-XSRF-TOKEN` header, whatever the cookie was called.
     */
    private function renameXsrfCookie(Response $response, ?string $domain): void
    {
        $portalName = (string) $this->config->get('portal.xsrf_cookie', 'PORTAL-XSRF-TOKEN');
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() !== 'XSRF-TOKEN') {
                continue;
            }
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            $response->headers->setCookie(Cookie::create(
                $portalName,
                $cookie->getValue(),
                $cookie->getExpiresTime(),
                $cookie->getPath(),
                $domain,
                $domain !== null ? true : $cookie->isSecure(),
                false,
                $cookie->isRaw(),
                Cookie::SAMESITE_LAX,
            ));
        }
    }

    /**
     * Forget the cached drivers AND the things that captured one (the `session.store` singleton and every resolved guard),
     * so a guard built after the swap reads the portal session and one built before never leaks into it.
     */
    private function swapSessionStore(string $driver): void
    {
        $this->sessions->forgetDrivers();
        $this->sessions->setDefaultDriver($driver);
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
    }

    /** @return list<string> host and host:port of the portal address, as Sanctum's list writes them */
    private function portalStatefulEntries(): array
    {
        $url = (string) $this->config->get('portal.url', '');
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return [];
        }
        $port = parse_url($url, PHP_URL_PORT);

        return $port === null || $port === false ? [$host] : [$host.':'.$port];
    }
}
