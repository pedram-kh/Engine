<?php

declare(strict_types=1);

namespace App\Modules\Portal\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Staging walk B5 (2026-12-21): run after a deploy. On staging every portal video and upload was blocked, because the address style of the
 * object store changed: the API signed addresses at one origin (bucket.host) while the portal's security header allowed another (host).
 *
 * It works out the ORIGIN the API signs for (whatever the address style), reads the live portal's Content-Security-Policy, and says for
 * each of the three rules a browser applies whether that origin is allowed: sending uploads (`connect-src`), pictures (`img-src`), video
 * (`media-src`). READ-ONLY: one signature made in memory (nothing is asked of the store) and one GET of the portal's front page.
 *
 * It prints origins and OK or NOT OK. Never the signed address, a key, or an error's text (an error can quote an address).
 */
final class CheckStorageOrigin extends Command
{
    /** @var array<string, string> the browser's rule => what it is for */
    private const array RULES = ['connect-src' => 'uploads', 'img-src' => 'pictures', 'media-src' => 'video'];

    protected $signature = 'portal:check-storage-origin';

    protected $description = 'Compare the storage origin the API signs for with the one the live portal lets a browser use (read-only).';

    public function handle(): int
    {
        $signed = $this->signedOrigin();
        if ($signed === null) {
            $this->error('NOT OK: the API could not sign a storage address (disk `media`).');

            return self::FAILURE;
        }
        $this->line('The API signs storage addresses for: '.$signed);

        $portal = config('portal.url');
        if (! is_string($portal) || self::originOf($portal) === null) {
            $this->error('NOT OK: this server has no portal address (FRONTEND_PORTAL_URL), so the portal cannot be read.');

            return self::FAILURE;
        }
        $this->line('The portal is read at: '.self::originOf($portal));

        try {
            $response = Http::timeout(15)->get($portal);
        } catch (Throwable $e) {
            $this->error('NOT OK: the portal did not answer ('.class_basename($e).').');

            return self::FAILURE;
        }
        $policy = $response->header('Content-Security-Policy');
        if ($policy === '') {
            $this->error('NOT OK: the portal answered '.$response->status().' without a Content-Security-Policy header. Is this the portal, and were its headers deployed?');

            return self::FAILURE;
        }

        $directives = self::directives($policy);
        $ok = true;
        foreach (self::RULES as $rule => $use) {
            $sources = $directives[$rule] ?? $directives['default-src'] ?? [];
            $allowed = in_array($signed, $sources, true);
            $ok = $ok && $allowed;
            $others = array_values(array_filter($sources, static fn (string $s): bool => self::originOf($s) !== null));
            $this->line(sprintf('%s  %s (%s)%s', $allowed ? 'OK    ' : 'NOT OK', $rule, $use, $allowed ? '' : ': allows '.($others === [] ? 'no other origin' : implode(', ', $others))));
        }
        if (! $ok) {
            $this->error('NOT OK: rebuild the portal with CATALYST_PORTAL_STORAGE_ORIGIN='.$signed.', or set the API\'s address style back (AWS_USE_PATH_STYLE_ENDPOINT).');

            return self::FAILURE;
        }
        $this->info('OK: the portal allows the storage origin for uploads, pictures and video.');

        return self::SUCCESS;
    }

    private function signedOrigin(): ?string
    {
        try {
            $disk = Storage::disk('media');

            return $disk instanceof FilesystemAdapter ? self::originOf($disk->temporaryUrl('portal/origin-check', now()->addMinute())) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** `https://host[:port]` of an address, as a browser compares it (lower case, no default port); null when it is not a web address. */
    private static function originOf(string $address): ?string
    {
        $parts = parse_url($address);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['https', 'http'], true)) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        $default = $scheme === 'https' ? 443 : 80;

        return $scheme.'://'.strtolower($parts['host']).($port === null || $port === $default ? '' : ':'.$port);
    }

    /** @return array<string, list<string>> directive => its sources, origins normalised */
    private static function directives(string $policy): array
    {
        $out = [];
        foreach (explode(';', $policy) as $part) {
            $words = preg_split('/\s+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $name = strtolower((string) array_shift($words));
            if ($name !== '' && ! isset($out[$name])) {
                $out[$name] = array_map(static fn (string $w): string => self::originOf($w) ?? $w, $words);
            }
        }

        return $out;
    }
}
