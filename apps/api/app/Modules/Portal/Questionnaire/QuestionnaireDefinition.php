<?php

declare(strict_types=1);

namespace App\Modules\Portal\Questionnaire;

use App\Modules\Strategy\StrategyLimits;

/**
 * PL-6X.1: the fixed, versioned onboarding questionnaire. The same 35 questions for every brand. A question's KEY is its identity: keys are
 * never renamed and never reused; a change of kinds or keys is a new VERSION (a new `v2()`), and a questionnaire keeps the version it was sent.
 *
 * Counts per section (ruling 1): 3 / 4 / 5 / 5 / 6 / 4 / 2 / 6 = 35. The partner-ID block of section 8 is not a question (it comes from an
 * agency setting); "Upload proof" belongs to the claims question (`proof_claims`).
 *
 * Option KEYS below are ids chosen from the frames' option COUNTS (4 goals, 6 spend bands, 6 feel tags, 5 steps, 7 channels); the visible words
 * belong to the portal (Stage 2). Keys are stable from this version on.
 */
final class QuestionnaireDefinition
{
    public const int VERSION = 1;

    public const int TEXT_LONG = 2000;

    public const int TEXT_SHORT = 500;

    public const int OTHER_MAX = 120;

    public const int LINK_MAX = 500;

    public const int FILES_PER_QUESTION = 10;

    /** @var list<string> section keys in order */
    public const array SECTIONS = ['business', 'goals', 'audience', 'voice', 'product', 'history', 'proof', 'access'];

    /** @return list<Question> */
    public static function questions(int $version = self::VERSION): array
    {
        if ($version !== self::VERSION) {
            return [];
        }

        $f = self::FILES_PER_QUESTION;

        return [
            // 1 Business snapshot (3)
            new Question('contact_primary', 'business', 'people', max: 1),
            new Question('signoff_contacts', 'business', 'people', max: 5),
            new Question('finance_contact', 'business', 'people', max: 1),
            // 2 Commercial goals (4)
            new Question('goal_primary', 'goals', 'multi', options: ['sales', 'new_customers', 'app_installs', 'brand_awareness'], max: 4),
            new Question('cpa_target', 'goals', 'number', max: 100000),
            new Question('roas_target', 'goals', 'number', required: false, max: 1000, skippable: true),
            new Question('spend_range', 'goals', 'single', options: ['lt_5k', '5k_15k', '15k_50k', '50k_150k', '150k_500k', 'gt_500k'], details: ['current', 'planned']),
            // 3 Audience truths (5)
            new Question('audience_primary', 'audience', 'text', max: self::TEXT_SHORT),
            new Question('audience_secondary', 'audience', 'text', required: false, max: self::TEXT_SHORT, skippable: true),
            new Question('pain_point', 'audience', 'text', max: self::TEXT_SHORT),
            new Question('emotional_driver', 'audience', 'text', max: self::TEXT_SHORT),
            new Question('why_choose', 'audience', 'text', max: 160),
            // 4 Brand & voice (5)
            new Question('brand_feel', 'voice', 'multi', options: ['bold', 'playful', 'premium', 'warm', 'authentic', 'minimal'], max: 3, allowOther: true),
            new Question('provocative', 'voice', 'single', options: ['1', '2', '3', '4', '5']),
            new Question('red_lines', 'voice', 'text', max: self::TEXT_LONG),
            new Question('guidelines_file', 'voice', 'file', maxFiles: $f, fileType: 'guidelines'),
            new Question('tone_file', 'voice', 'file', required: false, maxFiles: $f, fileType: 'guidelines', skippable: true),
            // 5 Product & offer (6)
            new Question('products', 'product', 'rows', fields: ['name' => 80, 'url_link' => self::LINK_MAX], max: 10),
            new Question('core_benefit', 'product', 'text', max: self::TEXT_SHORT),
            new Question('usps', 'product', 'rows', fields: ['title' => StrategyLimits::USP_TITLE, 'explainer' => StrategyLimits::USP_EXPLAINER], max: 10),
            new Question('pricing', 'product', 'text', max: self::TEXT_SHORT),
            new Question('offers', 'product', 'text', max: self::TEXT_SHORT),
            new Question('objections', 'product', 'rows', fields: ['text' => 200], max: 3),
            // 6 Performance history (4)
            new Question('channels', 'history', 'multi', options: ['meta', 'tiktok', 'youtube', 'google', 'snapchat', 'influencer', 'other_channel'], max: 7),
            new Question('worked_best', 'history', 'text', max: self::TEXT_LONG),
            new Question('not_worked', 'history', 'text', max: self::TEXT_LONG),
            new Question('biggest_mistake', 'history', 'text', max: self::TEXT_LONG),
            // 7 Proof & constraints (2): the claims question also takes the proof files
            new Question('proof_claims', 'proof', 'text', max: self::TEXT_LONG, maxFiles: $f, fileType: 'research'),
            new Question('legal_constraints', 'proof', 'text', max: self::TEXT_LONG),
            // 8 Access & assets (6)
            new Question('figma_access', 'access', 'link', max: self::LINK_MAX),
            new Question('existing_ads', 'access', 'link', max: self::LINK_MAX),
            new Question('imagery_links', 'access', 'link', max: self::LINK_MAX),
            new Question('brand_assets_file', 'access', 'file', maxFiles: $f, fileType: 'assets'),
            new Question('meta_account_id', 'access', 'text', max: 40),
            new Question('tiktok_account_id', 'access', 'text', required: false, max: 40, skippable: true),
        ];
    }

    /** @return array<string, Question> by key */
    public static function byKey(int $version = self::VERSION): array
    {
        $out = [];
        foreach (self::questions($version) as $q) {
            $out[$q->key] = $q;
        }

        return $out;
    }

    public static function find(string $key, int $version = self::VERSION): ?Question
    {
        return self::byKey($version)[$key] ?? null;
    }

    /** @return array<string, int> section => number of questions */
    public static function sectionSizes(int $version = self::VERSION): array
    {
        $out = array_fill_keys(self::SECTIONS, 0);
        foreach (self::questions($version) as $q) {
            $out[$q->section]++;
        }

        return $out;
    }
}
