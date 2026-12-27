<?php

namespace App\Domain\Platform\Support;

use InvalidArgumentException;

final class UsageMeterCatalog
{
    public const METER_AI_OCR = 'ai.ocr';

    public const METER_AI_MATCHING = 'ai.matching';

    public const METER_WHATSAPP_MESSAGES = 'whatsapp.messages';

    public const METER_WHATSAPP_AGENT = 'whatsapp.agent';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::METER_AI_OCR,
            self::METER_AI_MATCHING,
            self::METER_WHATSAPP_MESSAGES,
            self::METER_WHATSAPP_AGENT,
        ];
    }

    public static function featureFor(string $meterKey): string
    {
        return match ($meterKey) {
            self::METER_AI_OCR => FeatureCatalog::AI_OCR,
            self::METER_AI_MATCHING => FeatureCatalog::AI_MATCHING,
            self::METER_WHATSAPP_MESSAGES => FeatureCatalog::WHATSAPP_INBOX,
            self::METER_WHATSAPP_AGENT => FeatureCatalog::WHATSAPP_AGENT,
            default => throw new InvalidArgumentException("Unknown usage meter key: {$meterKey}"),
        };
    }

    public static function labelFor(string $meterKey): string
    {
        return match ($meterKey) {
            self::METER_AI_OCR => 'AI OCR Extractions',
            self::METER_AI_MATCHING => 'AI Candidate Matching Runs',
            self::METER_WHATSAPP_MESSAGES => 'WhatsApp Messages',
            self::METER_WHATSAPP_AGENT => 'WhatsApp AI Agent Replies',
            default => $meterKey,
        };
    }
}
