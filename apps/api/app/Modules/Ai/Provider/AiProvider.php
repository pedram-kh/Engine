<?php

declare(strict_types=1);

namespace App\Modules\Ai\Provider;

/**
 * The one door to a language model (PL-9.1, plan §2.4). Three versions: fake (the default, and the only one in tests), the real one in its own
 * folder under `Providers/`, and off. Which one is a setting (`integrations.ai.driver`). An architecture test fails when any other file
 * names the real one, so changing the provider means one folder and one setting.
 */
interface AiProvider
{
    /** A short word for the log (`ai_runs.provider`). */
    public function name(): string;

    /** Null when a run may start; otherwise a code that says why not (`off`, `no_key`, `production_route_open`, ...). Sends nothing. */
    public function unavailable(): ?string;

    public function model(): ?string;

    /** What the model costs. Only asked when {@see self::unavailable()} is null: a model without a known price is not available. */
    public function price(): AiPrice;

    /**
     * How many tokens the request would count as, the PDF included. Costs nothing.
     *
     * @throws AiProviderFailure
     */
    public function countInput(AiRequest $request): int;

    /** @throws AiProviderFailure */
    public function complete(AiRequest $request): AiAnswer;
}
