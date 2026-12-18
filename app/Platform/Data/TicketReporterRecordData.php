<?php

declare(strict_types=1);

namespace App\Platform\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('TicketReporterRecord')]
class TicketReporterRecordData extends Data
{
    public function __construct(
        public int $finishedCount,
        public int $fixedCount,
    ) {
    }
}
