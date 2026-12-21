<?php

declare(strict_types=1);

namespace App\Modules\Erasure\Registry;

/**
 * Every literal key an audit call site (or an `Audited` model's allowlist)
 * writes into `metadata`, `before` or `after`, and what erasure does about it
 * (PII map §4.1, plan §4.7).
 *
 * `AuditPayloadKeysGuardTest` runs the Stage 0 parser over `app/` and fails when
 * a call site writes a key that is in none of the three lists, or a payload
 * whose keys cannot be read statically from a file not listed in
 * {@see self::dynamicPayloadFiles()}. So `metadata: ['email' => …]` added next
 * month fails CI until someone decides it, which is what lets AH-104e later
 * shrink the scrub list instead of guessing it.
 */
final class AuditPayloadKeys
{
    /**
     * Keys the audit scrub REMOVES on the rows the subject owns (map §4.1,
     * including the three Stage 0 amendments accepted at Checkpoint 0).
     *
     * @return array<string, string> key => where and why
     */
    public static function scrubKeys(): array
    {
        return [
            'email' => 'S2/S1/S5: the address (user snapshots, login failures, reset requests).',
            'name' => 'S2: a user snapshot; may equal the email for a prospect user.',
            'last_name' => 'S2: a user snapshot.',
            'last_login_ip' => 'S2: a user snapshot.',
            'suspended_reason' => 'S2: a snapshot copy of a free-text reason (the live column is kept under D-D).',
            'display_name' => 'S3: a creator snapshot.',
            'provider_account_id' => 'S4: a payout-method snapshot (a vendor key to a bank account).',
            'before' => 'S3, `creator.admin.field_updated` metadata only: the old value of whichever creator field an admin edited (Stage 0 amendment).',
            'after' => 'S3, `creator.admin.field_updated` metadata only: the new value of whichever creator field an admin edited (Stage 0 amendment).',
            'welcome_message' => 'S3, `creator.approved` metadata only: free text addressed to the creator (Stage 0 amendment).',
        ];
    }

    /**
     * Keys that look personal and are KEPT, each with the ruling that keeps it.
     *
     * @return array<string, string> key => reason
     */
    public static function keptKeys(): array
    {
        return [
            'note' => 'D-D: `creator.kyc.manually_verified` metadata; an admin\'s decision note, the same class as `reason` (accepted at Checkpoint 0).',
            'reason' => 'D-D: the deciding party\'s record.',
            'rejection_reason' => 'D-D: the platform\'s decision record.',
            'field' => 'The NAME of the creator field an admin edited, not its value.',
            'has_note' => 'A boolean flag, not the note.',
            'tax_form_type' => 'A form category (W-9, W-8BEN), not an identifier.',
            'tax_id_country' => 'A country code; kept on the tax profile too (map §3.2).',
            'tax_profile_complete' => 'A boolean flag.',
            'email_verified_at' => 'A timestamp.',
        ];
    }

    /**
     * Keys that are not personal. Grouped by kind; each group states the reason once.
     *
     * @return array<string, string> key => reason
     */
    public static function notPersonalKeys(): array
    {
        $groups = [
            'An id, ulid or foreign key: points at a row that is anonymised in place, which is the point of pseudonymising.' => 'agency_file_id,agency_id,approved_by_user_id,assignment_id,exclusive_brand_ids,automation_rule_id,blacklisted_by_user_id,brand_id,campaign_id,creator_id,envelope_id,from_column_id,impersonated_user_id,impersonation_ulid,integration_event_id,invited_by_user_id,posted_content_id,provider_event_id,rule_id,to_column_id,user_id,verified_by_user_id',
            'A flag, status or enum value.' => 'application_status,blacklist_scope,blacklist_type,cause,charges_enabled,enabled,error,event_type,fired_by,flag,guard,is_blacklisted,is_default,is_suspended,kyc_method,kyc_status,mfa,mfa_required,mode,origin,payout_status,payouts_enabled,platform,previous_status,provider,relationship_status,role,status,type,verification_level,visible_to_creators,tier,restrict_to_listing_regions,campaign_type,via,has_note,re_invited_after_not_selected',
            'A timestamp.' => 'exclusivity_ends_on,approved_at,blacklisted_at,deleted_at,invitation_expires_at,invitation_sent_at,kyc_verified_at,last_active_at,last_engaged_at,last_login_at,mfa_exempted_at,rejected_at,scheduled_for,submitted_at,suspended_at,verified_at,was_scheduled_for',
            'A count, threshold, window or score.' => 'code_count,columns_removed,columns_seeded,internal_rating,pool_memberships_deleted,profile_completeness_score,remaining_count,revoked,row_count,threshold,window_hours,window_minutes',
            'Money or currency of an assignment, not a person.' => 'agreed_fee_currency,agreed_fee_minor_units,currency,previous_agreed_fee_minor_units',
            'PL-1.2 campaign snapshot written when a wave is created with its campaign (P3): the campaign\'s own settings (objective, budget, posting and listing flags). An agency\'s planning data, no creator is a field of it.' => 'budget_currency,budget_minor_units,creator_posts_content,listed_on_jobs_board,objective',
            'A from/to state or column transition label.' => 'from,to',
            'PL-4.2 sharing and notifying: a section word (usps, personas, matrix, concepts, creators, scripts), the ulid of a wave slot, and a count of recipients. Ids, a word and a number; never a name, an address or content.' => 'recipients,section,wave_creator',
            'PL-6.2 sending the brief: the numeric id of a wave, and one flag saying the agent confirmed the warnings. An id and a boolean; never a date, a note or a reason.' => 'wave_id,warnings_acknowledged',
            'PL-6.3 footage attributes: the numeric ids of a submission, a slot and a clip (and the clip a new one replaced), a byte count, the container WORD (`mp4` or `mov`, read from the bytes), counts of clips and slots, the re-film round number, and the slot kind word. Ids, numbers and words; never a file name, the creator\'s "what I said" text, a re-film note or a link.' => 'footage_submission_id,footage_slot_id,footage_clip_id,previous_clip_id,clip_bytes,clip_container,clip_count,slot_count,refilm_round,slot_kind,slots_added,slots_retired,slots_changed',
            'PL-6X.1 creator extra files: the numeric ids of a submission, a script and an extra, a kind word (photo, audio or video) and a byte count. Never a file name, a note or a link.' => 'script_id,footage_extra_id,extra_kind,extra_bytes',
            'PL-6X.2 team, client files and file requests: the ulid of the client person who invited a colleague (`invited_by`) and the ulid of a file request (`file_request`). Ulids only; never a name, an address, a file name or the title of a request.' => 'invited_by,file_request',
            'A user id on each side of an owner reassign (AH-119 A3): an id, not a name.' => 'from_user,to_user',
            'The ulids of a message and its thread (AH-119 B2 edit and delete audit rows): ids, never the text.' => 'message_ulid,thread_ulid',
            'Locale, currency or UI preference.' => 'categories,country_code,preferred_currency,preferred_language,primary_language,theme_preference,timezone',
            'Boolean marker of a completed step.' => 'payout_method_set',
            'PL-1.1 wave attributes (name, go-live date, markets): an agency\'s planning data about a brand, no creator is a field of it. `name` is also decided under scrubKeys() for user snapshots; that decision stands.' => 'go_live_on,markets',
            'PL-1.1 client-file attributes (filename, type, MIME, size): an agency-owned file about a brand. The filename is typed by the uploading agency user; it is not creator data.' => 'file_type,mime_type,original_filename,size_bytes',
            'PL-1.3 wave tracker attributes (stream, step key, owner flag, status source, planned and actual dates): an agency\'s planning data about a wave, no creator is a field of it. A step owner is carried by the already decided `from_user` and `to_user` ids (AH-119 A3), never a name; `owner_client` is a boolean flag; `name` and `status` are decided above.' => 'stream,step_key,owner_client,status_source,starts_on,due_on,completed_on',
            'PL-2.1 strategy workspace attributes (the wave and USP/persona/angle/market ulids, a USP colour key, a list of changed FIELD NAMES, a list of ulids in a new order, counts of angles or personas): ids, codes and counts of an agency\'s planning data, no creator is a field of it. The card TEXT and the persona name are never put in a payload.' => 'wave,usp,persona,angle,market,from_market,to_market,color_key,changed,order,angles_removed,personas_copied',
            'PL-2.4 wave market attributes (`markets` is now a list of market ULIDS, `market_countries` maps each market ulid to its ISO 3166-1 alpha-2 country codes, `markets_renamed` lists the ulids whose name or short code changed, `persona_codes_renamed` and `persona_codes_skipped` count the personas whose code followed a short-code change or was left because the new code was taken, `persona_codes_markets` lists the market ulids where that was asked): ids and counts and country codes of an agency\'s planning data, no creator is a field of it. A market NAME is typed free text and is never put in a payload.' => 'market_countries,markets_renamed,persona_codes_renamed,persona_codes_skipped,persona_codes_markets',
            'PL-2.2 messaging-matrix counts and a flag (matrix cells removed with a USP or persona, whether removing a hand-written angle created the synced one, synced angles skipped by a persona copy; the cell level and the one angle converted by "Use the matrix line"): numbers, a boolean and an enum value of an agency\'s planning data, no creator is a field of it. The rationale and the message line are never put in a payload.' => 'cells_removed,matrix_angle_created,synced_angles_skipped,cells_created,cells_updated,cells_cleared,cells_unchanged,angles_created,angles_updated,kept_manual,levels,changed,level,angles_converted',
            'PL-2.3 concept attributes (concept, image and link ulids, the source concept of a duplicate, a list of changed FIELD NAMES, counts of chips, images, links and decisions removed or copied, concepts sent back to Awaiting by a USP delete, and flags: reset to Awaiting, a note or comment exists): ids, counts and booleans of an agency\'s planning data. The concept text, a link URL or title, and what a client contact said (name, note, comment) are never put in a payload.' => 'concept,from_concept,image,link,fields_changed,chips,chips_removed,images,images_removed,links,links_removed,decisions_removed,concepts_reset,reset_to_awaiting,has_note,has_comment',
            'PL-2.5 strategy completion and note attributes (the step name, a market ulid, the length of a note body, counts of marks and notes removed with a market, a reason word). Ids, names of steps, counts: never a note body, no person.' => 'completions_removed,length,notes_removed,step',
            'PL-3.1 creator slot attributes (the slot number in a market, a list of changed FIELD NAMES, the id of the creator a slot had before a replace, the trigger word of a rule-driven card move): ids, numbers and words of an agency\'s planning data; never the client\'s name, note or comment and never a creator\'s name. Erasing a creator leaves them as they are: a creator is an id here.' => 'fields,previous_creator_id,slot,trigger',
            'PL-3.2b script attributes (the line, B-roll row and image owner ulids, the block kind `hook` or `line`, a position, a count of lines, B-roll rows or reordered rows, the language CODES added or removed from a market and the number of scripts that hold text in a removed language): ids, positions, counts and two-letter codes of an agency\'s planning data. Never a script text, a B-roll description or an image file name. Erasure: nothing to scrub; scripts and their images are kept as agency work (ruling 5).' => 'added,block,broll,broll_rows,count,line,lines,owner,position,removed,scripts_with_removed',
            'PL-3.3 script review attributes (the two STATUS values of a move, `from_status` and `to_status`): enum words of an agency\'s planning data. Never a client name, note or comment and never script text.' => 'from_status,to_status',
            'PL-3.3 version attributes (the version number, counts of hooks, lines, images and languages frozen by a send): numbers of an agency\'s planning data. Never script text.' => 'version,languages,decisions,versions',
            'PL-3.3 decision attributes (whether the decision was on the latest version): a boolean flag. Never the client name, note or comment.' => 'on_latest',
            'PL-3.3 copy attributes (the earlier wave\'s ulid and counts of rows and images a new wave started with): ulids and numbers of an agency\'s planning data. Never a name or text.' => 'source_wave,usps,personas,cells,concepts,images_planned',
            'PL-3.2a script attributes (the script and hook ulids, the script number 1 to 3, a count of hooks, of scripts archived, restored, carried over to a new creator or deleted with a removed slot): ids and counts of an agency\'s planning data. Never the angle, a hook text or a description: no script text in any audit row. A creator is an id here.' => 'hook,hooks,number,script,scripts,scripts_archived,scripts_carried,scripts_deleted,scripts_restored',
            'PL-4.1 client person audit payloads: the person and the brand as ulids, the status a person had before, counts of sessions ended and codes voided, the id of a remembered device, a failure or window WORD (`wrong_code`, `expired_code`, `too_many_attempts`, `blocked`; `hour`, `day`), the sign-in method word. Ids, enum words and counts: never a name, an email, a code or a token.' => 'brand,client_person,codes_voided,device,failure,method,sessions_ended,was_status,window',
            'PL-6X.1 questionnaire audit payloads: the ulid of the questionnaire, of a question\'s FILE and of the client person who acted (an id, never a name), the fixed key of a question (a word from the questionnaire definition, not an answer), counts of recipients, USPs added and USPs skipped, and booleans (`resent`, `booking_url_set`, `meta_partner_id_set`, `design_contact_set`). Ids, words, numbers and flags. NEVER an answer, a file name, a link or an e-mail address.' => 'questionnaire,question,file,person,resent,skipped,booking_url_set,meta_partner_id_set,design_contact_set',
            'PL-5.1 answer and comment attributes: the kind of thing answered (a word), the ulid of it, who gave the answer as a word (client or agency_on_behalf), the anchor kind of a comment (a word), a copy number, flags that a reason or text exists, the reason a copy was made (a word), the ulid of a comment and of its parent. Ids, words, numbers and flags. NEVER a name, a reason, a comment or a note.' => 'by,subject,item,ref,anchor,copy,has_reason,made_reason,comment,parent,previous_status',
            'PL-7.1 video editing: the numeric ids of a job, a brief, a script version, a thread message and a brand-kit file; the user id of the editor a job went to and of the one it left (ids, never a name); words (the job state, `assigned` or `claimed`, the kit kind); booleans (a due date set, the script changed or left the brief, the job was held); numbers (a revision, the LENGTH of notes or of a message, a kit file\'s bytes). Never the notes, a message, a file name or a link.' => 'assignment_source,body_length,brief_id,due_set,editor_user_id,job_id,kit_bytes,kit_file_id,kit_kind,message_id,notes_length,previous_editor_user_id,revision,script_changed,script_removed,script_version_id,state,was_held',
            'PL-7.2 final ads: the numeric ids of an ad and of an ad version, the version number, its size in bytes, the container word (`mp4` or `mov`) and the number of ads a job was submitted with. Never a file name or a link.' => 'ad_count,ad_id,ad_version_id,version_bytes,version_container,version_number',
            'PL-7.3 review and revision rounds: the numeric ids of a comment, a decision and a round; the round number and the reason word (`changes_requested` or `script_changed`); the time of a comment in milliseconds; the job\'s state word after a decision; numbers (the LENGTH of a comment or of a note, the number of shapes in a drawing); a flag that a note exists; the numeric id of the comment a reply is under (PL-7.3 walk C1). Never a comment, a note, a drawing or a file name.' => 'parent_comment_id,comment_id,decision_id,has_note,job_state,note_length,round,round_id,round_reason,shape_count,at_ms',
            'PL-8 client ad review: the numeric ids of a client batch and of a sent item, counts of the items and jobs a batch was sent with, the sending number, and the `audience` word of a comment (`internal` or `client`). The downloads switch uses the existing `enabled` key, the wave the existing `wave_id`. Ids, counts and words: never a batch name, a note, a comment, a file name or a link.' => 'audience,batch_id,item_count,item_id,job_count,send_number',
            'PL-8 Part 2 client ad review: the numeric id of the brand\'s submission, the counts of ads it approved and asked to change and of the comments it sent, and the lists of numeric job and round ids that "Send to editor" opened. The card the batch could not move uses the existing `wave_creator` ulid and `cause` word. Ids and counts: never a note, a comment, a name or a link.' => 'submission_id,approved_count,changes_count,comment_count,job_ids,round_ids',
            'PL-7.1 Part R member removal and return: the numeric id of the `agency_users` row and the count of editing jobs that went back to the pool (the member, the agency and the role use the existing `user_id`, `agency_id` and `role` keys). Ids and counts. The removal\'s reason is the audit row\'s own `reason` column, never a payload key; no name or e-mail address.' => 'jobs_returned,membership_id',
            'PL-9.1 and 9.2 AI drafts and their spending limits: which kind of draft (`usps`, `matrix`, `concepts`, `scripts` or `translation`), whether a file went with it (a boolean), the two letters of the language of a translation, the ulids of the drafts a person decided on, which limit a platform admin changed (a word) and its amount before and after in millionths of a US dollar. Never a text that was sent or written, a file name or a model\'s answer.' => 'ai_drafts,ai_kind,language,limit_scope,new_micros,old_micros,with_file',
            'The erasure run\'s own bookkeeping: its ledger ulid, digest and per-table counts. No person.' => 'audit_rows_scrubbed,counts,digest,files_deleted,ledger_ulid',
        ];

        $out = [];
        foreach ($groups as $reason => $names) {
            foreach (explode(',', $names) as $name) {
                $out[$name] = $reason;
            }
        }

        return $out;
    }

    /**
     * Files with an audit payload whose keys the parser cannot read statically
     * (a variable, a snapshot method, `toArray()`), each with why it is not a
     * creator-PII channel. A NEW file, or a new payload param in a listed file,
     * is not exempted by this list: only the file+param pairs below are.
     *
     * @return array<string, string> "relative/path.php|param" => reason
     */
    public static function dynamicPayloadFiles(): array
    {
        $agencyOwned = 'Snapshots an agency-owned or admin-owned record (brand, pool, campaign, agency settings, file, automation rule); a creator is not a field of it.';
        $p = 'apps/api/app/Modules/';

        $files = [
            'Admin/Http/Controllers/AdminAutomationRuleController.php' => ['after', 'before'],
            'Agencies/Http/Controllers/AgencyFileController.php' => ['after', 'before'],
            'Agencies/Http/Controllers/AgencySettingsController.php' => ['after', 'before'],
            'Brands/Http/Controllers/BrandController.php' => ['after', 'before'],
            'Brands/Http/Controllers/BrandLogoController.php' => ['after', 'before'],
            'Campaigns/Http/Controllers/CampaignController.php' => ['after', 'before'],
            'TalentPools/Http/Controllers/TalentPoolController.php' => ['after', 'before'],
        ];

        $out = [];
        foreach ($files as $file => $params) {
            foreach ($params as $param) {
                $out[$p.$file.'|'.$param] = $agencyOwned;
            }
        }

        $out[$p.'Agencies/Http/Controllers/CreatorBlacklistController.php|metadata'] = 'Built from scope, type and a brand ulid only; the blacklist reason is never passed (see the method docblock).';
        $out[$p.'Creators/Jobs/BulkCreatorInvitationJob.php|metadata'] = 'Run statistics (counts); the typed addresses live in tracked_jobs.result, which is scrubbed separately.';
        $out[$p.'Audit/Concerns/Audited.php|after'] = 'The Audited trait: snapshot is restricted to each model\'s auditableAllowlist(), whose keys the guard reads below.';
        $out[$p.'Audit/Concerns/Audited.php|before'] = 'The Audited trait: snapshot is restricted to each model\'s auditableAllowlist(), whose keys the guard reads below.';
        $out[$p.'Campaigns/Services/CampaignAssignmentStateMachine.php|metadata'] = 'RESIDUAL: array_merge(from/to, caller-supplied $context). The keys callers pass today are fees, draft ids and flags; the parser does not follow them (tech-debt row).';

        ksort($out);

        return $out;
    }

    /**
     * @param  array{keys: array<string, list<string>>, dynamic: list<string>}  $scan  The `--json` output of tools/enumerate-audit-actions.php.
     * @return list<string> one sentence per undecided key or payload
     */
    public static function violations(array $scan): array
    {
        $v = [];
        $decided = self::allDecided();
        foreach ($scan['keys'] as $key => $usedIn) {
            if (! array_key_exists($key, $decided)) {
                $v[] = "Audit payload key `{$key}` (".implode(', ', $usedIn).') is not decided: add it to scrubKeys(), keptKeys() or notPersonalKeys() in app/Modules/Erasure/Registry/AuditPayloadKeys.php.';
            }
        }
        $known = self::dynamicPayloadFiles();
        foreach ($scan['dynamic'] as $site) {
            if (! array_key_exists($site, $known)) {
                $v[] = "Audit payload `{$site}` is not statically readable and not listed: read it, then add the file|param to dynamicPayloadFiles() in app/Modules/Erasure/Registry/AuditPayloadKeys.php with the reason it is not a creator-PII channel.";
            }
        }
        foreach (array_keys(array_intersect_key(self::scrubKeys(), self::keptKeys())) as $both) {
            $v[] = "Key `{$both}` is both scrubbed and kept in AuditPayloadKeys; decide one.";
        }

        return $v;
    }

    /** @return array<string, string> every decided key, whatever the decision */
    public static function allDecided(): array
    {
        return self::scrubKeys() + self::keptKeys() + self::notPersonalKeys();
    }
}
