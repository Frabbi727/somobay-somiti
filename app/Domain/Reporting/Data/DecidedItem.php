<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One approval or rejection that was made: what, by whom, when and why.
 */
final readonly class DecidedItem
{
    public function __construct(
        public string $type,
        public Model $record,
        public ?string $by,
        public CarbonImmutable $at,
        public ?string $reason = null,
        public bool $selfDecided = false,
    ) {}
}
