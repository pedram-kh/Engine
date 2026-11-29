<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Brands\Models\Brand;
use App\Modules\Portal\Models\BrandPortal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * The portal address of a brand (PL-4.1): `{portal url}/b/{key}`. The key is random (16 characters of a 32-letter alphabet,
 * 80 bits), created once with the first client person and never changed, so a shared link keeps working. The page
 * a key opens knows nothing about the brand until someone has signed in (plan B4, narrowed by ruling 2).
 */
final class BrandPortalAddress
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function find(Brand $brand): ?BrandPortal
    {
        return BrandPortal::query()->where('brand_id', $brand->id)->first();
    }

    /** Call inside the write transaction that already holds the brand row lock. */
    public function ensure(Brand $brand): BrandPortal
    {
        $existing = $this->find($brand);
        if ($existing !== null) {
            return $existing;
        }

        for ($try = 0; $try < 5; $try++) {
            try {
                return BrandPortal::query()->create([
                    'agency_id' => $brand->agency_id,
                    'brand_id' => $brand->id,
                    'public_key' => self::newKey(),
                ]);
            } catch (QueryException $e) {
                if ($try === 4) {
                    throw $e;
                }
            }
        }

        throw new \LogicException('unreachable');
    }

    public static function newKey(): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 16; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }

    public static function url(string $key): ?string
    {
        $base = (string) config('portal.url', '');

        return $base === '' ? null : rtrim($base, '/').'/b/'.$key;
    }

    public static function isWellFormed(string $key): bool
    {
        return Str::length($key) === 16 && preg_match('/^[a-hjkmnp-z2-9]{16}$/', $key) === 1;
    }
}
