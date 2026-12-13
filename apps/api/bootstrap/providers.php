<?php

declare(strict_types=1);

use App\Modules\Admin\AdminServiceProvider;
use App\Modules\Agencies\AgenciesServiceProvider;
use App\Modules\Ai\AiServiceProvider;
use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Boards\BoardsServiceProvider;
use App\Modules\Brands\BrandsServiceProvider;
use App\Modules\Campaigns\CampaignsServiceProvider;
use App\Modules\Contracts\ContractsServiceProvider;
use App\Modules\Creators\CreatorsServiceProvider;
use App\Modules\Editing\EditingServiceProvider;
use App\Modules\Erasure\ErasureServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Messaging\MessagingServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Portal\PortalServiceProvider;
use App\Modules\Strategy\StrategyServiceProvider;
use App\Modules\TalentPools\TalentPoolsServiceProvider;
use App\Modules\TrackedJobs\TrackedJobsServiceProvider;
use App\Modules\Waves\WavesServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\TestHelpers\TestHelpersServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,

    // Domain modules — see docs/02-CONVENTIONS.md §1, §2.2.
    // Order: alphabetical. Modules communicate via events, not service-provider order.
    AdminServiceProvider::class,
    AgenciesServiceProvider::class,
    AiServiceProvider::class,
    AuditServiceProvider::class,
    BoardsServiceProvider::class,
    BrandsServiceProvider::class,
    CampaignsServiceProvider::class,
    ContractsServiceProvider::class,
    CreatorsServiceProvider::class,
    EditingServiceProvider::class,
    ErasureServiceProvider::class,
    IdentityServiceProvider::class,
    MessagingServiceProvider::class,
    NotificationsServiceProvider::class,
    PaymentsServiceProvider::class,
    PortalServiceProvider::class,
    StrategyServiceProvider::class,
    TalentPoolsServiceProvider::class,
    TrackedJobsServiceProvider::class,
    WavesServiceProvider::class,

    // E2E / Playwright support. The provider is itself a no-op outside
    // of `local` and `testing` environments and when `TEST_HELPERS_TOKEN`
    // is unset — see app/TestHelpers/README.md for the gating contract.
    TestHelpersServiceProvider::class,
];
