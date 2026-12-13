<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Http\Requests\ToggleFeatureFlagRequest;
use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Creators\Features\ApplicationNotificationsEnabled;
use App\Modules\Creators\Features\AssignmentOfferEditEnabled;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Features\CampaignRegionRestrictionEnabled;
use App\Modules\Creators\Features\ContractSigningEnabled;
use App\Modules\Creators\Features\CreatorPayoutMethodEnabled;
use App\Modules\Creators\Features\IncompleteCreatorNudgeEnabled;
use App\Modules\Creators\Features\JobPostedNotificationsEnabled;
use App\Modules\Creators\Features\KycVerificationEnabled;
use App\Modules\Creators\Features\MissingCreatorMailsEnabled;
use App\Modules\Creators\Features\PerCampaignContractEnabled;
use App\Modules\Creators\Features\PlatformAutomationsEnabled;
use App\Modules\Creators\Features\PostVerifiedMailEnabled;
use App\Modules\Creators\Features\PushNotificationsEnabled;
use App\Modules\Creators\Features\SocialVerificationEnabled;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Erasure\Features\AccountErasureExecuteEnabled;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Features\AccountDeletionEnabled;
use App\Modules\Messaging\Features\MessagesV2CreatorInboxEnabled;
use App\Modules\Messaging\Features\MessagesV2EditSearchEnabled;
use App\Modules\Messaging\Features\MessagesV2InboxEnabled;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Admin feature-flag toggle (Sprint 13, D-6).
 *
 *   GET  /api/v1/admin/feature-flags             — list every flag + state
 *   POST /api/v1/admin/feature-flags/{flag}      — flip it (reason required)
 *
 * The toggle is the RUNTIME mutation path (docs/feature-flags.md): flags
 * are DB-backed Pennant (the `database` store), so `Feature::activate()` /
 * `Feature::deactivate()` write the global (scope-less) row and the change
 * is live without a deploy. Phase 1 is platform-level on/off only — no
 * per-tenant overrides (tech-debt), so we toggle with no scope argument.
 *
 * Every flip writes a transactional `feature_flag.toggled` audit row with
 * a MANDATORY reason and `{flag, enabled}` metadata — the audit log is the
 * only record of WHY (the `features` table holds only the value).
 *
 * Cross-agency / tenant-less BY DESIGN — a platform capability switch, not
 * an agency-scoped resource. Gated by the platform_admin bounded bypass.
 */
final class AdminFeatureFlagController
{
    /**
     * The admin-toggleable flag registry. Keyed by the Pennant name (the
     * `*Enabled::NAME` constant — the single source of the string), valued
     * with display metadata for the SPA. This is the allowlist: a name not
     * present here is rejected by `toggle()` (a typo can't flip an
     * arbitrary Pennant key).
     *
     * @var array<string, array{label: string, description: string}>
     */
    private const FLAGS = [
        KycVerificationEnabled::NAME => [
            'label' => 'KYC verification',
            'description' => 'Gates the creator KYC step + the /integrations/kyc surface.',
        ],
        CreatorPayoutMethodEnabled::NAME => [
            'label' => 'Creator payout method',
            'description' => 'Gates creator payout-method capture in the wizard.',
        ],
        ContractSigningEnabled::NAME => [
            'label' => 'Contract signing',
            'description' => 'Gates the contract-signing step across the creator surface.',
        ],
        SocialVerificationEnabled::NAME => [
            'label' => 'Social verification',
            'description' => 'Gates social-account verification in the wizard.',
        ],
        PerCampaignContractEnabled::NAME => [
            'label' => 'Per-campaign contracts',
            'description' => 'Switches contract scope to per-campaign instead of per-creator.',
        ],
        IncompleteCreatorNudgeEnabled::NAME => [
            'label' => 'Incomplete-creator nudge',
            'description' => 'Sends a one-time email to creators sitting incomplete for 48+ hours.',
        ],
        JobPostedNotificationsEnabled::NAME => [
            'label' => 'Job-posted notifications',
            'description' => 'Tells an agency’s roster when a campaign is listed on the jobs board.',
        ],
        ApplicationNotificationsEnabled::NAME => [
            'label' => 'Application notifications',
            'description' => 'Emails the jobs-board application notices (applied, accepted, declined). In-app rows are unaffected.',
        ],
        MissingCreatorMailsEnabled::NAME => [
            'label' => 'Missing creator mails (invite + debounced message)',
            'description' => 'Emails a campaign invite (fresh, re-offer, or counter-response) and a debounced new-message notice. Gates mail only — the invite in-app row and both immediate message in-app rows are unaffected.',
        ],
        PlatformAutomationsEnabled::NAME => [
            'label' => 'Platform automations',
            'description' => 'Lets configured automation rules act. With this off, rules can still be created and enabled but never fire — the kill switch for every rule at once.',
        ],
        PostVerifiedMailEnabled::NAME => [
            'label' => 'Post-verified mail',
            'description' => 'Emails the creator when their post passes automatic verification. Gates mail only — the in-app row is unaffected. Do not arm until production runs a real (non-mock) verification driver.',
        ],
        PushNotificationsEnabled::NAME => [
            'label' => 'Push notifications',
            'description' => 'Sends push notifications to creators\' devices. Gates sending only — device registration and in-app rows are unaffected. Do not arm until the FCM credential is set and `push:test --validate-only` has passed.',
        ],
        AccountDeletionEnabled::NAME => [
            'label' => 'Account deletion (creator request)',
            'description' => 'Lets a creator request deletion of their own account (the endpoint, the confirmation mail and the Security page entry). Off: no request can be made; a request already made stays pending and can still be cancelled by signing in. Do not arm before the Part A and Part B deploy, and before the build-3 walk has passed.',
        ],
        CampaignRegionRestrictionEnabled::NAME => [
            'label' => 'Campaign region restriction',
            'description' => 'Lets an agency limit who can apply to a listed campaign to the creators in its listed regions. Off: the switch cannot be turned on, nobody is region-locked and fan-out is unchanged. Creators outside the regions still see the job when it is on; invitations are never affected.',
        ],
        CampaignBrandExclusivityEnabled::NAME => [
            'label' => 'Campaign brand exclusivity',
            'description' => 'Lets an agency stop the creators selected for a campaign from applying to campaigns of chosen brands. Off: the setting cannot be saved, nobody is blocked and the job-posted email is unchanged. A blocked creator still sees the job, with Apply replaced by "Not available to you"; agency invites are never blocked and existing applications are left alone. Arm after the web deploy.',
        ],
        AssignmentOfferEditEnabled::NAME => [
            'label' => 'Assignment offer edit',
            'description' => 'Lets an agency edit the offer amount of an assignment until a contract is sent or payment starts. Each edit notifies the creator (in-app, push and email) and writes a line in the conversation. Off: the endpoint answers 404 and nothing is sent.',
        ],
        MessagesV2InboxEnabled::NAME => [
            'label' => 'Messages v2: unified inbox',
            'description' => 'Turns on the unified agency inbox (direct and campaign conversations in one list, with brand and campaign filters and Mine/All) and the relationship-owner reassign endpoint. Off: the endpoints answer 404 and the agency Messages page is the previous one. Arm after the web deploy.',
        ],
        MessagesV2EditSearchEnabled::NAME => [
            'label' => 'Messages v2: edit, delete and search',
            'description' => 'Lets a sender edit a message for 15 minutes and delete it at any time, and turns on the agency message search. Off: the edit, delete and search endpoints answer 404 and nothing is written. Arm only after TestFlight build 4 is live: an older app renders a deleted message as a blank bubble.',
        ],
        MessagesV2CreatorInboxEnabled::NAME => [
            'label' => 'Messages v2: creator inbox',
            'description' => 'Turns on the creator unified inbox (direct and campaign conversations in one list, with the Brand · Campaign tag) and the creator message search. Off: the two endpoints answer 404 and the creator Messages page is the previous list of agency conversations. Arm after the web deploy and the native build 5 walk.',
        ],
        WavesEnabled::NAME => [
            'label' => 'Waves and client files',
            'description' => 'Turns on the Client files and Waves panels on the Brand page, the New wave dialog, the wave page and the endpoints behind them. Off: those panels are not shown and the endpoints answer 404; nothing else on the Brand page changes. Arm after the web deploy.',
        ],
        StrategyEnabled::NAME => [
            'label' => 'Strategy workspace',
            'description' => 'PL-2: the Strategy & Scripts workspace on a wave (USPs and personas first) and the endpoints behind it. Needs the Waves flag: with Waves off nothing shows. Off: the endpoints answer 404 and the wave page is exactly as PL-1 left it. Arm after the web deploy.',
        ],
        CreatorsScriptsEnabled::NAME => [
            'label' => 'Creators and scripts',
            'description' => 'PL-3: the Creators step of the Strategy workspace (picking, matching and recording the client\'s decision on a wave\'s creators) and the endpoints behind it. Needs the Waves flag and the Strategy flag. Off: the endpoints answer 404, the board shows no "In wave" marker and the wave and campaign pages are exactly as PL-2 left them. Arm after the web deploy.',
        ],
        PortalEnabled::NAME => [
            'label' => 'Client portal',
            'description' => 'PL-4: the brand\'s own people sign in with their email and a one-time code and look at what the agency shares; the Client access section on the Brand page. Needs the Waves, Strategy and Creators and scripts flags. Off: the agency endpoints answer 404, the portal answers as an unknown address, and the Brand page is exactly as PL-3 left it. Arm only after the portal subdomain, certificate and mail sender are confirmed.',
        ],
        ClientOnboardingEnabled::NAME => [
            'label' => 'Client onboarding',
            'description' => 'PL-6X: the onboarding questionnaire the brand\'s own people fill in in the portal (35 questions, autosave, files up to 300 MB), "Send questionnaire", the answers page, question comments and "Use as starting USPs" on the agency side; the Portal Home, Files and Team pages later. Needs the Client portal flag (and so the flags it needs). Off: every questionnaire endpoint answers 404 and the Brand page and the portal are exactly as PL-6 left them. The 300 MB limit of the agency Client files follows this flag (100 MB while off). Arm only after the portal CSP and the bucket CORS name each other.',
        ],
        HandoffEnabled::NAME => [
            'label' => 'Hand-off and footage',
            'description' => 'PL-6: what creators are told on a for-a-wave campaign (candidate wording, silent application acceptance, "not selected", no draft form), and later the brief and footage. Needs the Waves, Strategy, Creators and scripts and Client portal flags. Off: every wave endpoint answers 404 and creators and agencies see exactly what PL-5 left. Arm only after a creator app build that contains PL-6.1 is out.',
        ],
        EditingEnabled::NAME => [
            'label' => 'Video editing',
            'description' => 'PL-7: the Editor role (an agency member who sees only editing work), editing jobs made when a creator\'s footage is approved, assignment and the open pool, the editing spec and brand kit, and later final ads and the review player. Needs the Hand-off and footage flag (and so the flags it needs). Off: no editor can be invited or accept, every editing endpoint answers 404 and the agency pages are exactly as PL-6 left them. An editor who already exists stays walled off either way. Arm after the web deploy.',
        ],
        ClientAdReviewEnabled::NAME => [
            'label' => 'Client ad review',
            'description' => 'PL-8: the agency sends approved ads to the brand in named batches; the brand\'s people watch the version that was sent, comment and decide in the portal. Needs the Video editing and Client portal flags (and so the flags they need). Off: every batch and portal ad endpoint answers 404 (the portal its one fixed 404), and the agency pages and the portal are exactly as PL-7 left them. Arm only after the portal sign-in across two addresses is proven on the environment, and the bucket CORS allows the portal for media.',
        ],
        AiEnabled::NAME => [
            'label' => 'AI drafts',
            'description' => 'PL-9: a person at the agency asks for a draft of the USPs or of the messaging matrix, changes it, and accepts it or throws it away; nothing is ever accepted without a person. Needs the Strategy flag (and so the waves flag). No draft can be asked until the spending limits are set on the AI limits page here. Off: every AI endpoint answers 404, nothing is sent and nothing is spent. Do NOT turn it on in production before the privacy text is live and the route for production is ruled.',
        ],
        MemberRemovalEnabled::NAME => [
            'label' => 'Member removal',
            'description' => 'PL-7.1: a platform admin removes a member from an agency on the agency page here, with a reason (kept only in the audit log). The member is refused on that agency from their next request, gets one mail without the reason, and an editor\'s unfinished jobs go back to the pool; their account and their work stay. The last admin of an agency can never be removed. Needs no other flag. Off: no Remove action and the endpoint answers 404; anyone already removed stays removed.',
        ],
        AccountErasureExecuteEnabled::NAME => [
            'label' => 'Account erasure (admin Erase button)',
            'description' => 'Lets a platform admin erase one creator account from the erasure queue. Irreversible. Off: the Erase button and its endpoint answer 409; the queue, the hold, the plan view and the command are unaffected, and an erasure already started is not stopped. Turn it on with a reason for one named account and off again after; never leave it on.',
        ],
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorizePlatformAdmin($request);

        $data = [];
        foreach (self::FLAGS as $name => $meta) {
            $data[] = [
                'id' => $name,
                'type' => 'feature_flags',
                'attributes' => [
                    'name' => $name,
                    'label' => $meta['label'],
                    'description' => $meta['description'],
                    'enabled' => Feature::active($name),
                ],
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function toggle(ToggleFeatureFlagRequest $request, string $flag): JsonResponse
    {
        $this->authorizePlatformAdmin($request);

        if (! array_key_exists($flag, self::FLAGS)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $admin = $request->user();
        $enabled = $request->enabled();
        $reason = $request->reason();
        $before = Feature::active($flag);

        DB::transaction(function () use ($flag, $enabled, $reason, $admin, $before): void {
            if ($enabled) {
                Feature::activate($flag);
            } else {
                Feature::deactivate($flag);
            }

            Audit::log(
                action: AuditAction::FeatureFlagToggled,
                actor: $admin,
                reason: $reason,
                before: ['enabled' => $before],
                after: ['enabled' => $enabled],
                metadata: ['flag' => $flag, 'enabled' => $enabled],
            );
        });

        return response()->json([
            'data' => [
                'id' => $flag,
                'type' => 'feature_flags',
                'attributes' => [
                    'name' => $flag,
                    'label' => self::FLAGS[$flag]['label'],
                    'description' => self::FLAGS[$flag]['description'],
                    'enabled' => Feature::active($flag),
                ],
            ],
        ]);
    }

    private function authorizePlatformAdmin(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            abort(Response::HTTP_UNAUTHORIZED);
        }
        if ($user->type !== UserType::PlatformAdmin) {
            abort(Response::HTTP_FORBIDDEN);
        }
    }
}
