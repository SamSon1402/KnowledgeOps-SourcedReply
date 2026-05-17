<?php

declare(strict_types=1);

namespace App\Enums;

enum AnswerStatus: string
{
    case Pending             = 'pending';
    case Retrieved           = 'retrieved';
    case Generated           = 'generated';
    case Validated           = 'validated';
    case ValidationFailed    = 'validation_failed';
    case Delivered           = 'delivered';
    case Refused             = 'refused';   // we chose not to answer

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Delivered, self::Refused, self::ValidationFailed => true,
            default => false,
        };
    }
}
