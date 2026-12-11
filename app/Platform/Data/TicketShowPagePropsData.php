<?php

declare(strict_types=1);

namespace App\Platform\Data;

use App\Community\Data\CommentData;
use App\Community\Enums\TicketAction;
use App\Data\UserData;
use App\Data\UserPermissionsData;
use Carbon\Carbon;
use Spatie\LaravelData\Attributes\AutoInertiaDeferred;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('TicketShowPageProps')]
class TicketShowPagePropsData extends Data
{
    public function __construct(
        public TicketListEntryData $ticket,
        public ?AchievementData $achievement,
        public ?LeaderboardData $leaderboard,
        public string $ticketableDescription,
        public ?UserData $maintainer,
        public bool $isViewerReporter,
        public bool $shouldOfferManualUnlock,
        public UserPermissionsData $can,
        /** @var TicketRelatedEntryData[] $relatedTickets */
        public array $relatedTickets,
        public int $siblingUnresolvedTicketCount,
        public int $siblingResolvedTicketCount,
        /** @var TicketRelatedEntryData[] $reporterGameTickets */
        public array $reporterGameTickets,
        /** @var TicketRelatedEntryData[] $otherReporterGameTickets */
        public Lazy|array $otherReporterGameTickets,
        public ?TicketReporterUnlockData $reporterUnlock,
        public ?int $unlocksSinceReported,
        public ?int $recentOtherHashUnlockCount,
        public ?Carbon $logicChangedAfterReportAt,
        public ?TicketAlreadyFixedEvidenceData $alreadyFixedEvidence,
        public ?int $reportedTriggerVersion,
        public ?int $currentTriggerVersion,
        public ?LeaderboardEntryData $reporterLeaderboardEntry,
        public ?int $leaderboardEntryCount,
        public ?string $reportBody,
        /** @var CommentData[] $comments */
        public array $comments,
        /** @var TicketChangelogEntryData[] $changelog */
        public array $changelog,
        /** @var AttachmentData[] $attachments */
        public array $attachments,
        public AttachmentRulesData $attachmentRules,
        public bool $shouldAskForRapFile,
        /** @var TicketAction[] $allowedTicketActions */
        public array $allowedTicketActions,
        public bool $hasReporterHistoryAccess,
        public ?Carbon $autoCloseAt,
        public ?Carbon $claimExpiresAt,
        #[AutoInertiaDeferred]
        public Lazy|PlayerGameActivityData|null $reporterActivity,
    ) {
    }
}
