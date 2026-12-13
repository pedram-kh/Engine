<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers\Off;

use App\Modules\Ai\Provider\AiAnswer;
use App\Modules\Ai\Provider\AiPrice;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Provider\AiRequest;

/** AI is switched off on this server whatever the flag says. Also what an unknown word in the setting means. */
final class OffAiProvider implements AiProvider
{
    public function name(): string
    {
        return 'off';
    }

    public function unavailable(): string
    {
        return 'off';
    }

    public function model(): ?string
    {
        return null;
    }

    public function price(): AiPrice
    {
        throw new AiProviderFailure(AiProviderFailure::UNAVAILABLE);
    }

    public function countInput(AiRequest $request): int
    {
        throw new AiProviderFailure(AiProviderFailure::UNAVAILABLE);
    }

    public function complete(AiRequest $request): AiAnswer
    {
        throw new AiProviderFailure(AiProviderFailure::UNAVAILABLE);
    }
}
