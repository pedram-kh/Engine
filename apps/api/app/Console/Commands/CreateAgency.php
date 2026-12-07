<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Enums\Locale;
use App\Modules\Agencies\Models\Agency;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Production-safe agency bootstrap: the first agency of an environment.
 *
 *   php artisan agency:create "Example Agency" --slug=example-agency --country=PT
 *
 * Creates ONE `agencies` row with the defaults a live agency has (tier `pilot`, status
 * `active`, active, the two settings the pilot agency carries). It creates no user,
 * sends no mail and switches no feature flag. The next step is
 * `php artisan admin:create <email> --agency=<slug>`.
 *
 * Deliberately NOT idempotent: an existing slug, soft-deleted or not, aborts and
 * changes nothing (the same stance as `admin:create`).
 *
 * Validation mirrors what the API already enforces: a two-letter upper-case country
 * code and a three-letter upper-case currency code (the backend rules are `size:2` /
 * `size:3`; the country picker list lives in the frontend registry, the backend has
 * none), and a default language from {@see Locale} (the 24 EU content languages the
 * agency default-language field is validated against).
 *
 * No audit entry: no console command in this codebase writes one (`admin:create`
 * does not either), so none is invented here.
 */
final class CreateAgency extends Command
{
    private const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    protected $signature = 'agency:create
        {name : Display name of the agency}
        {--slug= : URL slug (required): lower-case letters, digits and hyphens}
        {--country= : Two-letter ISO 3166-1 country code (required), e.g. PT}
        {--currency=EUR : Three-letter default currency code}
        {--language=en : Default language (one of the 24 EU languages, e.g. en)}';

    protected $description = 'Create one agency (no user, no mail, no flag). Next: admin:create <email> --agency=<slug>.';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        if ($name === '' || mb_strlen($name) > 160) {
            $this->error('The name is required and at most 160 characters.');

            return self::FAILURE;
        }

        $slug = trim((string) ($this->option('slug') ?? ''));
        if ($slug === '' || strlen($slug) > 64 || preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            $this->error('--slug is required: lower-case letters, digits and hyphens only, at most 64 characters (e.g. example-agency).');

            return self::FAILURE;
        }

        $country = trim((string) ($this->option('country') ?? ''));
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $this->error('--country is required: a two-letter upper-case ISO country code (e.g. PT).');

            return self::FAILURE;
        }

        $currency = trim((string) $this->option('currency'));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $this->error('--currency must be a three-letter upper-case code (e.g. EUR).');

            return self::FAILURE;
        }

        $language = trim((string) $this->option('language'));
        if (! in_array($language, Locale::values(), true)) {
            $this->error(sprintf('--language must be one of: %s', implode(', ', Locale::values())));

            return self::FAILURE;
        }

        if (Agency::query()->withTrashed()->where('slug', $slug)->exists()) {
            $this->error(sprintf(
                'An agency with slug "%s" already exists (possibly soft-deleted). This command never updates existing agencies.',
                $slug,
            ));

            return self::FAILURE;
        }

        try {
            Agency::query()->create([
                'name' => $name,
                'slug' => $slug,
                'country_code' => $country,
                'default_currency' => $currency,
                'default_language' => $language,
                'subscription_tier' => 'pilot',
                'subscription_status' => 'active',
                'settings' => [
                    'blacklist_notification_default' => false,
                    'escrow_funding_moment' => 'on_contract_sign',
                ],
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->error(sprintf('An agency with slug "%s" already exists. Nothing was changed.', $slug));

            return self::FAILURE;
        }

        $this->info(sprintf('Agency created: %s (%s)', $name, $slug));
        $this->line(sprintf('Next step: php artisan admin:create <email> --agency=%s', $slug));

        return self::SUCCESS;
    }
}
