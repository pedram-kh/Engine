<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Http\Controllers\Concerns\ResolvesStrategyRoute;
use App\Modules\Strategy\StrategyLimits;
use App\Modules\Waves\Models\WaveMarket;
use RuntimeException;

/**
 * A refused strategy write, carrying the API error `code`, the HTTP status (422 unless stated) and optional `meta`.
 * Thrown by the strategy services, mapped by the controllers through {@see ResolvesStrategyRoute}.
 */
final class StrategyRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function __construct(
        public readonly string $errorCode,
        string $title,
        public readonly int $status = 422,
        public readonly ?array $meta = null,
    ) {
        parent::__construct($title);
    }

    /** PL-6.2 Q1: the client's answer on a creator, or on a script version, that was already sent to the creator. */
    public static function answerLockedAfterSend(): self
    {
        return new self('answer.locked_after_send', 'This was already sent to the creator, so it can no longer be changed here.', 409);
    }

    public static function brandArchived(): self
    {
        return new self('wave.brand_archived', 'An archived brand is read-only; restore it before changing its waves.');
    }

    public static function uspMaxReached(): self
    {
        return new self('usp.max_reached', 'A wave has at most 6 USPs.');
    }

    public static function uspOrderMismatch(): self
    {
        return new self('usp.order_mismatch', 'The USPs changed since the page was loaded; reload and drag again.');
    }

    /**
     * @param  list<array{kind: string, persona: string, market: string, code: string, title: string, level: string|null, explanation: string}>  $affected
     */
    public static function uspInUse(array $affected): self
    {
        return new self(
            'usp.in_use',
            'Personas or matrix cells use this USP; confirm to remove it together with them.',
            409,
            ['count' => count($affected), 'affected' => $affected],
        );
    }

    public static function uspInUseForbidden(): self
    {
        return new self('forbidden', 'Only an admin or manager can delete a USP that personas use.', 403);
    }

    public static function personaMaxReached(WaveMarket $market): self
    {
        return new self('persona.max_reached', "A market has at most 8 personas ({$market->name}).", 422, ['market' => $market->ulid]);
    }

    public static function personaMarketNotInWave(string $market): self
    {
        return new self('persona.market_not_in_wave', 'That market is not one of this wave\'s markets.', 422, ['market' => $market]);
    }

    public static function personaCodeTaken(string $code): self
    {
        return new self('persona.code_taken', "The code {$code} is already used by another persona of this market.");
    }

    public static function personaCopyExceedsCap(int $target, int $copying): self
    {
        return new self(
            'persona.copy_exceeds_cap',
            'Copying would give the market more than 8 personas; nothing was copied.',
            422,
            ['target_count' => $target, 'copy_count' => $copying, 'max' => 8],
        );
    }

    public static function personaCopyInvalid(): self
    {
        return new self('persona.copy_invalid', 'Copy needs two different markets of this wave, and personas of the source market.');
    }

    public static function angleAlreadyLinked(): self
    {
        return new self('angle.already_linked', 'This persona already has an angle on that USP.');
    }

    public static function angleSyncedReadOnly(): self
    {
        return new self('angle.synced_read_only', 'This angle is synced from the messaging matrix; change it there.');
    }

    public static function angleNoMatrixLine(): self
    {
        return new self('angle.no_matrix_line', 'The matrix has no Priority or Support message line for this persona and USP.');
    }

    public static function angleNothingToResolve(): self
    {
        return new self('angle.nothing_to_resolve', 'The angle and the matrix line already say the same.');
    }

    public static function conflict(): self
    {
        return new self('strategy.conflict', 'Someone changed this at the same moment; reload and try again.', 409);
    }

    // ---- PL-2.3: concepts ----

    public static function conceptMarketRequired(): self
    {
        return new self('concept.market_required', 'Pass the market (its id) to list its concepts.');
    }

    public static function conceptNotFound(): self
    {
        return new self('not_found', 'Not found.', 404);
    }

    public static function conceptMarketFull(WaveMarket $market): self
    {
        return new self('concept.market_full', 'A market has at most 30 concepts ('.$market->name.').', 422, ['market' => $market->ulid, 'max' => StrategyLimits::CONCEPT_MAX_PER_MARKET]);
    }

    public static function conceptPersonaInvalid(): self
    {
        return new self('concept.persona_invalid', 'The persona must be one of the personas of the concept\'s market.');
    }

    public static function conceptUspModeRequired(): self
    {
        return new self('concept.usp_mode_required', 'Changing the persona needs a choice for the USP chips: keep them or replace them.');
    }

    public static function conceptDeleteDecidedForbidden(): self
    {
        return new self('forbidden', 'Only an admin or manager can delete a concept the client has decided on.', 403);
    }

    public static function conceptDeleteFailed(): self
    {
        return new self('concept.delete_failed', 'A stored image could not be deleted; nothing was removed. Try again.', 500);
    }

    public static function conceptDuplicateFailed(): self
    {
        return new self('concept.duplicate_failed', 'The images could not be copied; no copy was made. Try again.', 500);
    }

    /**
     * @param  array<int, array{concept: string, number: int, title: string, status: string}>  $affected
     */
    public static function personaInUseByConcepts(array $affected): self
    {
        return new self(
            'persona.in_use_by_concepts',
            'Concepts use this persona. Move them to another persona or delete them first.',
            422,
            ['count' => count($affected), 'affected' => $affected],
        );
    }

    public static function linkInvalidUrl(string $why): self
    {
        return new self('link.invalid_url', $why);
    }

    public static function linksFull(): self
    {
        return new self('concept_link.limit_count', 'A concept has at most '.StrategyLimits::LINKS_PER_CONCEPT.' links.', 422, ['max' => StrategyLimits::LINKS_PER_CONCEPT]);
    }

    public static function imageLimitCount(int $used): self
    {
        return new self('concept_image.limit_count', 'A concept has at most '.StrategyLimits::IMAGES_PER_CONCEPT.' images.', 422, ['used' => $used, 'max' => StrategyLimits::IMAGES_PER_CONCEPT]);
    }

    public static function imageLimitBytes(int $usedBytes, int $askedBytes): self
    {
        return new self('concept_image.limit_bytes', 'The images of a concept add up to at most 300 MB.', 422, ['used_bytes' => $usedBytes, 'asked_bytes' => $askedBytes, 'max_bytes' => StrategyLimits::IMAGE_TOTAL_BYTES]);
    }

    public static function imageInvalid(string $why): self
    {
        return new self('concept_image.invalid', $why);
    }

    public static function imageUnknownUpload(): self
    {
        return new self('concept_image.unknown_upload', 'This upload is not reserved on this concept, or it expired. Start the upload again.');
    }

    public static function imageAlreadyCompleted(): self
    {
        return new self('concept_image.already_completed', 'This upload was already completed.');
    }

    public static function decisionInvalid(string $why): self
    {
        return new self('concept.decision_invalid', $why);
    }

    public static function conflict404(): self
    {
        return new self('not_found', 'Not found.', 404);
    }

    public static function conceptUspInvalid(): self
    {
        return new self('concept.usp_invalid', 'A USP chip must be a USP of this wave.');
    }

    public static function imageDeleteFailed(): self
    {
        return new self('concept_image.delete_failed', 'The stored image could not be deleted; nothing was removed. Try again.', 500);
    }

    /** PL-2.5 (Q1): marking a step that has no data at all (no USP, no persona in the market, no cell set) is refused. */
    public static function nothingToComplete(): self
    {
        return new self('strategy.nothing_to_complete', 'There is nothing to mark as complete yet.');
    }

    /** PL-2.5: a per-market step needs its market; USPs are per wave and refuse one. */
    public static function stepMarket(bool $required): self
    {
        return $required
            ? new self('strategy.market_required', 'This step is per market: say which market.')
            : new self('strategy.market_not_allowed', 'USPs are per wave, not per market.');
    }

    /** PL-2.5: a thread holds at most 100 notes. */
    public static function noteThreadFull(): self
    {
        return new self('note.thread_full', 'A thread holds at most 100 notes.');
    }

    /** PL-2.5 (K4): only the author edits a note; only the author, an admin or a manager deletes it. */
    public static function noteForbidden(): self
    {
        return new self('note.forbidden', 'You cannot change this note.', 403);
    }

    /** PL-2.5: a note body is 1 to 2000 characters of plain text. */
    public static function noteBodyInvalid(): self
    {
        return new self('note.body_invalid', 'A note is 1 to 2000 characters.');
    }

    // ── PL-3.1 creators ──────────────────────────────────────────────────────────────────────────────────────────────

    public static function creatorCampaignRequired(): self
    {
        return new self('wave_creator.campaign_required', 'This wave has no campaign yet. Link or create one first.');
    }

    /** One body for "does not exist", "not eligible" and "erased": the endpoint must not probe the creators table. */
    public static function creatorNotEligible(): self
    {
        return new self('wave_creator.not_eligible', 'That creator cannot be added to this wave.');
    }

    /**
     * PL-6.1 (walk ruling): a creator whose assignment on the wave's campaign ended as declined or not selected is not put in a slot
     * from the picker: a slot of a creator who cannot be reached would be dead. The way back is the campaign's "Invite creators".
     */
    public static function creatorInviteAgainFirst(): self
    {
        return new self('wave_creator.invite_again_first', 'Invite this creator again from the campaign first.');
    }

    /**
     * @param  string|null  $market  the ulid of the market the creator is already in
     */
    public static function creatorAlreadyInWave(?string $market): self
    {
        return new self('wave_creator.already_in_wave', 'That creator is already in this wave.', 422, $market === null ? null : ['market' => $market]);
    }

    public static function creatorCapReached(string $scope, int $max): self
    {
        return new self('wave_creator.cap_reached', $scope === 'market' ? "A market has at most {$max} creators." : "A wave has at most {$max} creators.", 422, ['scope' => $scope, 'max' => $max]);
    }

    public static function creatorPersonaMarketMismatch(): self
    {
        return new self('wave_creator.persona_market_mismatch', 'That persona does not belong to this market of the wave.');
    }

    public static function creatorSlotCodeTaken(string $code): self
    {
        return new self('wave_creator.slot_code_taken', "The code {$code} is already used in this market.", 422, ['code' => $code]);
    }

    public static function creatorRemoveBlockedInWork(): self
    {
        return new self('wave_creator.remove_blocked_in_work', 'This creator\'s card is in Filming or later. Move the card back first.');
    }

    public static function creatorReplaceSame(): self
    {
        return new self('wave_creator.replace_same_creator', 'Pick a different creator to replace this one.');
    }

    public static function creatorDecisionInvalid(string $message): self
    {
        return new self('wave_creator.decision_invalid', $message);
    }

    /** A concept that scripts are written from cannot be deleted, by anyone. Archived scripts count: they can come back. */
    public static function conceptInUseByScripts(int $count): self
    {
        $words = $count === 1 ? '1 script uses' : "{$count} scripts use";

        return new self('concept.in_use_by_scripts', "{$words} this concept (archived scripts count too). Give them another concept, or delete them first.", 422, ['count' => $count]);
    }

    /** A persona that creators are matched to cannot be deleted (the same rule as concepts: unmatch them first). */
    public static function personaInUseByCreators(int $count): self
    {
        return new self('persona.in_use_by_creators', 'Creators are matched to this persona. Match them to another persona or none first.', 422, ['count' => $count]);
    }

    // ── PL-3.2a scripts ──────────────────────────────────────────────────────────────────────────────────────────────

    /** The creator already has the most LIVE scripts a wave allows (archived scripts do not count). */
    public static function scriptLimitReached(): self
    {
        $max = StrategyLimits::SCRIPTS_PER_CREATOR;

        return new self('wave_script.limit_reached', "A creator has at most {$max} scripts in a wave.", 422, ['max' => $max]);
    }

    /** Restore an archived script of a creator who already has three live ones. */
    public static function scriptRestoreLimitReached(): self
    {
        $max = StrategyLimits::SCRIPTS_PER_CREATOR;

        return new self('wave_script.restore_limit_reached', "This creator already has {$max} scripts. Archive one of them first, then restore this one.", 422, ['max' => $max]);
    }

    /** Restore an archived script whose creator is no longer in its market: it comes back when the creator is added again. */
    public static function scriptRestoreCreatorMissing(): self
    {
        return new self('wave_script.restore_creator_missing', 'This creator is not in the market any more. The script comes back when the creator is added again.');
    }

    public static function scriptHooksLimit(): self
    {
        $max = StrategyLimits::HOOKS_PER_SCRIPT;

        return new self('wave_script.hooks_limit', "A script has at most {$max} hooks.", 422, ['max' => $max]);
    }

    public static function scriptLastHook(): self
    {
        return new self('wave_script.last_hook', 'A script keeps at least one hook.');
    }

    /** A text in a language that is not English and not one of the market's script languages. */
    public static function scriptLanguageNotInMarket(string $language): self
    {
        return new self('wave_script.language_not_in_market', 'This language is not a script language of this market. Add it to the market first.', 422, ['language' => $language]);
    }

    /** More than three local languages for one market (English is always there and does not count). */
    public static function scriptLanguageLimit(): self
    {
        $max = StrategyLimits::LOCAL_LANGUAGES_PER_MARKET;

        return new self('wave_script.language_limit', "A market has English and at most {$max} other script languages.", 422, ['max' => $max]);
    }

    public static function scriptLinesLimit(): self
    {
        $max = StrategyLimits::LINES_PER_SCRIPT;

        return new self('wave_script.lines_limit', "A script has at most {$max} lines.", 422, ['max' => $max]);
    }

    /** The safety ceiling (not a product limit): a plain message, no number. */
    public static function scriptBrollCeiling(): self
    {
        return new self('wave_script.broll_ceiling', 'This script has more shots than the system accepts. Remove some before adding more.', 422);
    }

    /** 404: a save, a duplicate or a delete named a line that someone deleted. The web keeps the writer's text. */
    public static function scriptLineDeleted(): self
    {
        return new self('wave_script_line.deleted', 'This line was deleted.', 404);
    }

    /** 404: a save, a duplicate or a delete named a hook that someone deleted. The web keeps the writer's text. */
    public static function scriptHookDeleted(): self
    {
        return new self('wave_script_hook.deleted', 'This hook was deleted.', 404);
    }

    /**
     * 409: a line save named a B-roll row that someone deleted. Nothing was written; `current` is the line as it is now.
     *
     * @param  array<string, mixed>  $current
     */
    public static function scriptBrollGone(array $current): self
    {
        return new self('wave_script.broll_gone', 'A B-roll row of this line was deleted by someone else. Review the latest version.', 409, ['block' => 'line', 'current' => $current]);
    }

    /**
     * 422: a reorder did not name exactly the rows that exist now (a row was added, deleted or is foreign). Nothing was written.
     *
     * @param  list<string>  $current  the ulids in their current order
     */
    public static function scriptOrderMismatch(string $what, array $current): self
    {
        return new self('wave_script.order_mismatch', 'The list changed since the page was loaded; reload and move again.', 422, ['what' => $what, 'current' => $current]);
    }

    public static function scriptImageLimitCount(string $block, int $used): self
    {
        $max = StrategyLimits::IMAGES_PER_BLOCK;

        return new self('wave_script_image.limit_count', "A {$block} has at most {$max} reference images.", 422, ['used' => $used, 'max' => $max, 'block' => $block]);
    }

    public static function scriptImageLimitBytes(int $usedBytes, int $askedBytes): self
    {
        return new self('wave_script_image.limit_bytes', 'The reference images of a script add up to at most 300 MB.', 422, ['used_bytes' => $usedBytes, 'asked_bytes' => $askedBytes, 'max_bytes' => StrategyLimits::SCRIPT_IMAGE_TOTAL_BYTES]);
    }

    public static function scriptImageInvalid(string $why): self
    {
        return new self('wave_script_image.invalid', $why);
    }

    public static function scriptImageUnknownUpload(): self
    {
        return new self('wave_script_image.unknown_upload', 'This upload is not reserved on this script, or it expired. Start the upload again.');
    }

    public static function scriptImageAlreadyCompleted(): self
    {
        return new self('wave_script_image.already_completed', 'This upload was already completed.');
    }

    public static function scriptImageDeleteFailed(): self
    {
        return new self('wave_script_image.delete_failed', 'A stored image could not be deleted; nothing was removed. Try again.', 500);
    }

    public static function scriptImageCopyFailed(): self
    {
        return new self('wave_script_image.copy_failed', 'The images could not be copied; no copy was made. Try again.', 500);
    }

    /**
     * 409: the block was changed by someone else since it was read. Nothing was written; `current` is the block as it is now.
     *
     * @param  array<string, mixed>  $current
     */
    public static function scriptConflict(string $block, array $current): self
    {
        return new self('wave_script.conflict', 'This was changed by someone else. Review the latest version.', 409, ['block' => $block, 'current' => $current]);
    }

    /** A script names one concept: without one it is not made and not sent to the client. */
    public static function scriptConceptRequired(): self
    {
        return new self('wave_script.concept_required', 'Choose a concept first.');
    }

    /** Not a concept of the script's market. The same words for one of another wave or agency. */
    public static function scriptConceptInvalid(): self
    {
        return new self('wave_script.concept_invalid', 'This concept is not in the list of this market any more. Choose another one.');
    }

    /** The concept of a script that is with the client or approved stays: only a Draft takes another one. */
    public static function scriptConceptLocked(): self
    {
        return new self('wave_script.concept_locked', 'The concept can only be changed while the script is a draft.', 409);
    }

    /** Remove a creator who has scripts without saying what happens to them. */
    public static function scriptsChoiceRequired(int $count): self
    {
        return new self('wave_creator.scripts_choice_required', 'This creator has scripts. Choose to archive them or delete them.', 422, ['scripts' => $count]);
    }

    /** Deleting scripts together with a slot, or deleting an archived script: admin and manager only. */
    public static function scriptsDeleteForbidden(): self
    {
        return new self('forbidden', 'Only an admin or manager can delete scripts.', 403);
    }

    /** The script is not in the status the caller thought (`expected_from`). */
    public static function scriptStatusChanged(string $current): self
    {
        return new self('script.status_changed', 'This script was moved by someone else. Reload.', 409, ['current' => $current]);
    }

    /** A newer version was sent than the one the dialog showed as the latest. */
    public static function scriptVersionChanged(int $latest): self
    {
        return new self('script.version_changed', 'A newer version was sent. Reload.', 409, ['latest' => $latest]);
    }

    /** PL-5.1: the copy the person answered is not the newest one sent. The web explains it ("a newer version was sent"). */
    public static function conceptVersionChanged(int $latest): self
    {
        return new self('concept.version_changed', 'A newer version was sent. Reload.', 409, ['latest' => $latest]);
    }

    /** PL-5.1: an answer that is not allowed (a status the subject does not take, a missing reason). */
    public static function answerInvalid(string $title): self
    {
        return new self('answer.invalid', $title, 422);
    }

    /** PL-5.1: too many threads on one thing, or too many replies in one thread. */
    public static function commentInvalid(string $title): self
    {
        return new self('comment.invalid', $title, 422);
    }

    public static function commentLimit(): self
    {
        return new self('comment.limit', 'There are too many comments here.', 422);
    }

    /** A move the status table does not allow (for example Draft straight to Approved). */
    public static function scriptStatusMoveRefused(string $from, string $to): self
    {
        return new self('script.status_move_refused', 'That move is not allowed from the current status.', 422, ['from' => $from, 'to' => $to]);
    }

    /** A send while one or more uploads of the script are still in flight: a half-uploaded picture must not be frozen as missing. */
    public static function scriptImagesPending(int $count): self
    {
        $words = $count === 1 ? '1 image is' : "{$count} images are";

        return new self('script.images_pending', "{$words} still uploading. Wait a moment and send again.", 422, ['pending' => $count]);
    }
}
