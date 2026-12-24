<?php

declare(strict_types=1);

namespace App\Community\Enums;

enum TicketKind: string
{
    case Logic = 'logic';
    case UnlockRequest = 'unlock_request';
}
