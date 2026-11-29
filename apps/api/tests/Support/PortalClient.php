<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Models\BrandPortal;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * PL-4.1 — a browser of the portal for tests: it keeps the portal session cookie between calls (exactly as the server set it,
 * still encrypted), sends the portal Origin, and collects every sign-in code the app announces so a test can type it.
 */
final class PortalClient
{
    public const ORIGIN = 'https://portal.example.test';

    public ?string $cookie = null;

    /** @var list<string> */
    public array $codes = [];

    public function __construct(private readonly TestCase $test)
    {
        config([
            'session.driver' => 'database',
            'portal.url' => self::ORIGIN,
            'portal.code.min_response_ms' => 0,
            'mail.mailers.portal_catcher' => ['transport' => 'array'],
        ]);
        Event::listen(ClientCodeIssued::class, function (ClientCodeIssued $e): void {
            $this->codes[] = $e->code();
        });
    }

    public static function keyOf(Brand $brand): string
    {
        return (string) BrandPortal::query()->withoutGlobalScopes()->where('brand_id', $brand->id)->value('public_key');
    }

    /** @return TestResponse<Response> */
    public function get(string $path): TestResponse
    {
        return $this->keep($this->base()->get('/api/v1/portal/'.ltrim($path, '/'), ['Accept' => 'application/json']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function post(string $path, array $data = []): TestResponse
    {
        return $this->keep($this->base()->post('/api/v1/portal/'.ltrim($path, '/'), $data, ['Accept' => 'application/json']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function patch(string $path, array $data = []): TestResponse
    {
        return $this->keep($this->base()->patch('/api/v1/portal/'.ltrim($path, '/'), $data, ['Accept' => 'application/json']));
    }

    /** @return TestResponse<Response> */
    public function requestCode(string $key, string $email): TestResponse
    {
        return $this->post('code/request', ['key' => $key, 'email' => $email]);
    }

    /** @return TestResponse<Response> */
    public function verify(string $key, string $email, string $code): TestResponse
    {
        return $this->post('code/verify', ['key' => $key, 'email' => $email, 'code' => $code]);
    }

    /**
     * Request a code, take the last announced one, and sign in.
     *
     * @return TestResponse<Response>
     */
    public function signIn(string $key, string $email): TestResponse
    {
        $this->requestCode($key, $email)->assertStatus(202);

        return $this->verify($key, $email, (string) end($this->codes));
    }

    public function lastCode(): string
    {
        return $this->codes === [] ? '' : $this->codes[array_key_last($this->codes)];
    }

    private function base(): TestCase
    {
        $t = $this->test->withHeaders(['Origin' => self::ORIGIN]);

        return $this->cookie === null ? $t : $t->withUnencryptedCookie('catalyst_portal_session', $this->cookie);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    private function keep(TestResponse $response): TestResponse
    {
        foreach ($response->baseResponse->headers->getCookies() as $c) {
            if ($c instanceof Cookie && $c->getName() === 'catalyst_portal_session') {
                $this->cookie = $c->getValue();
            }
        }

        return $response;
    }
}
