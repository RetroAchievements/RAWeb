import type { FC } from 'react';
import { useTranslation } from 'react-i18next';
import { LuChartBar } from 'react-icons/lu';

import { GameTitle } from '@/common/components/GameTitle';
import { cn } from '@/common/utils/cn';
import { useDiffForHumans } from '@/common/utils/l10n/useDiffForHumans';

import { ticketListCellClassNames } from '../../utils/column-definitions/ticketListCellClassNames';
import { TicketAttachmentGlyph } from '../TicketAttachmentGlyph';
import { TicketSignalVerdict } from '../TicketSignalVerdict';
import { TicketStateGlyph } from '../TicketStateGlyph';

interface TicketListMobileRowProps {
  entry: App.Platform.Data.TicketListEntry;
  hasAttachmentSlot: boolean;
  hasVerdictSlot: boolean;

  /** Should be falsy for game-scoped lists, as it'd be redundant. */
  shouldShowGameTitle: boolean;

  /** Should be falsy under a group header that already names the achievement or leaderboard. */
  shouldShowTicketable: boolean;
}

export const TicketListMobileRow: FC<TicketListMobileRowProps> = ({
  entry,
  hasAttachmentSlot,
  hasVerdictSlot,
  shouldShowGameTitle,
  shouldShowTicketable,
}) => {
  const { t } = useTranslation();
  const { diffForHumans } = useDiffForHumans();

  return (
    <div role="cell" className="flex w-full min-w-0 items-center gap-2 sm:hidden">
      <TicketStateGlyph state={entry.state} className="flex-none" />

      {hasVerdictSlot ? (
        <div className="flex w-4 flex-none items-center justify-center">
          {entry.signals ? (
            <TicketSignalVerdict
              hasTooltip={false}
              reportedAt={entry.createdAt}
              signals={entry.signals}
            />
          ) : null}
        </div>
      ) : null}

      {hasAttachmentSlot ? (
        <div className="flex w-4 flex-none items-center justify-center">
          {entry.attachmentKinds ? (
            <TicketAttachmentGlyph attachmentKinds={entry.attachmentKinds} hasTooltip={false} />
          ) : null}
        </div>
      ) : null}

      {shouldShowTicketable ? (
        <MobileTicketableLabel entry={entry} shouldShowGameTitle={shouldShowGameTitle} />
      ) : (
        <span className="min-w-0 flex-1 truncate text-link">
          {t('Ticket #{{ticketId}}', { ticketId: entry.id })}
        </span>
      )}

      <div className="ml-auto flex flex-none items-center gap-2">
        {entry.reporter ? (
          <img
            loading="lazy"
            decoding="async"
            width={16}
            height={16}
            src={entry.reporter.avatarUrl}
            alt="" // empty string is actually a sentinel value for assistive devices
            className="rounded-xs"
          />
        ) : null}

        <span className={ticketListCellClassNames.dimText} suppressHydrationWarning={true}>
          {diffForHumans(entry.createdAt, { style: 'narrow' })}
        </span>
      </div>
    </div>
  );
};

interface MobileTicketableLabelProps {
  entry: App.Platform.Data.TicketListEntry;
  shouldShowGameTitle: boolean;
}

const MobileTicketableLabel: FC<MobileTicketableLabelProps> = ({ entry, shouldShowGameTitle }) => (
  <>
    {entry.ticketableType === 'achievement' && entry.ticketableBadgeUrl ? (
      <img
        loading="lazy"
        decoding="async"
        width={24}
        height={24}
        src={entry.ticketableBadgeUrl}
        alt=""
        className="flex-none rounded-xs"
      />
    ) : null}

    {entry.ticketableType === 'leaderboard' ? (
      <LuChartBar aria-hidden="true" className="size-6 flex-none text-link" />
    ) : null}

    <div className="flex min-w-0 flex-1 flex-col">
      <span className="truncate text-link">{entry.ticketableTitle}</span>

      {shouldShowGameTitle ? (
        <GameTitle
          title={entry.game.title}
          className={cn('min-w-0 truncate text-xs', ticketListCellClassNames.dimText)}
        />
      ) : null}
    </div>
  </>
);
