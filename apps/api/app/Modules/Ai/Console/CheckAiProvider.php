<?php

declare(strict_types=1);

namespace App\Modules\Ai\Console;

use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;
use Illuminate\Console\Command;

/**
 * PL-9.1: `php artisan ai:check`, by hand, after the key is set. Asks the provider to COUNT one fixed, invented sentence: it proves the key, the
 * model's name and the way out of the server, writes no draft and touches no limit. Prints one word and, when it fails, the kind of the error.
 * Never the key, never a text, never the provider's own message.
 */
final class CheckAiProvider extends Command
{
    protected $signature = 'ai:check';

    protected $description = 'Check that the AI provider answers (a token count of an invented sentence). Prints "worked" or the kind of error.';

    public function handle(AiProvider $provider): int
    {
        $this->line('provider: '.$provider->name());
        $why = $provider->unavailable();
        if ($why !== null) {
            $this->error('not ready: '.$why);

            return self::FAILURE;
        }

        try {
            $provider->countInput(new AiRequest('Answer in one word.', 'An invented sentence about an invented soap.', ['type' => 'object'], 16));
        } catch (AiProviderFailure $e) {
            $this->error('failed: '.$e->failureCode);

            return self::FAILURE;
        }
        $this->info('worked');

        return self::SUCCESS;
    }
}
