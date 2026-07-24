<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum JobStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case Complete = 'complete';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Scheduled => 'Scheduled',
            self::InProgress => 'In Progress',
            self::Complete => 'Complete',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'gray',
            self::Scheduled => 'info',
            self::InProgress => 'warning',
            self::Complete => 'success',
        };
    }

    /**
     * Complete requires date_completed; every other status forbids it — see
     * docs/findings.md #12, a rule the data demonstrates with no exceptions.
     */
    public function isOutstanding(): bool
    {
        return $this !== self::Complete;
    }
}
