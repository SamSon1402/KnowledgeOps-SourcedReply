<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Bucketed confidence used by adapters to colour-tag answers. We don't
 * surface the raw float — it's misleading precision. Three bands map
 * cleanly to the three things a user does: trust, double-check, ignore.
 */
enum ConfidenceBand: string
{
    case High = 'high';     // ≥ 0.80, multiple high-score sources agree
    case Med  = 'medium';   // 0.60–0.80, single source or weaker agreement
    case Low  = 'low';      // < 0.60, refuse-or-warn territory

    public static function fromScore(float $score): self
    {
        return match (true) {
            $score >= 0.80 => self::High,
            $score >= 0.60 => self::Med,
            default        => self::Low,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::High => 'High confidence',
            self::Med  => 'Partial match',
            self::Low  => 'Low confidence',
        };
    }
}
