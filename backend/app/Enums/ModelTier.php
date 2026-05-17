<?php

declare(strict_types=1);

namespace App\Enums;

enum ModelTier: string
{
    case Embedding = 'embedding';
    case Haiku     = 'haiku';
    case Sonnet    = 'sonnet';
    case Opus      = 'opus';

    public function downgrade(): ?self
    {
        return match ($this) {
            self::Opus      => self::Sonnet,
            self::Sonnet    => self::Haiku,
            self::Haiku     => null,           // can't downgrade below haiku for generation
            self::Embedding => null,           // embedding has no cheaper option
        };
    }

    public function configKey(): string
    {
        return "ai.tiers.{$this->value}";
    }
}
