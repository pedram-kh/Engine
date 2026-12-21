<?php

declare(strict_types=1);

namespace App\Modules\Erasure\Registry;

use App\Modules\Erasure\Guards\PaymentPolicy;

/**
 * The approved PII map (docs/reviews/account-deletion-pii-map.md), as code.
 *
 * Every table in the schema is named here, and every table that holds creator
 * data or points at `users` / `creators` is named column by column. That is
 * enforced by {@see RegistryVerifier} in `ErasureRegistrySchemaTest`, which reads
 * the migrated schema and fails on any table, column or foreign key this file
 * does not decide. A new migration therefore cannot add personal data silently:
 * CI stops until someone edits this file and says what erasure does with it.
 *
 * This file only DECIDES. It changes no data. Stages 4a-4g read it to act.
 * The section numbers in the reasons are the map's.
 */
final class ErasureRegistry
{
    /** @var array<string, TableRule>|null */
    private static ?array $tables = null;

    /**
     * The payment policy of every table whose name marks it as financial
     * (see {@see PaymentPolicy}). A new financial
     * table fails the schema spec until it is listed here with a decision.
     *
     * @return array<string, string> table => what erasure does about it
     */
    public static function paymentPolicies(): array
    {
        return [
            'creator_payout_methods' => 'ERASE-ROW, but only after PaymentGuard finds no assignment in a payment state or with a payment id, and VendorGuard finds no real payment provider.',
        ];
    }

    /** @return array<string, TableRule> */
    public static function tables(): array
    {
        return self::$tables ??= self::build();
    }

    /** @return array<string, TableRule> */
    private static function build(): array
    {
        $tables = [
            ...self::identity(),
            ...self::creatorProfile(),
            ...self::agencyHeld(),
            ...self::messaging(),
            ...self::notificationsAuditJobs(),
            ...self::noCreatorData(),
        ];
        ksort($tables);

        return $tables;
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * @param  string  $names  Comma-separated column names.
     * @return array<string, ColumnRule>
     */
    private static function cols(Disposition $d, string $names, string $reason, ?AnonValue $anon = null, ?string $detail = null): array
    {
        $out = [];
        foreach (explode(',', $names) as $name) {
            $out[trim($name)] = new ColumnRule($d, $reason, $anon, $detail);
        }

        return $out;
    }

    /** @return array<string, ColumnRule> */
    private static function keep(string $names, string $reason): array
    {
        return self::cols(Disposition::Keep, $names, $reason);
    }

    /** @return array<string, ColumnRule> */
    private static function anon(string $names, AnonValue $value, string $reason): array
    {
        return self::cols(Disposition::Anon, $names, $reason, $value);
    }

    /** @return array<string, ColumnRule> */
    private static function row(Disposition $d, string $names, string $reason): array
    {
        return self::cols($d, $names, $reason);
    }

    /** @return array<string, ColumnRule> */
    private static function scrub(string $names, string $detail, string $reason): array
    {
        return self::cols(Disposition::ScrubJson, $names, $reason, null, $detail);
    }

    // ── §3.1 identity and authentication ────────────────────────────────────

    /** @return array<string, TableRule> */
    private static function identity(): array
    {
        $pseudonymous = 'Edge, key or timestamp: not identifying once the other columns are gone (§3.1).';

        return [
            'users' => new TableRule(null, 'The subject user row (§3.1). Anchor: never deleted.', ['erasure_held_by_user_id'], [
                ...self::anon('email', AnonValue::EmailPlaceholder, 'Frees the address (D-F); a placeholder that can never receive mail.'),
                ...self::anon('name', AnonValue::Erased, 'Direct identifier; may equal the email for a prospect user (§2.1). Never rendered.'),
                ...self::anon('last_name,remember_token,two_factor_secret,two_factor_recovery_codes,two_factor_confirmed_at,last_login_ip', AnonValue::Null, 'Direct identifier or authentication material of a person with no login (§3.1).'),
                ...self::anon('password', AnonValue::RandomPasswordHash, 'Defence in depth; login is also blocked by erased_at.'),
                ...self::anon('erased_at', AnonValue::Now, 'The marker: login block and the exclusion predicate for every fan-out.'),
                ...self::keep('id,ulid,type,email_verified_at,preferred_language,preferred_currency,timezone,theme_preference,last_login_at,created_at,updated_at', 'Not identifying once the rest is gone; ulid is the pseudonymous key audit rows and URLs already hold (§3.1).'),
                ...self::keep('is_suspended,suspended_reason,suspended_at,mfa_required,mfa_exempted_at,mfa_exemption_reason,two_factor_enrollment_suspended_at', 'Platform safety record by the deciding party (D-D).'),
                ...self::keep('deletion_requested_at,deletion_scheduled_for', 'AH-104b-del: when the person asked, and when the grace ended. A timestamp, not identifying once the other columns are gone; the record that an erasure followed a request.'),
                ...self::keep('erasure_started_at,erasure_held_at,erasure_held_by_user_id', 'AH-104c: when an admin claimed the account for erasure, and the hold that may have preceded it. Timestamps and an ADMIN id (never the subject\'s data); the record of how the erasure began. The hold reason lives in the audit row only.'),
                ...self::keep('deleted_at', 'Left null: a soft delete would put creator = null into agency pages. The marker is erased_at.'),
            ]),
            'sessions' => new TableRule(Disposition::EraseRow, 'Live credentials plus IP and UA (§3.1).', [], self::row(Disposition::EraseRow, 'id,user_id,ip_address,user_agent,payload,last_activity', 'Live credentials plus IP and UA.'), 'user_id = subject user'),
            'personal_access_tokens' => new TableRule(Disposition::EraseRow, 'The token is the session (§3.1); explicit because User is SoftDeletes.', [], self::row(Disposition::EraseRow, 'id,tokenable_type,tokenable_id,name,token,abilities,last_used_at,expires_at,created_at,updated_at', 'The token is the session.'), 'tokenable = subject user'),
            'password_reset_tokens' => new TableRule(Disposition::DelMatch, 'Keyed by address with no user id (§3.1).', [], self::row(Disposition::DelMatch, 'email,token,created_at', 'Keyed by address.'), 'email = old email'),
            'user_push_tokens' => new TableRule(Disposition::EraseRow, 'A device identifier (§3.1).', ['user_id'], self::row(Disposition::EraseRow, 'id,user_id,personal_access_token_id,platform,token,app_version,last_seen_at,invalidated_at,invalidation_reason,created_at,updated_at', 'A device identifier.'), 'user_id = subject user'),
            'push_deliveries' => new TableRule(Disposition::EraseRow, 'Delivery telemetry of the creator\'s own device (§3.1).', ['user_id'], self::row(Disposition::EraseRow, 'id,user_id,user_push_token_id,platform,notification_type,notification_ulid,outcome,attempt,final,code,http_status,detail,created_at', 'Telemetry of the creator\'s own device.'), 'user_id = subject user'),
            'user_notification_preferences' => new TableRule(Disposition::EraseRow, 'The creator\'s own settings (§3.1).', ['user_id'], self::row(Disposition::EraseRow, 'id,user_id,type,channel,is_enabled,created_at,updated_at', 'The creator\'s own settings.'), 'user_id = subject user'),
            'features' => new TableRule(Disposition::DelMatch, 'A per-user Pennant override is a row about the person; scope format not verified (§3.1).', [], self::row(Disposition::DelMatch, 'id,name,scope,value,created_at,updated_at', 'Per-user flag override.'), 'scope matches the subject'),
            'cache' => new TableRule(Disposition::Expire, 'TTL\'d; the limiter hashes its key (§3.1). Not verified for the three auth limiters.'),
            'cache_locks' => new TableRule(Disposition::Expire, 'TTL\'d lock keys (§3.1).'),
            'jobs' => new TableRule(Disposition::Expire, 'Transient. The real control is the erased-user exclusion predicate in workers (§3.1).'),
            'job_batches' => new TableRule(Disposition::NotApplicable, 'Counters and ids (§3.1).', [], [], null, [
                'name' => 'Batch label chosen by our code, never a person\'s name.',
            ]),
            'failed_jobs' => new TableRule(Disposition::DelMatch, 'Persists indefinitely; queued mail carries the address (§3.1).', [], self::row(Disposition::DelMatch, 'id,uuid,connection,queue,payload,exception,failed_at', 'payload and exception may embed the address.'), 'payload or exception contains the old email'),
            'erasure_ledger' => new TableRule(null, 'The run log (plan §4.6): pseudonymous ulid, counts and a digest; no personal data by construction.', ['run_by_user_id'], [
                ...self::keep('id,ulid,user_ulid,state,counts,digest,run_by_user_id,started_at,completed_at,created_at,updated_at', $pseudonymous.' Column list pinned by ErasureSchemaTest.'),
            ]),
        ];
    }

    // ── §3.2 the creator's own profile and satellites ───────────────────────

    /** @return array<string, TableRule> */
    private static function creatorProfile(): array
    {
        $skeleton = 'Non-PII skeleton kept until counsel answers the retention question (D-E).';

        return [
            'creators' => new TableRule(null, 'The subject creator row (§3.2). Anchor: never deleted.', ['user_id', 'approved_by_user_id', 'verified_by_user_id'], [
                ...self::anon('display_name,bio,welcome_message,date_of_birth,phone,whatsapp,address_street,address_postal_code,region,content_companions,accent,incomplete_nudge_sent_at', AnonValue::Null, 'Identity, self-authored text or quasi-identifier (§3.2).'),
                ...self::anon('avatar_path,cover_path', AnonValue::Null, 'Image of the person; the S3 objects are deleted in Stage 4f (§5).'),
                ...self::anon('is_discoverable', AnonValue::False, 'Removes the row from discovery and pickers.'),
                ...self::anon('erased_at', AnonValue::Now, 'The marker agency resources read as is_erased.'),
                ...self::keep('country_code,primary_language,secondary_languages,categories,tier,verification_level', 'Coarse, non-identifying once name, bio, avatar and handles are gone (§3.2).'),
                ...self::keep('application_status,approved_at,submitted_at,rejected_at,kyc_status,kyc_method,kyc_verified_at,tax_profile_complete,payout_method_set,profile_completeness_score,last_active_at,click_through_accepted_at', 'Lifecycle facts and consent evidence (§3.2).'),
                ...self::keep('rejection_reason', 'The platform\'s decision record (D-D).'),
                ...self::keep('search_vector', 'PostgreSQL only (RegistryVerifier::POSTGRES_ONLY_COLUMNS). A STORED generated column over display_name and bio, both ANON above: Postgres recomputes it from the nulled columns in the same UPDATE, so it holds no lexeme of the person afterwards (proved on the Postgres leg by ErasureSearchVectorTest). It cannot be written, so it is never an ANON target.'),
                ...self::keep('id,ulid,user_id,approved_by_user_id,verified_by_user_id,signed_master_contract_id,created_at,updated_at,deleted_at', 'Edges and the pseudonymous key; the RESTRICT edges stay valid (§3.2).'),
            ]),
            'creator_tax_profiles' => new TableRule(null, 'Highest-value PII on the system (§3.2, D-E): the identifying columns go, the skeleton stays.', ['creator_id', 'verified_by_user_id'], [
                ...self::anon('legal_name,tax_id', AnonValue::EncryptedErased, 'NOT NULL encrypted: real ciphertext of the sentinel, never a plain string.'),
                ...self::anon('address', AnonValue::EncryptedEmptyArray, 'NOT NULL encrypted:array: ciphertext of [].'),
                ...self::keep('tax_id_country', 'NOT NULL, a country code, not identifying alone; kept (map §3.2).'),
                ...self::keep('id,ulid,creator_id,tax_form_type,submitted_at,verified_at,verified_by_user_id,created_at,updated_at', $skeleton),
            ]),
            'creator_payout_methods' => new TableRule(Disposition::EraseRow, 'A vendor key that points at a bank account (§3.2); the vendor-side detach runs first (Stage 4g).', ['creator_id'], self::row(Disposition::EraseRow, 'id,ulid,creator_id,provider,provider_account_id,currency,is_default,status,verified_at,created_at,updated_at', 'Creator-owned (D-A).'), 'creator_id = subject creator'),
            'creator_kyc_verifications' => new TableRule(null, 'decision_data is the whole identity-verification response (§3.2, D-E).', ['creator_id'], [
                ...self::anon('decision_data,failure_reason,provider_session_id,provider_decision_id', AnonValue::Null, 'Identity evidence and vendor ids; vendor ids go only after the vendor-side delete.'),
                ...self::keep('id,ulid,creator_id,provider,status,started_at,completed_at,expires_at,created_at,updated_at', $skeleton),
            ]),
            'creator_social_accounts' => new TableRule(Disposition::EraseRow, 'Handles identify; tokens are live credentials at a third party (§3.2).', ['creator_id'], self::row(Disposition::EraseRow, 'id,ulid,creator_id,platform,platform_user_id,handle,profile_url,oauth_access_token,oauth_refresh_token,oauth_expires_at,last_synced_at,sync_status,metrics,audience_demographics,is_primary,created_at,updated_at,deleted_at', 'Creator-owned (D-A).'), 'creator_id = subject creator'),
            'creator_portfolio_items' => new TableRule(Disposition::EraseRow, 'The creator\'s own work and face (§3.2); S3 objects deleted in Stage 4f.', ['creator_id'], self::row(Disposition::EraseRow, 'id,ulid,creator_id,kind,title,description,s3_path,external_url,thumbnail_path,mime_type,size_bytes,duration_seconds,position,created_at,updated_at,deleted_at,processing_status', 'Creator-owned (D-A).'), 'creator_id = subject creator'),
            'creator_availability_blocks' => new TableRule(Disposition::EraseRow, 'Personal schedule (§3.2).', ['creator_id'], self::row(Disposition::EraseRow, 'id,ulid,creator_id,starts_at,ends_at,is_all_day,kind,block_type,reason,assignment_id,is_recurring,recurrence_rule,external_calendar_id,external_event_id,created_at,updated_at', 'Creator-owned (D-A).'), 'creator_id = subject creator'),
        ];
    }

    // ── §3.3 records an agency holds (anchors: never deleted) ───────────────

    /** @return array<string, TableRule> */
    private static function agencyHeld(): array
    {
        $anchor = 'Anchor: the agency\'s commercial record; never deleted (D-A).';

        return [
            'campaign_assignments' => new TableRule(null, 'The agency\'s commercial anchor and, later, the payment anchor (§3.3).', ['creator_id', 'invited_by_user_id', 'cancelled_by_user_id'], [
                ...self::keep('id,ulid,agency_id,campaign_id,brand_id,creator_id,invited_at,invited_by_user_id,responded_at,accepted_at,contract_id,agreed_fee_minor_units,agreed_fee_currency,countered_fee_minor_units,countered_fee_currency,markup_minor_units,total_charged_to_brand_minor_units,deliverables,posting_due_at,submitted_draft_at,approved_at,posted_at,verified_live_at,payment_id,cancelled_at,cancelled_by_user_id,created_at,updated_at,deleted_at,draft_due_at,posting_overdue_flagged_at,draft_overdue_flagged_at,fee_per,previously_declined', $anchor),
                ...self::row(Disposition::Cancel, 'status', 'An open assignment of an erased creator is cancelled through the state machine (reason creator_account_erased, no acting user); a terminal one is left as it is (AH-104b-del rider).'),
                ...self::keep('cancelled_reason,notes,offer_description,offer_attachment_path,offer_attachment_name,offer_attachment_mime,offer_attachment_size_bytes', 'Agency-authored decision record or terms (D-D).'),
            ]),
            'campaign_applications' => new TableRule(null, 'The decision record survives; the creator-authored pitch does not (D-C).', ['creator_id'], [
                ...self::anon('note', AnonValue::Null, 'Creator-authored free text with no resulting record (D-C).'),
                ...self::keep('id,ulid,agency_id,campaign_id,creator_id,status,responded_at,created_at,updated_at', $anchor),
            ]),
            'campaign_drafts' => new TableRule(null, 'The agency approved it and may hold usage rights (§3.3, D-C); media decision deferred.', ['submitted_by_creator_id', 'reviewed_by_user_id', 'client_reviewed_by_user_id'], [
                ...self::keep('id,ulid,assignment_id,version,submitted_by_creator_id,submitted_at,caption,hashtags,mentions,links,media_attachments,review_status,reviewed_at,reviewed_by_user_id,client_review_status,client_reviewed_at,client_reviewed_by_user_id,ai_qc_results,ai_qc_passed,created_at,updated_at', 'Approved work product (D-C); media under creators/{ulid}/drafts/ kept pending the D-C ruling.'),
                ...self::keep('review_feedback,client_review_feedback', 'The agency\'s own feedback (D-D).'),
            ]),
            'campaign_posted_content' => new TableRule(null, 'Public by nature; the agency\'s proof of delivery (D-G).', [], [
                ...self::keep('id,ulid,assignment_id,platform,post_url,platform_post_id,posted_at,verified_at,verification_status,last_metrics_synced_at,metrics,metrics_history,created_at,updated_at', 'Proof of delivery; the post is public on a third party\'s platform (D-G).'),
            ]),
            'contracts' => new TableRule(null, 'A signed agreement is a legal record; flagged for counsel (§3.3).', ['created_by_user_id', 'signed_by_creator_id'], [
                ...self::keep('id,ulid,agency_id,kind,subject_type,subject_id,template_id,version,title,body_markdown,body_pdf_path,signature_provider,signature_envelope_id,status,sent_at,signed_at,signed_by_creator_id,signed_signature_data,expires_at,created_by_user_id,created_at,updated_at,deleted_at', 'Legal record; the signing evidence makes it enforceable (§3.3).'),
            ]),
            'agency_creator_relations' => new TableRule(null, 'A live invite token for an erased user is an account-claim hazard (§3.3).', ['creator_id', 'blacklisted_by_user_id', 'invited_by_user_id', 'owner_user_id'], [
                ...self::anon('invitation_token_hash,invitation_expires_at', AnonValue::Null, 'SignUpService resolves the user from this hash.'),
                ...self::keep('id,ulid,agency_id,creator_id,relationship_status,is_blacklisted,blacklist_scope,blacklist_type,blacklisted_at,blacklisted_by_user_id,notification_sent_at,appeal_status,appeal_submitted_at,total_campaigns_completed,total_paid_minor_units,last_engaged_at,invitation_sent_at,invited_by_user_id,created_at,updated_at', $anchor),
                ...self::keep('blacklist_reason,internal_rating,internal_notes', 'The agency\'s own record (D-D).'),
                ...self::keep('owner_user_id', 'The agency member who owns the relationship (AH-119): an agency-side pointer, not creator data; nullOnDelete.'),
            ]),
            'brand_creator_blacklists' => new TableRule(null, 'An agency\'s ban is its record (D-D).', ['creator_id', 'blacklisted_by_user_id'], [
                ...self::keep('id,ulid,brand_id,creator_id,blacklist_type,reason,blacklisted_at,blacklisted_by_user_id,notification_sent_at,created_at,updated_at,deleted_at', 'The agency\'s record (D-D).'),
            ]),
            'talent_pool_creators' => new TableRule(Disposition::EraseRow, 'A pure pivot; keeping it puts a ghost in a curated list (§3.3).', ['creator_id', 'added_by_user_id'], self::row(Disposition::EraseRow, 'id,talent_pool_id,creator_id,added_by_user_id,created_at,updated_at', 'Pure pivot (D-A).'), 'creator_id = subject creator'),
            'campaign_job_notifications' => new TableRule(Disposition::EraseRow, 'System dedupe ledger; no other party\'s claim (§3.3).', ['creator_id'], self::row(Disposition::EraseRow, 'id,campaign_id,creator_id,notified_at', 'System dedupe ledger.'), 'creator_id = subject creator'),
            'board_cards' => new TableRule(null, 'Edge to an anchor; no creator data (§3.3).', [], [
                ...self::keep('id,ulid,board_id,column_id,agency_id,assignment_id,position,created_at,updated_at', 'Edge to an anchor.'),
            ]),
            'board_card_movements' => new TableRule(null, 'Id only; reason is system or agency text (§3.3).', ['triggered_by_user_id'], [
                ...self::keep('id,card_id,from_column_id,to_column_id,triggered_by,triggered_event_key,triggered_by_user_id,reason,created_at', 'Id only; the reason is system or agency text.'),
            ]),
        ];
    }

    // ── §3.4 messaging ──────────────────────────────────────────────────────

    /** @return array<string, TableRule> */
    private static function messaging(): array
    {
        $attachments = 'Creator-authored uploads only (the creator\'s own messages); the S3 objects are deleted per object in Stage 4f, never by shared prefix.';
        $conversation = 'The agency\'s conversation record; body kept (D-C).';
        $withdrawn = 'Text the subject withdrew by editing or deleting their own message (AH-119 B2). Kept while the account lives (never shown to anyone), nulled at erasure on the subject\'s own rows (Q5).';
        $edit = 'AH-119 B2 edit and delete bookkeeping: a timestamp, and the id of the deleting sender (a user FK left pointing at the anonymised user, as `sender_user_id` is).';

        return [
            'messages' => new TableRule(null, 'Body kept (D-C); the creator\'s attachments and withdrawn text scrubbed (§3.4).', ['sender_user_id', 'deleted_by_user_id'], [
                ...self::scrub('attachments', 'attachments of messages whose sender_user_id is the subject user: set to null', $attachments),
                ...self::scrub('original_body,deleted_body', 'original_body and deleted_body of messages whose sender_user_id is the subject user: set to null (selections messages.original_body, messages.deleted_body)', $withdrawn),
                ...self::keep('edited_at,deleted_by_user_id', $edit),
                ...self::keep('id,ulid,thread_id,sender_user_id,sender_role,kind,body,system_event_key,system_event_data,created_at,updated_at,deleted_at', $conversation),
            ]),
            'relationship_messages' => new TableRule(null, 'Body kept (D-C); the creator\'s attachments and withdrawn text scrubbed (§3.4).', ['sender_user_id', 'deleted_by_user_id'], [
                ...self::scrub('attachments', 'attachments of messages whose sender_user_id is the subject user: set to null', $attachments),
                ...self::scrub('original_body,deleted_body', 'original_body and deleted_body of messages whose sender_user_id is the subject user: set to null (selections relationship_messages.original_body, relationship_messages.deleted_body)', $withdrawn),
                ...self::keep('edited_at,deleted_by_user_id', $edit),
                ...self::keep('id,ulid,thread_id,sender_user_id,sender_role,kind,body,created_at,updated_at,deleted_at', $conversation),
            ]),
            'message_threads' => new TableRule(null, 'Edge to an anchor; no creator data of its own (§3.4).', [], [
                ...self::keep('id,ulid,agency_id,assignment_id,last_message_at,created_at,updated_at', 'Edge to an anchor.'),
            ]),
            'relationship_threads' => new TableRule(null, 'Edge to an anchor; no creator data of its own (§3.4).', ['creator_id'], [
                ...self::keep('id,ulid,agency_id,creator_id,last_message_at,created_at,updated_at', 'Edge to an anchor.'),
            ]),
            'message_read_receipts' => new TableRule(Disposition::EraseRow, 'The creator\'s own reading behaviour (§3.4).', ['user_id'], self::row(Disposition::EraseRow, 'id,message_id,user_id,read_at', 'The creator\'s own reading behaviour.'), 'user_id = subject user'),
            'relationship_message_read_receipts' => new TableRule(Disposition::EraseRow, 'The creator\'s own reading behaviour (§3.4).', ['user_id'], self::row(Disposition::EraseRow, 'id,message_id,user_id,read_at', 'The creator\'s own reading behaviour.'), 'user_id = subject user'),
            'message_email_debounces' => new TableRule(Disposition::EraseRow, 'Mail-throttle state for a person who will receive no mail (§3.4).', ['recipient_user_id'], self::row(Disposition::EraseRow, 'id,thread_type,thread_id,recipient_user_id,last_emailed_at,created_at,updated_at', 'Mail-throttle state.'), 'recipient_user_id = subject user'),
        ];
    }

    // ── §3.5 / §3.6 notifications, audit, integrations, jobs ────────────────

    /** @return array<string, TableRule> */
    private static function notificationsAuditJobs(): array
    {
        return [
            'notifications' => new TableRule(null, 'Three populations on different people\'s feeds (§3.5).', ['recipient_user_id', 'actor_user_id'], [
                ...self::scrub('data', 'creator_name and counterparty_name where the subject resolves to the creator; sender_name where actor_user_id is the creator', 'Names embedded in the payload (§4.2).'),
                ...self::keep('id,ulid,recipient_user_id,actor_user_id,subject_type,subject_id,type,read_at,created_at', 'Row, ids and type kept on agency members\' feeds.'),
            ], 'ERASE-ROW where recipient_user_id = subject user (the creator\'s own feed); the other two populations are scrubbed, not deleted'),
            'audit_logs' => new TableRule(null, 'Append-only by model, NOT by grant (the app role holds UPDATE in production, read-back C); scrubbed in five columns by DatabaseAuditScrub, rows kept (§3.6, D-B).', [], [
                ...self::anon('ip,user_agent', AnonValue::Null, 'Belong to the ACTOR (§2.3): nulled on S1 rows and on S5 rows no other user acted in.'),
                ...self::scrub('before,after,metadata', 'key list: AuditPayloadKeys::scrubKeys(), on predicates S1-S5 (map §4.1)', 'Snapshot copies of data erased elsewhere.'),
                ...self::keep('id,ulid,agency_id,actor_type,actor_id,actor_role,action,subject_type,subject_id,subject_ulid,created_at,impersonator_user_id', 'Ids and ulids point at an anonymised row, which is the point of pseudonymising (§4.1).'),
                ...self::keep('reason', 'The deciding party\'s record (D-D).'),
            ]),
            'integration_events' => new TableRule(null, 'payload is the raw vendor body (§3.6); production vendor state unknown.', [], [
                ...self::scrub('payload', 'replaced with {"erased": true} for events whose body contains a subject vendor id', 'Raw vendor body.'),
                ...self::keep('id,provider,provider_event_id,event_type,processed_at,received_at', 'Idempotency key and type kept so a vendor retry is still recognised as a duplicate.'),
                ...self::keep('processing_error', 'Our processor\'s error string; NOT verified to exclude vendor-body content (recorded as a residual).'),
            ]),
            'tracked_jobs' => new TableRule(null, 'Bulk-invite failure rows hold the typed address (§3.6).', ['initiator_user_id'], [
                ...self::scrub('result', 'result.failures[].email where email = old email', 'Typed address in a failure row.'),
                ...self::keep('id,ulid,kind,initiator_user_id,agency_id,status,progress,started_at,completed_at,estimated_completion_at,failure_reason,created_at,updated_at', 'initiator_user_id is an agency member: untouched.'),
            ]),
            'admin_impersonation_sessions' => new TableRule(null, 'Security record of an admin action (§3.6): ip and reason are the admin\'s.', ['admin_user_id', 'impersonated_user_id'], [
                ...self::keep('id,ulid,admin_user_id,impersonated_user_id,reason,token_hash,expires_at,started_at,claimed_at,ended_at,ip,created_at', 'The admin\'s record; impersonated_user_id is an id.'),
            ]),
            'integration_credentials' => new TableRule(Disposition::NotApplicable, 'Agency-scoped vendor credentials, not creator data (§3.6).'),
        ];
    }

    // ── §3.7 no creator data ────────────────────────────────────────────────

    /** @return array<string, TableRule> */
    private static function noCreatorData(): array
    {
        $agencyOrg = 'An agency organisation or brand, not a creator.';

        return [
            'agencies' => new TableRule(Disposition::NotApplicable, 'Agency organisation (§3.7).', [], [], null, [
                'name' => $agencyOrg,
                'billing_email' => 'The agency\'s billing contact.',
                'tax_id' => 'The agency\'s own tax id.',
                'tax_id_country' => 'The agency\'s own tax country.',
                'address' => 'The agency\'s address.',
            ]),
            'admin_profiles' => new TableRule(Disposition::NotApplicable, 'Admin people; a creator is never a row here (§3.7).', ['user_id'], [], null, [
                'ip_allowlist' => 'An admin\'s allowed networks.',
            ]),
            'agency_users' => new TableRule(Disposition::NotApplicable, 'Agency members; a creator is never a row here (§3.7).', ['user_id', 'invited_by_user_id']),
            'agency_user_invitations' => new TableRule(Disposition::NotApplicable, 'An agency invite, not a creator\'s (§3.7).', ['invited_by_user_id', 'accepted_by_user_id'], [], null, [
                'email' => 'The invited agency member.',
                'token_hash' => 'An agency-invite token, not a creator\'s.',
            ]),
            'brands' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7).', [], [], null, [
                'name' => $agencyOrg,
            ]),
            'campaign_exclusive_brands' => new TableRule(Disposition::NotApplicable, 'Agency-authored pivot of campaign to brand (AH-120); holds no creator data and points at no creator or user (§3.7).', []),
            'campaigns' => new TableRule(Disposition::NotApplicable, 'Agency-authored; the creator link is a pivot covered above (§3.7).', ['created_by_user_id'], [], null, [
                'name' => 'A campaign title.',
                'campaign_type' => 'A fixed enum value (normal or for_wave), not personal data.',
            ]),
            'campaign_attachments' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7).', ['attached_by_user_id']),
            'agency_files' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7).', ['uploaded_by_user_id']),
            'waves' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a wave holds no creator data.', ['created_by_user_id'], [], null, [
                'name' => 'A wave title.',
            ]),
            'wave_steps' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a step of a wave\'s tracker holds no creator data. The owner is an agency member (a reference, nulled when the user row is hard-deleted).', ['owner_user_id'], [], null, [
                'name' => 'A step title, not creator data.',
            ]),
            'wave_markets' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a market of a wave is a named group of countries (PL-2.4), linked to no creator, user or client row; there is no user column.', [], [], null, [
                'name' => 'A market label typed by the agency (for example "UK & Ireland"): a place name, not a person.',
            ]),
            'wave_market_countries' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); the countries of a market (PL-2.4): two-letter ISO codes of an agency\'s planning data, no creator or user is a field of it.'),
            'wave_usps' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); marketing planning text about a brand\'s wave (PL-2.1). No creator or user is a field of it; there is no user column.', [], [], null, [
                'title' => 'A USP title: agency-authored free text.',
                'explainer' => 'Agency-authored free text.',
                'creative_angle' => 'Agency-authored free text.',
                'copy_seed' => 'Agency-authored free text.',
            ]),
            'wave_personas' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); an invented marketing archetype for a target audience (PL-2.1), linked to no creator, user or client row; there is no user column.', [], [], null, [
                'name' => 'An invented persona name, not a real person\'s: a marketing archetype written by the agency.',
                'title' => 'A persona title: agency-authored free text.',
                'summary' => 'Agency-authored free text.',
                'core_job' => 'Agency-authored free text.',
                'need' => 'Agency-authored free text.',
                'drivers' => 'Agency-authored list of short texts.',
                'goals' => 'Agency-authored list of short texts.',
                'self_talk' => 'Agency-authored list of short texts.',
                'barriers' => 'Agency-authored list of short texts.',
            ]),
            'wave_persona_angles' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a persona\'s one-line angle on a USP of the same wave (PL-2.1). No creator or user is a field of it.', [], [], null, [
                'explanation' => 'Agency-authored one-line free text.',
            ]),
            'wave_matrix_cells' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); one set cell of the messaging matrix, a level and two short lines about a persona and a USP of the same wave (PL-2.2). No creator or user is a field of it; there is no user column.', [], [], null, [
                'rationale' => 'Agency-authored one-line free text.',
                'message_line' => 'Agency-authored one-line free text.',
            ]),
            'wave_concepts' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a creative concept of a market of a wave (PL-2.3), about a persona and USPs of the same wave. No creator or user is a field of it; there is no user column. The status is the denormalised latest client decision.', [], [], null, [
                'title' => 'A concept title: agency-authored free text.',
                'funnel_note' => 'Agency-authored short free text.',
                'product' => 'Agency-authored free text.',
                'angle' => 'Agency-authored free text.',
                'primary_message' => 'Agency-authored free text.',
                'hypothesis' => 'Agency-authored free text.',
                'hook' => 'Agency-authored free text.',
                'format_visual' => 'Agency-authored free text.',
                'key_points' => 'Agency-authored list of short texts.',
                'payoff' => 'Agency-authored free text.',
                'cta' => 'Agency-authored free text.',
            ]),
            'wave_concept_usps' => new TableRule(Disposition::NotApplicable, 'Structure only (§3.7); the chip that links a concept to a USP of the same wave (PL-2.3).'),
            'wave_concept_images' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a reference image on a concept (PL-2.3). The uploader is a user reference; the file itself is an agency\'s reference material.', ['uploaded_by_user_id'], [], null, [
                'original_filename' => 'A filename typed by the uploading agency user; not creator data.',
            ]),
            'wave_concept_links' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a reference link on a concept (PL-2.3). The server never opens it. No user column.', [], [], null, [
                'url' => 'An https link typed by the agency; not creator data.',
                'title' => 'A link title typed by the agency.',
            ]),
            'wave_concept_decisions' => new TableRule(Disposition::NotApplicable, 'Agency-recorded (§3.7); what a client contact decided on a concept, written by an agency user on their behalf (PL-2.3). The client is NOT a user row and not a creator: the name, note and comment are text the agency typed about a third party. Tech-debt 48: the privacy documents need a sentence on it, and PL-4 decides how the name links to a real client user.', ['recorded_by_user_id'], [], null, [
                'client_name' => 'A client contact\'s name as the agency typed it (a third party, not a user row). Tech-debt 48.',
                'note' => 'The agency\'s note on an approval, about a client contact. Tech-debt 48.',
                'comment' => 'What the client contact asked to change, as the agency typed it. Tech-debt 48.',
            ]),
            // PL-6.1: the hand-off of a wave campaign. Ids, switches and dates; the note is the one text and is scrubbed.
            'assignment_candidate_markers' => new TableRule(Disposition::NotApplicable, 'Whether a wave candidate has been told and when they were confirmed (PL-6.1): ids, a switch, a reason word and dates. No free text, no name. The creator row is anonymised in place and never deleted, so `creator_id` stays.', ['creator_id']),
            'assignment_not_selected_notices' => new TableRule(null, 'The optional personal note an agency person wrote when a creator was "not selected" (PL-6.1): plain text for the creator, shown in the app only. The row (ids, who, when, the batch) stays as the agency\'s record; the NOTE is scrubbed to `[erased]` for an erased creator (selection `assignment_not_selected_notices.note`).', ['creator_id', 'created_by_user_id'], [
                ...self::anon('note', AnonValue::Null, 'Text the agency wrote TO the creator: scrubbed when the creator is erased (ruling 9).'),
                ...self::keep('id,ulid,agency_id,wave_id,assignment_id,creator_id,batch_ulid,created_by_user_id,created_at', 'Ids, the batch and a date: the record that a notice was sent.'),
            ]),
            // PL-6.2: sending the brief. The decline reason is the creator's own words and is scrubbed; everything else is ids and dates.
            'wave_handoff_settings' => new TableRule(Disposition::NotApplicable, 'Agency-authored (PL-6.2): a wave\'s hand-off dates and its one "Notes for creators" block. No creator reference. The notes are an agency text to every creator of the wave.', ['updated_by_user_id'], [], null, [
                'creator_notes' => 'One block of text the agency wrote for ALL creators of the wave; not about one creator.',
            ]),
            'handoff_briefs' => new TableRule(null, 'One brief per wave creator (PL-6.2): the dates, when it was viewed, acknowledged or declined. The creator row is anonymised in place and never deleted, so `creator_id` stays. `decline_reason` is the creator\'s own words and is scrubbed to `[erased]` for an erased creator (selection `handoff_briefs.decline_reason`); the reason is never in an audit row, a push or a mail.', ['creator_id', 'sent_by_user_id'], [
                ...self::anon('decline_reason', AnonValue::Erased, 'The creator\'s own words when they declined: scrubbed to `[erased]` when the creator is erased (PL-6.2). Not null: a database check pairs the reason with `declined_at`.'),
                ...self::keep('id,ulid,agency_id,wave_id,wave_creator_id,assignment_id,creator_id,current_version,sent_at,sent_by_user_id,viewed_at,viewed_version,acknowledged_at,declined_at,ack_due_on,film_due_on,upload_due_on,dates_changed_at,created_at,updated_at', 'Ids, counters and dates: the record of what was sent and when.'),
            ]),
            'handoff_brief_versions' => new TableRule(Disposition::NotApplicable, 'Agency-authored (PL-6.2): what one send contained. The notes are a snapshot of the wave\'s block of text for all creators; no creator reference.', ['sent_by_user_id'], [], null, [
                'creator_notes' => 'A snapshot of the one block of text the agency wrote for all creators of the wave.',
            ]),
            'handoff_brief_version_scripts' => new TableRule(Disposition::NotApplicable, 'Ids only (PL-6.2): which frozen script version was in which brief version.'),
            'handoff_brief_reminders' => new TableRule(Disposition::NotApplicable, 'Ids, a word and a date (PL-6.2): that a reminder was sent once. No free text.'),
            // PL-6.3 footage. KEPT when the creator is erased (Pedram, 2026-12-04): the objects and the rows stay, like scripts and reference
            // pictures. The objects sit under the WAVE prefix (never `creators/{ulid}/`), so the file collector cannot reach them. The
            // creator's own words (the file name and the "what I actually said" text) are scrubbed; the agency's re-film note is kept.
            'footage_submissions' => new TableRule(Disposition::NotApplicable, 'Ids, a state word and dates (PL-6.3): where the creator is with her footage. No free text. Kept with the footage.', ['creator_id']),
            'footage_slots' => new TableRule(null, 'One place for one clip (PL-6.3): the block of the script it belongs to, its state, and two free texts: `said_text` is the creator\'s own words ("what I actually said") and is scrubbed when she is erased (selection `footage_slots.said_text`); `refilm_note` is the agency\'s own note and is kept. The footage itself is KEPT (ruling of 2026-12-04).', ['refilm_by_user_id', 'approved_by_user_id'], [
                ...self::anon('said_text', AnonValue::Null, 'The creator\'s own words about what she said on a take: set to NULL when the creator is erased (PL-6.3).'),
                ...self::keep('id,ulid,agency_id,submission_id,script_id,kind,ref,lane,code,position,spec_hash,state,current_clip_id,refilm_note,refilm_by_user_id,refilm_at,approved_by_user_id,approved_at,changed_since_upload,retired_at,created_at,updated_at', 'Structure, state, dates and the agency\'s own re-film note.'),
            ]),
            'footage_clips' => new TableRule(null, 'One upload attempt, and the file it made (PL-6.3). The objects are KEPT on erasure (ruling of 2026-12-04); the creator\'s own words about the file, `original_filename` and `file_last_modified`, are scrubbed (selection `footage_clips.file_name`). The ONE clip that goes: an earlier clip kept beside its re-film (staging walk C9) is let go at once (selection `footage_clips.kept_refilm` sets `purge_after`; the footage sweep deletes the object within 15 minutes). The object key holds ulids only.', ['uploaded_by_user_id'], [
                ...self::anon('original_filename', AnonValue::Null, 'The name the creator\'s device gave the file: set to NULL when the creator is erased (PL-6.3).'),
                ...self::anon('file_last_modified', AnonValue::Null, 'When the creator\'s device last changed the file (a fingerprint for resuming): set to NULL when the creator is erased (PL-6.3).'),
                ...self::keep('id,ulid,agency_id,slot_id,status,object_key,s3_upload_id,part_size,declared_bytes,actual_bytes,container,declared_mime,uploaded_by_user_id,started_at,last_activity_at,completed_at,expires_at,purge_after,object_deleted_at,refilm_asked_at,created_at,updated_at', 'Ids, sizes, the container word and dates; the object key is ulids only.'),
                ...self::keep('refilm_note', 'The agency\'s own note on why this clip was re-filmed (staging walk C9), copied from `footage_slots.refilm_note` and kept like it: agency free text; may name a person. Tech-debt 48.'),
            ]),
            // PL-7.1: video editing. Jobs, the spec, the questions thread and the brand kit are the agency's work and are KEPT when a creator,
            // an editor or another agency person is erased (ruling R2 of 2026-12-07): user references become NULL ("a former team member").
            'editing_jobs' => new TableRule(Disposition::NotApplicable, 'One editing job: one creator\'s one script of a wave (PL-7.1): ids, a state word, dates and the strategist\'s editing notes. The creator row is anonymised in place and never deleted, so `creator_id` stays; the job is kept (the ads belong to the brand, ruling R2). A deleted editor or strategist becomes NULL.', ['creator_id', 'editor_user_id', 'assigned_by_user_id', 'notes_updated_by_user_id', 'released_by_user_id'], [], null, [
                'notes' => 'The strategist\'s editing notes for the editor (PL-7.1, up to 4000 characters): agency free text; may name a person. KEPT. Tech-debt 48. Never in a mail, a bell text, an audit row or a log.',
            ]),
            'editing_job_messages' => new TableRule(Disposition::NotApplicable, 'The questions thread of an editing job (PL-7.1): plain text between the editor and the agency. KEPT when its author is erased, the author shown as "a former team member" (ruling R2 of 2026-12-07); the author can remove a message (`body` NULL).', ['author_user_id'], [], null, [
                'body' => 'Free text an editor or an agency person typed (PL-7.1, up to 2000 characters); may name a person. Kept after its author is deleted (ruling R2). Tech-debt 48.',
                'request_id' => 'A client-made idempotency key (a random id), not personal data.',
            ]),
            'wave_editing_settings' => new TableRule(Disposition::NotApplicable, 'Agency-authored (PL-7.1): the editing spec of a wave: formats, a length range, three short texts and a number of days. No creator reference.', ['updated_by_user_id'], [], null, [
                'subtitles' => 'A short spec text the agency typed (e.g. "burned-in, Slovak"). Not about a person.',
                'placement' => 'A short spec text the agency typed (e.g. "Meta Reels, keep safe zones"). Not about a person.',
                'end_card' => 'A short spec text the agency typed (e.g. "logo and Order now, 2 s"). Not about a person.',
            ]),
            'brand_editing_kit_files' => new TableRule(Disposition::NotApplicable, 'A file of a brand\'s editing kit (PL-7.1): music, a logo, a font, an end card or a project file the agency uploaded for its editors. The agency\'s own files; never opened by us. The object key holds ulids only. A deleted uploader becomes NULL.', ['uploaded_by_user_id'], [], null, [
                'original_filename' => 'The name the agency\'s machine gave the file; may name a person. Tech-debt 48.',
            ]),
            // PL-7.2: the finished ads. KEPT when the creator, the editor or an agency person is erased (ruling R2: the ads belong to the brand,
            // no time limit for now). The ad file names are scrubbed when the creator is erased: the naming puts her name in them.
            'editing_ads' => new TableRule(Disposition::NotApplicable, 'One finished ad of an editing job (PL-7.2): one per hook of the job\'s script version: ids, the hook\'s ref and letter, a hash of the hook\'s words, a state word and dates. No free text; no person reference.'),
            'editing_ad_versions' => new TableRule(null, 'One version of one finished ad, and the upload that made it (PL-7.2). The objects and the rows are KEPT on erasure (ruling R2); the file name and the modified time the editor\'s machine gave the file are scrubbed when the job\'s creator is erased, because the naming puts her name in them (selection `editing_ad_versions.file_name`). The object keys hold ulids only. A deleted uploader becomes NULL ("a former team member").', ['uploaded_by_user_id'], [
                ...self::anon('original_filename', AnonValue::Null, 'The name the editor\'s machine gave the ad file; the naming puts the creator\'s name in it: set to NULL when the job\'s creator is erased (PL-7.2, ruling R2).'),
                ...self::anon('file_last_modified', AnonValue::Null, 'When the editor\'s machine last changed the file (a fingerprint for resuming): set to NULL with the file name (PL-7.2).'),
                ...self::keep('id,ulid,agency_id,job_id,ad_id,number,status,object_key,s3_upload_id,part_size,declared_bytes,actual_bytes,container,declared_mime,reported_width,reported_height,reported_duration_ms,spec_hash,uploaded_by_user_id,started_at,last_activity_at,completed_at,expires_at,purge_after,object_deleted_at,thumb_status,thumb_object_key,thumb_s3_upload_id,thumb_declared_bytes,thumb_bytes,thumb_width,thumb_height,thumb_completed_at,created_at,updated_at', 'Ids, sizes, the container word, the numbers the browser reported, the hook\'s hash (sha1 of the hook\'s fields, no text), the thumbnail\'s size and dates; the object keys are ulids only.'),
            ]),
            // PL-7.3: the agency's review of the ads. KEPT when the creator, the editor or the agency person who wrote or decided is erased or
            // deleted (ruling R2): the person columns become NULL and the screens say "a former team member". The client-person columns are
            // there for PL-8 and stay NULL in PL-7 (a test pins it).
            'editing_rounds' => new TableRule(Disposition::NotApplicable, 'One revision round of an editing job (PL-7.3): ids, a number, a state word, a reason word, who opened and resubmitted it and when. No free text. A deleted person becomes NULL; the client-person column is unused in PL-7 (PL-8).', ['opened_by_user_id', 'resubmitted_by_user_id']),
            'editing_ad_decisions' => new TableRule(Disposition::NotApplicable, 'An append-only decision on a finished ad (PL-7.3): approved or changes requested, the version seen, and an optional note from the reviewer. KEPT when the decider is erased or deleted, shown as "a former team member" (ruling R2). The client-person column is unused in PL-7 (PL-8).', ['decided_by_user_id'], [], null, [
                'note' => 'Free text a reviewer typed when asking for changes (PL-7.3, up to 2000 characters); may name a person. Kept after its author is deleted (ruling R2). Tech-debt 48. Never in a mail, a bell text, an audit row or a log.',
            ]),
            'editing_comments' => new TableRule(Disposition::NotApplicable, 'A time-coded comment on one version of a finished ad (PL-7.3): plain text and an optional drawing stored as shapes (types, five colour words, widths and points between 0 and 1; never a picture). KEPT when its author is erased or deleted, shown as "a former team member" (ruling R2); the author can remove it (`body` and `drawing` NULL). PL-8: `audience` says which conversation (internal or the client\'s); a client person\'s SUBMITTED comments are kept with `author_client_person_id` NULL when the person is deleted ("a former client contact"), their unsubmitted DRAFTS are deleted (RQ14, `EditingCommentScope::forgetClientDrafts`).', ['author_user_id', 'done_by_user_id'], [], null, [
                'body' => 'Free text a reviewer, the editor or (PL-8) a brand\'s person typed about the ad (up to 2000 characters); may name a person. Kept after its author is deleted (ruling R2; a client draft is deleted with its author, RQ14). Tech-debt 48. Never in a mail, a bell text, an audit row or a log.',
                'request_id' => 'A client-made idempotency key (a random id), not personal data.',
            ]),
            // PL-8 Stage 1 Part 1: client ad review. No creator data and no user data beyond agency-member ids (nulled when an account is
            // hard-deleted, "a former team member"). A client person's columns become NULL with the person row; their drafts go (RQ14).
            'client_ad_batches' => new TableRule(Disposition::NotApplicable, 'A named set of approved ads of one wave sent to the wave\'s brand (PL-8): ids, a state word, a downloads switch, a send count and dates. The three user ids are agency members.', ['sent_by_user_id', 'withdrawn_by_user_id', 'last_sent_by_user_id'], [], null, [
                'name' => 'The batch name the agency typed (for example "Spring ads, batch 1"); may name a person. Tech-debt 48. Never in an audit row or a log; shown to the brand in the portal and in the PL-8 Part 2 mail.',
                'note' => 'An optional message the agency typed for the brand (RQ4); may name a person. Shown in the portal only, never in a mail, an audit row or a log. Tech-debt 48.',
            ]),
            'client_ad_batch_items' => new TableRule(Disposition::NotApplicable, 'One ad as sent in one sending of a batch (PL-8): ids, the version sent, a sending number and a neutral label made from the hook letter ("Hook A"). No free text, no person.'),
            'client_ad_drafts' => new TableRule(Disposition::NotApplicable, 'The brand\'s DRAFT decision on one sent ad before Submit (PL-8): a decision word, an optional note, the last client person who set it, dates and a revision. No user or creator column. The drafts a client person last set are DELETED when that person is deleted (RQ14).', [], [], null, [
                'note' => 'Free text a brand\'s person typed when asking for changes (up to 2000 characters); may name a person. Deleted with the draft when its person is deleted (RQ14). Never in a mail, an audit row or a log.',
            ]),
            'client_ad_submissions' => new TableRule(Disposition::NotApplicable, 'One Submit of the brand\'s feedback on one sending of a batch (PL-8): ids, counts, dates and who forwarded it to the editor (an agency member id). The client person becomes NULL with the person row ("a former client contact", RQ14).', ['forwarded_by_user_id'], [], null, [
                'request_id' => 'A client-made idempotency key (a random id), not personal data.',
            ]),
            // PL-9.1: AI drafts. Agency-side tables; the user ids are agency members and platform admins (nulled when an account is hard-deleted).
            'ai_limits' => new TableRule(Disposition::NotApplicable, 'A spending limit for AI drafts (PL-9.1): a word, an amount, the platform admin who set it. No creator.', ['set_by_user_id']),
            'ai_limit_changes' => new TableRule(Disposition::NotApplicable, 'The history of the AI spending limits (PL-9.1): amounts, dates and the platform admin who changed one. No creator.', ['changed_by_user_id'], [], null, [
                'reason' => 'Why a platform admin changed the limit, typed by them; also in the audit log, where it is required. About money, not about a creator.',
            ]),
            'ai_usage_months' => new TableRule(Disposition::NotApplicable, 'What AI drafts cost per month and agency (PL-9.1): numbers only. No person.'),
            'ai_runs' => new TableRule(Disposition::NotApplicable, 'The log of AI drafts asked for (PL-9.1, ruling Q8): which fields were sent and how long they were, the model, tokens, cost, dates, a result word and the agency member who asked. NEVER the text that was sent. Of a creator only one word is ever on the list of what may be sent: whether a woman or a man speaks, as the person who asked said it for one translation (PL-9.2, ruling T1); the word itself is not on this line. The line points at the place and the script in the wave, and keeps their ids when they are gone.', ['asked_by_user_id'], [], null, [
                'sent_fields' => 'Field names and their number of characters, never a value.',
            ]),
            'ai_drafts' => new TableRule(null, 'Texts proposed by the AI that wait for a person (PL-9.1 and 9.2), and who decided. A draft of a script, or of its translation, was made for one creator and goes with them, whatever was decided (plan §9); what was accepted is agency work in the script and follows its rule. Drafts of USPs, cells and concepts belong to nobody and stay. The text of every draft is deleted 90 days after the decision (`ai:prune`).', ['decided_by_user_id'], [
                ...self::row(Disposition::EraseRow, 'id,ulid,agency_id,run_id,wave_id,market_id,kind,usp_id,persona_id,wave_creator_id,script_id,language,position,content,checks,edited_at,state,decided_by_user_id,decided_at,became_usp_id,became_cell_id,became_concept_id,became_script_id,created_at,updated_at', 'The rows of a script of the creator, or of a place of theirs in a wave. `content` is a marketing text written by a model; it could repeat a name a client typed in an answer (tech-debt 48). `checks` holds codes, numbers and word counts of the English and whether nobody said who speaks, never who does.'),
            ], 'wave_creator_id in the places, or script_id in the scripts, of the subject creator'),
            'wave_creators' => new TableRule(null, 'Agency-authored (§3.7); the structure of a wave\'s creator slots (PL-3.1): which creator sits in which slot of which market. The creator row is anonymised in place and never deleted, so `creator_id` stays and the slot shows "Deleted creator" (Q6). No free text here.', ['creator_id', 'added_by_user_id'], [
                ...self::keep('id,ulid,agency_id,wave_id,market_id,creator_id,persona_id,slot,slot_code,added_by_user_id,created_at,updated_at', 'Structure: the slot, its code and the creator reference; the creator row itself is anonymised (Q6).'),
            ]),
            'wave_creator_decisions' => new TableRule(null, 'The client\'s decision on a creator (PL-3.1). Status, dates and the client contact\'s name stay (the agency\'s record of what its client decided; the name is a third party typed by an agency user, tech-debt 48). `note` and `comment` are free text ABOUT THE CREATOR and are scrubbed for every decision about an erased creator (Q6). `recorded_by_user_id` is an agency member.', ['recorded_by_user_id'], [
                ...self::anon('note,comment', AnonValue::Null, 'Free text about the erased creator (Q6): scrubbed for every decision about them.'),
                ...self::keep('id,ulid,agency_id,wave_id,wave_creator_id,status,client_name,recorded_by_user_id,recorded_at,created_at,updated_at', 'Status, dates and the client contact\'s name are the agency\'s record of what its client decided (tech-debt 48 for the name).'),
            ]),
            'wave_scripts' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a creator\'s script in a wave (PL-3.2a), written by the agency. `concept_id` names the market\'s concept it is made from (staging walk, part 2; the agency\'s work, no person). `angle` is free text the agency typed: it may name a person (a creator, a client contact) and is not scanned; erasing the creator anonymises the creator row in place and does not touch it (the same class as `wave_strategy_notes`; tech-debt 48 carries the privacy sentence). `creator_id` stays (the creator row is never deleted); the two user columns are agency members, nulled when the user row is hard-deleted ("Former member").', ['creator_id', 'created_by_user_id', 'updated_by_user_id'], [], null, [
                'angle' => 'Free text the agency typed for the script\'s brief; may name a creator or a client contact. Tech-debt 48 (privacy documents need the sentence).',
            ]),
            'wave_script_hooks' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a hook of a script (PL-3.2a): its position, shot type and a typed description of the shot. The description is free text the agency typed and may name a person; it is not scanned. Tech-debt 48.', [], [], null, [
                'visual_description' => 'Free text the agency typed to describe the shot; may name a creator or a client contact. Tech-debt 48.',
            ]),
            'wave_script_hook_texts' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); the spoken audio and the on-screen overlay of a hook, per language (PL-3.2a). Free text the agency typed (the words a creator will say): it may name a person and is not scanned. Tech-debt 48.', [], [], null, [
                'body' => 'The words of a script (audio or overlay) as the agency typed them; may name a person. Tech-debt 48.',
            ]),
            'wave_market_script_languages' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); the LOCAL languages a market\'s scripts are written in (PL-3.2b): two-letter language codes and an order. No free text, no creator or client data.'),
            'wave_script_lines' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a spoken line of a script (PL-3.2b): its position, the CTA flag and a revision. The words are in `wave_script_line_texts`. Kept when a creator is erased (the creator row is anonymised in place).'),
            'wave_script_line_texts' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); the spoken text of a line, per language (PL-3.2b). Free text the agency typed (the words a creator will say): it may name a person and is not scanned; erasing a creator does not touch it. Tech-debt 48.', [], [], null, [
                'body' => 'The words of a script line as the agency typed them; may name a person. Tech-debt 48.',
            ]),
            'wave_script_broll' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a B-roll row of a script line (PL-3.2b): position, shot type and a typed description of the shot. The description is free text the agency typed and may name a person; it is not scanned. Tech-debt 48.', [], [], null, [
                'description' => 'Free text the agency typed to describe a B-roll shot; may name a creator or a client contact. Tech-debt 48.',
            ]),
            'wave_script_images' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a reference image on a hook or a line of a script (PL-3.2b). The uploader is a user reference ("Former member" once the user row is hard-deleted). The file is the agency\'s reference material and is KEPT when a creator is erased (ruling 5): RESIDUAL RISK, a reference image may show the erased creator, and nothing scans an image (tech-debt row 40, and the privacy items for Jordan). The file name is text typed on the uploader\'s machine and may name a person.', ['uploaded_by_user_id'], [], null, [
                'original_filename' => 'A file name as the uploader\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            'wave_script_versions' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); one frozen snapshot of a script, made when it was SENT for client review (PL-3.3). `content` holds the script text as sent (angle, setting, hook and line texts, B-roll descriptions, and the title, angle and format/visual of its concept): free text the agency typed that may name a person; it is not scanned. KEPT when a creator is erased (ruling 6: scripts, versions and images are agency work); RESIDUAL RISK doubled by versions, stated here: a creator\'s name inside script text, and a reference picture of the creator. `creator_id` stays (the creator row is anonymised in place); `sent_by_user_id` is an agency member (nulled when the user row is hard-deleted). Tech-debt 48.', ['creator_id', 'sent_by_user_id'], [], null, [
                'content' => 'The script as it was sent: free text the agency typed; may name a creator or a client contact. Tech-debt 48 (privacy documents need the sentence).',
            ]),
            'wave_script_version_images' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a reference image of a frozen script version (PL-3.3). It points at the SAME stored object as the live image row (no copy); the object is deleted only when no live row and no version row points at it. KEPT when a creator is erased (ruling 6): RESIDUAL RISK, a reference image may show the erased creator and nothing scans an image (tech-debt row 40). The file name is text typed on the uploader\'s machine and may name a person.', [], [], null, [
                'original_filename' => 'A file name as the uploader\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            'wave_script_decisions' => new TableRule(null, 'The client\'s decision on ONE VERSION of a script (PL-3.3). Status, dates and the client contact\'s name stay (the agency\'s record of what its client decided; the name is a third party typed by an agency user, tech-debt 48). `note` and `comment` are free text about the script of an erased creator and are scrubbed for every decision on their scripts (ruling 6; selection `wave_script_decisions.free_text`). `recorded_by_user_id` is an agency member.', ['recorded_by_user_id'], [
                ...self::anon('note,comment', AnonValue::Null, 'Free text about the erased creator\'s script: scrubbed for every decision on it.'),
                ...self::keep('id,ulid,agency_id,wave_id,script_id,version_id,status,client_name,source,recorded_by_user_id,recorded_at,created_at,updated_at', 'Status, dates and the client contact\'s name are the agency\'s record of what its client decided (tech-debt 48 for the name).'),
            ]),
            // PL-4.1: the brand's own people. NOT a creator subject: the creator erasure engine never reaches them. Their data goes when an
            // admin deletes the person (`ClientPersonService::delete`, ruling 6), which removes the row and everything that hangs off it.
            'client_people' => new TableRule(Disposition::NotApplicable, 'A client person of a brand (PL-4.1), not a creator or a user. Name and email are personal data of that person; they are removed with the row when an admin deletes the person (ruling 6), which also deletes the codes, devices and portal sessions and scrubs the audit rows the person acted in. The two user ids are agency staff.', ['added_by_user_id', 'removed_by_user_id'], [], null, [
                'name' => 'The name staff typed for a client person; removed with the row on "Delete person".',
                'email' => 'The address as typed; removed with the row on "Delete person".',
                'email_normalized' => 'The lookup key; removed with the row on "Delete person".',
            ]),
            'client_login_codes' => new TableRule(Disposition::NotApplicable, 'One-time sign-in codes of a client person (PL-4.1): a keyed hash, never the code, and counters. Deleted with the person (ON DELETE CASCADE). No creator data.'),
            'client_devices' => new TableRule(Disposition::NotApplicable, 'A remembered browser of a client person, which is also their sign-in history (PL-4.1): ids, dates and a method word. No IP, no user agent. Deleted with the person (ON DELETE CASCADE). No creator data.'),
            'brand_portals' => new TableRule(Disposition::NotApplicable, 'The random public key of a brand\'s portal address (PL-4.1). No person data.'),
            'portal_sessions' => new TableRule(Disposition::NotApplicable, 'Laravel session rows of client people (PL-4.1), in their own table. They hold an encrypted payload, an IP and a user agent; ended and deleted on Remove access and on Delete person, and cleaned by session lifetime. Not a creator or user session.', [], [], null, [
                'ip_address' => 'The client person\'s IP while the session lives; the row is deleted on Remove access and Delete person.',
                'user_agent' => 'The client person\'s browser while the session lives; the row is deleted on Remove access and Delete person.',
            ]),
            // PL-4.2: what the agency shares with a brand's people. Ids, switches and dates; no free text, no name, no address.
            'wave_client_shares' => new TableRule(Disposition::NotApplicable, 'Which section of a wave the agency has switched on for the brand\'s people (PL-4.2): a section word, a market id and a date. The user id says which staff member switched it. No creator or client data.', ['shared_by_user_id']),
            'wave_client_creators' => new TableRule(Disposition::NotApplicable, 'The agency\'s tick "put this creator forward to the brand" (PL-4.2): ids and a date. The creator row is anonymised in place and never deleted, so `creator_id` stays; the portal never shows a creator who was erased (the presenter checks it, and a test pins it). No free text. The user id says which staff member ticked.', ['put_forward_by_user_id']),
            'wave_client_concepts' => new TableRule(Disposition::NotApplicable, 'The agency\'s tick "put this concept forward to the brand" (PL-4.2): ids and a date; removed with the concept (foreign key). No creator data. The user id says which staff member ticked.', ['put_forward_by_user_id']),
            // PL-5.1: what the brand's people answer and say. Third-party text typed by a client person or an agency user; no creator row.
            'wave_client_answers' => new TableRule(null, 'A client answer or an answer an agency user recorded on the client\'s behalf (PL-5.1): append-only; status, a subject, a copy or version, a date and who. The client person is a reference that becomes null when an admin deletes the person (the decision stays, shown as "a former client contact"; ruling 11). An on-behalf row keeps the agency user\'s required reason and an optional typed "who at the client said it" (third-party text typed by staff, tech-debt 48), EXCEPT on an answer about an erased creator\'s slot or script, where both are scrubbed (selection `wave_client_answers.behalf_text`). The "suggest another" reason is a comment row. The answer itself stays on the slot (the slot is anonymised in place).', ['recorded_by_user_id'], [
                ...self::anon('behalf_reason', AnonValue::Erased, 'The reason staff typed for an on-behalf answer on an erased creator\'s slot or script: scrubbed to `[erased]` (a database check needs it non-empty on an on-behalf row). On every other answer it is kept (tech-debt 48).'),
                ...self::anon('behalf_client_name', AnonValue::Null, 'Who at the client said it, as staff typed it, on an answer about an erased creator: scrubbed. Kept on every other answer (tech-debt 48).'),
                ...self::keep('id,ulid,agency_id,brand_id,wave_id,market_id,subject_kind,concept_id,wave_creator_id,script_id,section_key,concept_version_id,script_version_id,content_hash,status,by_kind,client_person_id,recorded_by_user_id,reason_comment_id,request_id,answered_at,created_at', 'Ids, a status word, a hash and dates: the record of what the client decided. The person id is a reference that becomes null on Delete person.'),
            ]),
            'wave_client_comments' => new TableRule(null, 'A comment thread of the client portal (PL-5.1): plain text by a client person or an agency user, anchored to a section, concept, creator, script, script line or picture, with the copy or version it was written on. Deleting a client person KEEPS the text and nulls the identity (ruling 11; residual risk recorded on the merge checklist for the privacy text); an admin can remove the text of one comment (`text_removed_at`). A comment anchored to an erased creator\'s slot, or to a script (or a line or picture of it) of that creator, has its text removed and `text_removed_at` set by the erasure engine (selection `wave_client_comments.creator_text`); the thread, its replies\' order, who wrote each one and the resolved state stay.', ['author_user_id', 'resolved_by_user_id', 'text_removed_by_user_id'], [
                ...self::anon('body', AnonValue::Null, 'Free text a client person or an agency user typed; may name a person. Kept after a person is deleted (ruling 11); an admin can remove it; scrubbed when it is about an erased creator. Tech-debt 48.'),
                ...self::anon('text_removed_at', AnonValue::Now, 'Marks a comment whose text the erasure engine removed: the screen then says the text was removed.'),
                ...self::keep('id,ulid,agency_id,brand_id,wave_id,market_id,anchor_kind,section_key,concept_id,wave_creator_id,script_id,concept_version_id,script_version_id,block_kind,block_ref,picture_kind,picture_ref,parent_id,author_kind,client_person_id,author_user_id,is_reason,edited_at,deleted_at,text_removed_by_user_id,resolved_at,resolved_by_kind,resolved_by_person_id,resolved_by_user_id,request_id,created_at,updated_at', 'Structure: where the thread hangs, who wrote and resolved it (person ids become null on Delete person), and dates.'),
            ]),
            'wave_concept_versions' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a FROZEN copy of a concept as the client sees it (PL-5.1): the client-visible fields only, a hash, a number and why it was made. Free text the agency typed that may name a person; not scanned. Kept (an approval belongs to an exact copy). The user id says who made it.', ['made_by_user_id'], [], null, [
                'content' => 'The concept as sent: free text the agency typed; may name a creator or a client contact. Tech-debt 48.',
            ]),
            'wave_concept_version_images' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); a reference image of a frozen concept copy (PL-5.1). It points at the SAME stored object as the live image row (no copy); the object is deleted only when no live row and no copy points at it. RESIDUAL RISK: a reference image may show a person.', [], [], null, []),
            'agency_activity_mail_marks' => new TableRule(Disposition::NotApplicable, 'When an agency user was last e-mailed about client activity on a wave (PL-5.1 ruling 14, at most one e-mail per 30 minutes): ids and a date. No text, no creator data.', ['user_id']),
            'client_section_views' => new TableRule(Disposition::NotApplicable, 'Which section of a wave a client person read, first and last time, and a count (PL-4.2 ruling 12). No IP, no browser, no content. Kept 12 months (`portal:prune-seen`) and deleted with the person (ON DELETE CASCADE). Not a creator or user record.'),
            'client_reply_reads' => new TableRule(Disposition::NotApplicable, 'Up to which agency reply a client person has read, per question and per sent ad (staging walk C1, C14): ids and codes. No text, no staff member. Deleted with the person (ON DELETE CASCADE). Not a creator or user record.'),
            'client_notifications' => new TableRule(Disposition::NotApplicable, 'A record that "Notify client" was pressed for a wave (PL-4.2 ruling 11): counts only, never an address or a name. The user id says which staff member pressed it. No creator or client data.', ['sent_by_user_id']),
            'wave_copies' => new TableRule(Disposition::NotApplicable, 'Bookkeeping of a copy from a previous wave (PL-3.3): a state and image counts. No free text, no creator or client data.'),
            'wave_copy_images' => new TableRule(Disposition::NotApplicable, 'Work rows of the queued job that copies concept images into a new wave (PL-3.3): storage keys and a state. The file name is the source image\'s (text typed on the uploader\'s machine; it may name a person; tech-debt 48). No creator data.', [], [], null, [
                'original_filename' => 'A file name as the uploader\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            'wave_strategy_completions' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); the strategist\'s mark that a USP, persona or matrix step is complete (PL-2.5). A state flag with who and when: no free text, no creator or client data. `completed_by_user_id` is an agency member (nulled when the user row is hard-deleted; the screen then says "Former member").', ['completed_by_user_id']),
            'wave_strategy_notes' => new TableRule(null, 'Agency-authored (§3.7); INTERNAL working notes on a strategy step (PL-2.5), never shown to a client or a creator. The body is free text an agency user typed and it may name a person (a creator, a client contact, a colleague): it is not scanned, and erasing a creator does not touch a market-level note (tech-debt 48). PL-3.3: a note attached to ONE SCRIPT (`script_id`) of the erased creator is about that creator\'s work: its body is scrubbed to `[erased]` (NOT NULL column). `author_user_id` is an agency member (nulled when the user row is hard-deleted; the screen then says "Former member").', ['author_user_id'], [
                ...self::anon('body', AnonValue::Erased, 'PL-3.3: a note on a script of the erased creator (selection `wave_strategy_notes.script_body`); every other note keeps its body (tech-debt 48).'),
                ...self::keep('id,ulid,agency_id,wave_id,step,market_id,script_id,author_user_id,parent_note_id,edited_at,created_at,updated_at', 'Structure: where the note hangs, whose reply it is, and who wrote it (parent_note_id is the reply link, PL-5.1).'),
            ]),
            'brand_files' => new TableRule(Disposition::NotApplicable, 'Agency-authored (§3.7); client files on a brand. PL-6X.1: a file may also be sent by a client person (`uploaded_by_client_person_id`, set null on Delete person); the file NAME is text the sender\'s machine gave it and may name a person (tech-debt 48).', ['uploaded_by_user_id'], [], null, [
                'original_filename' => 'A file name as the sender\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            // PL-6X.1: the onboarding questionnaire. The answers belong to the BRAND (the client's own words about their business), not to a creator.
            // Deleting a client person keeps the answers and nulls who gave them (a FK `ON DELETE SET NULL`); the rows that carry the person's own
            // contact details inside an answer (the three "people" questions) are scrubbed by `QuestionnairePersonScrub`, called next to `ClientPersonAuditScrub`.
            'brand_questionnaires' => new TableRule(Disposition::NotApplicable, 'One per brand (PL-6X.1): when it was sent and submitted, by whom. Ids and dates. No free text.', ['sent_by_user_id']),
            'brand_questionnaire_answers' => new TableRule(Disposition::NotApplicable, 'One answer per question (PL-6X.1): a JSON value, a revision and who gave it (a client person id, set null on Delete person). The value is what the brand\'s people typed about their business and may name a person; the three "people" questions hold names, roles and e-mail addresses of colleagues, which Delete person scrubs by e-mail match. RESIDUAL RISK: free text that names a person is not searched (tech-debt 48).', [], [], null, [
                'value' => 'Free text and contact rows the brand\'s people typed; may name or address a person. Tech-debt 48; the people questions are scrubbed on Delete person.',
            ]),
            'brand_questionnaire_files' => new TableRule(Disposition::NotApplicable, 'Which Client file answers which question (PL-6X.1): ids only.'),
            'brand_questionnaire_uploads' => new TableRule(Disposition::NotApplicable, 'A Client file being sent in parts (PL-6X.1): the object key (ulids), a state, a size and the name the sender\'s machine gave the file. Swept when abandoned.', [], [], null, [
                'original_filename' => 'A file name as the sender\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            // PL-6X.2: Home, Files and Team for the brand's people. No client-person data of its own: ids, states and dates (plus one agency-typed title).
            'client_person_inviters' => new TableRule(Disposition::NotApplicable, 'Who invited whom (PL-6X.2): a row exists only for a person another client person added (the "Added by client" mark). The invitee\'s row goes with the invitee (ON DELETE CASCADE); the inviter column is set null when the inviter is deleted. Ids and a date.'),
            'file_requests' => new TableRule(Disposition::NotApplicable, 'A file the agency asks the brand\'s people for (PL-6X.2): a short title an agency user typed, a state and dates. No client-person data. Kept after a person is deleted.', ['requested_by_user_id', 'withdrawn_by_user_id'], [], null, [
                'title' => 'A short text an agency user typed about what is needed; may name a person. Tech-debt 48. Never in a mail, an audit row or a notification.',
            ]),
            'brand_client_files' => new TableRule(Disposition::NotApplicable, 'This Client file was sent by the brand\'s own people, and the request it answers (PL-6X.2): ids only. The uploader is set null on Delete person ("a former client contact"); the file, its name and the note the sender typed for the agency stay (the file belongs to the brand, ruling 13; walk ruling A3).', [], [], null, [
                'note' => 'A free-text note the sender typed for the agency when sending the file (PL-6X.2, up to 500 characters); may name a person. KEPT on erasure with the file, like the file name (ruling 13). Tech-debt 48. Never in a mail, a bell text, an audit row or a log.',
            ]),
            'client_file_uploads' => new TableRule(Disposition::NotApplicable, 'A Files-page upload in parts (PL-6X.2): the object key (ulids), a state, a size and the name the sender\'s machine gave the file. Swept when abandoned.', [], [], null, [
                'original_filename' => 'A file name as the sender\'s machine named it; may name a person. Tech-debt 48.',
            ]),
            'brand_client_activity_marks' => new TableRule(Disposition::NotApplicable, 'When an agency user was last told in the bell about a brand\'s client file uploads (PL-6X.2): ids and dates. No text.', ['user_id']),
            'brand_questionnaire_comments' => new TableRule(Disposition::NotApplicable, 'A comment on one question of the questionnaire (PL-6X.1, a sibling of `wave_client_comments`): plain text by a client person or an agency user. Deleting a client person KEEPS the text and nulls the identity (the same ruling as PL-5.1, residual risk on the merge checklist); an admin can remove the text of one comment.', ['author_user_id', 'resolved_by_user_id', 'text_removed_by_user_id'], [], null, [
                'body' => 'Free text a client person or an agency user typed; may name a person. Kept after a person is deleted; an admin can remove it. Tech-debt 48.',
            ]),
            'brand_questionnaire_marks' => new TableRule(Disposition::NotApplicable, 'When an agency user was last told (in-app, e-mail) about the brand\'s questionnaire (PL-6X.1): ids and dates. No text.', ['user_id']),
            'brand_client_settings' => new TableRule(Disposition::NotApplicable, 'Per-brand settings for the brand\'s people (PL-6X.1): the booking link, the Meta partner ID and the design contact e-mail an agency typed. No client-person data.', ['updated_by_user_id'], [], null, [
                'booking_url' => 'A calendar link the agency typed for the brand\'s people; may carry a person\'s name in the path. Tech-debt 48.',
                'meta_partner_id' => 'The agency\'s Meta partner ID for this brand (digits): a business id, no person. Listed so the column is classified.',
                'design_contact_email' => 'The e-mail address of the agency\'s design contact for this brand, typed by an agency user; may name a person. Tech-debt 48.',
            ]),
            // PL-6X.1: the creator's extra files per script. KEPT when the creator is erased (the same ruling as footage): the objects and rows stay;
            // the file name and the note (the creator's own words) are scrubbed (selection `footage_extras.words`).
            'footage_extras' => new TableRule(null, 'One extra file a creator added to a script: photo, audio or video (PL-6X.1). The objects are KEPT on erasure (the footage ruling of 2026-12-04); the creator\'s own words about the file, `original_filename` and `note`, are scrubbed (selection `footage_extras.words`). The object key holds ulids only.', ['uploaded_by_user_id'], [
                ...self::anon('original_filename', AnonValue::Null, 'The name the creator\'s device gave the file: set to NULL when the creator is erased (PL-6X.1).'),
                ...self::anon('note', AnonValue::Null, 'The creator\'s own note about the file: set to NULL when the creator is erased (PL-6X.1).'),
                ...self::keep('id,ulid,agency_id,submission_id,script_id,status,kind,container,declared_mime,object_key,s3_upload_id,part_size,declared_bytes,actual_bytes,uploaded_by_user_id,started_at,last_activity_at,completed_at,expires_at,removed_at,object_deleted_at,created_at,updated_at', 'Ids, sizes, the kind and container words and dates; the object key is ulids only.'),
            ]),
            'talent_pools' => new TableRule(Disposition::NotApplicable, 'Agency-authored; membership is talent_pool_creators (§3.7).', ['created_by_user_id'], [], null, [
                'name' => 'A pool title.',
            ]),
            'boards' => new TableRule(Disposition::NotApplicable, 'Structure only (§3.7).'),
            'board_columns' => new TableRule(Disposition::NotApplicable, 'Structure only (§3.7).', [], [], null, [
                'name' => 'A column title.',
                'color_token' => 'A design-system colour name, not an auth token.',
                'stage_key' => 'A fixed stage identifier on a wave board (selected, filming, ...), not personal data.',
            ]),
            'board_automations' => new TableRule(Disposition::NotApplicable, 'Structure only (§3.7).'),
            'admin_automation_rules' => new TableRule(Disposition::NotApplicable, 'Admin configuration (§3.7).', [], [], null, [
                'name' => 'A rule title.',
            ]),
        ];
    }
}
