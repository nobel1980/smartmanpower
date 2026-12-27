<?php

namespace App\Domain\Platform\Support;

/**
 * Canonical feature keys and default subscription plan catalog.
 */
final class FeatureCatalog
{
    public const CORE_ERP = 'core.erp';

    public const FINANCE_LEDGER = 'finance.ledger';

    public const PROCESSING_BMET = 'processing.bmet';

    public const AI_OCR = 'ai.ocr';

    public const AI_MATCHING = 'ai.matching';

    public const WHATSAPP_INBOX = 'whatsapp.inbox';

    public const WHATSAPP_AGENT = 'whatsapp.agent';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::CORE_ERP,
            self::FINANCE_LEDGER,
            self::PROCESSING_BMET,
            self::AI_OCR,
            self::AI_MATCHING,
            self::WHATSAPP_INBOX,
            self::WHATSAPP_AGENT,
        ];
    }

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     description: string,
     *     monthly_price: string,
     *     currency: string,
     *     sort_order: int,
     *     features: list<array{feature_key: string, enabled: bool, limit_value: int|null}>
     * }>
     */
    public static function defaultPlans(): array
    {
        return [
            [
                'code' => 'starter',
                'name' => 'Starter',
                'description' => 'Core recruitment ERP and BMET processing for growing agencies.',
                'monthly_price' => '4999.0000',
                'currency' => 'BDT',
                'sort_order' => 1,
                'features' => [
                    ['feature_key' => self::CORE_ERP, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::PROCESSING_BMET, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::FINANCE_LEDGER, 'enabled' => false, 'limit_value' => null],
                    ['feature_key' => self::AI_OCR, 'enabled' => false, 'limit_value' => null],
                    ['feature_key' => self::AI_MATCHING, 'enabled' => false, 'limit_value' => null],
                    ['feature_key' => self::WHATSAPP_INBOX, 'enabled' => false, 'limit_value' => null],
                    ['feature_key' => self::WHATSAPP_AGENT, 'enabled' => false, 'limit_value' => null],
                ],
            ],
            [
                'code' => 'growth',
                'name' => 'Growth',
                'description' => 'Full ERP, double-entry ledger, AI OCR extraction, and WhatsApp inbox.',
                'monthly_price' => '14999.0000',
                'currency' => 'BDT',
                'sort_order' => 2,
                'features' => [
                    ['feature_key' => self::CORE_ERP, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::PROCESSING_BMET, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::FINANCE_LEDGER, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::AI_OCR, 'enabled' => true, 'limit_value' => 500],
                    ['feature_key' => self::AI_MATCHING, 'enabled' => false, 'limit_value' => null],
                    ['feature_key' => self::WHATSAPP_INBOX, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::WHATSAPP_AGENT, 'enabled' => false, 'limit_value' => null],
                ],
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'Full AI suite, matching, automated WhatsApp agent, and high quotas.',
                'monthly_price' => '39999.0000',
                'currency' => 'BDT',
                'sort_order' => 3,
                'features' => [
                    ['feature_key' => self::CORE_ERP, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::PROCESSING_BMET, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::FINANCE_LEDGER, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::AI_OCR, 'enabled' => true, 'limit_value' => 5000],
                    ['feature_key' => self::AI_MATCHING, 'enabled' => true, 'limit_value' => 2000],
                    ['feature_key' => self::WHATSAPP_INBOX, 'enabled' => true, 'limit_value' => null],
                    ['feature_key' => self::WHATSAPP_AGENT, 'enabled' => true, 'limit_value' => 10000],
                ],
            ],
        ];
    }
}
