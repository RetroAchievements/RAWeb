import type { FC, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { route } from 'ziggy-js';

import {
  BaseTable,
  BaseTableBody,
  BaseTableCell,
  BaseTableHead,
  BaseTableRow,
} from '@/common/components/+vendor/BaseTable';
import {
  BaseTooltip,
  BaseTooltipContent,
  BaseTooltipPortal,
  BaseTooltipTrigger,
} from '@/common/components/+vendor/BaseTooltip';
import { InertiaLink } from '@/common/components/InertiaLink';
import { useFormatDate } from '@/common/hooks/useFormatDate';
import { usePageProps } from '@/common/hooks/usePageProps';
import { buildAchievementLogicHref } from '@/common/utils/buildAchievementLogicHref';
import type { TranslatedString } from '@/types/i18next';

import { useLeaderboardFormatLabels } from '../../hooks/useLeaderboardFormatLabels';
import { getGameHashDisplayLabel } from '../../utils/getGameHashDisplayLabel';
import { getTicketResponsibleDeveloper } from '../../utils/getTicketResponsibleDeveloper';
import { TicketClaimActions } from '../TicketClaimActions';
import { TicketLogicVersionLink } from '../TicketLogicVersionLink';
import { TicketUserValue } from '../TicketUserValue';

export const TicketPropertiesPanel: FC = () => {
  const ticketPageProps = usePageProps<App.Platform.Data.TicketShowPageProps>();
  const {
    can,
    claimExpiresAt,
    currentTriggerVersion,
    leaderboard,
    maintainer,
    reportedTriggerVersion,
    ticket,
  } = ticketPageProps;
  const { t } = useTranslation();
  const { formatDate } = useFormatDate();

  const leaderboardFormatLabels = useLeaderboardFormatLabels();

  const shouldShowViewLogicRow = !reportedTriggerVersion && can.viewAchievementLogic;

  return (
    <div className="rounded-lg bg-embed p-1 light:border light:border-neutral-200 light:bg-white">
      <BaseTable className="overflow-hidden rounded-lg text-2xs">
        <BaseTableBody>
          <PropertyRow t_label={maintainer ? t('Maintainer') : t('Developer')}>
            <span className="flex flex-col items-start gap-1">
              <TicketUserValue user={getTicketResponsibleDeveloper(ticketPageProps)} />
              {ticket.isClaimed ? null : <TicketClaimActions />}
            </span>
          </PropertyRow>

          {ticket.isClaimed ? (
            <PropertyRow t_label={t('Claimed by')}>
              <span className="flex flex-col items-start gap-1">
                <TicketUserValue user={ticket.assignee} />

                {claimExpiresAt ? (
                  <span className="text-neutral-500">
                    {t('Claim expires {{date}}', { date: formatDate(claimExpiresAt, 'll') })}
                  </span>
                ) : null}

                <TicketClaimActions />
              </span>
            </PropertyRow>
          ) : null}

          <EmulatorAndHashRows />

          {/* Older tickets did not record the mode. */}
          {typeof ticket.hardcore === 'boolean' ? (
            <PropertyRow t_label={t('Mode')}>
              {ticket.hardcore ? t('Hardcore') : t('Casual')}
            </PropertyRow>
          ) : null}

          {reportedTriggerVersion ? (
            <>
              <PropertyRow t_label={t('Logic at filing')}>
                <TicketLogicVersionLink
                  achievementId={ticket.ticketableId}
                  version={reportedTriggerVersion}
                />
              </PropertyRow>

              <PropertyRow t_label={t('Current logic')}>
                <TicketLogicVersionLink
                  achievementId={ticket.ticketableId}
                  version={currentTriggerVersion!}
                />
              </PropertyRow>
            </>
          ) : null}

          {shouldShowViewLogicRow ? (
            <PropertyRow t_label={t('Logic')}>
              <a
                href={buildAchievementLogicHref(ticket.ticketableId)}
                target="_blank"
                rel="noreferrer"
              >
                {t('View logic')}
              </a>
            </PropertyRow>
          ) : null}

          {leaderboard ? (
            <>
              <PropertyRow t_label={t('Format')}>
                {leaderboardFormatLabels[leaderboard.format!]}
              </PropertyRow>

              <PropertyRow t_label={t('Rank order')}>
                {leaderboard.rankAsc ? t('Lower is better') : t('Higher is better')}
              </PropertyRow>
            </>
          ) : null}
        </BaseTableBody>
      </BaseTable>
    </div>
  );
};

const EmulatorAndHashRows: FC = () => {
  const { ticket } = usePageProps<App.Platform.Data.TicketShowPageProps>();
  const { t } = useTranslation();

  if (ticket.type === 'manual_unlock') {
    return null;
  }

  const resolvedEmulatorName = ticket.emulator?.name ?? t('Unknown');

  return (
    <>
      <PropertyRow t_label={t('Emulator')}>
        {ticket.emulatorVersion
          ? `${resolvedEmulatorName} ${ticket.emulatorVersion}`
          : resolvedEmulatorName}
      </PropertyRow>

      {ticket.emulatorCore ? (
        <PropertyRow t_label={t('Core')}>{ticket.emulatorCore}</PropertyRow>
      ) : null}

      <PropertyRow t_label={t('Hash')}>
        {ticket.gameHash ? (
          <span className="flex flex-col items-start">
            <BaseTooltip>
              <BaseTooltipTrigger asChild>
                <span>
                  <InertiaLink href={route('game.hashes.index', { game: ticket.game.id })}>
                    {getGameHashDisplayLabel(ticket.gameHash)}
                  </InertiaLink>
                </span>
              </BaseTooltipTrigger>

              <BaseTooltipPortal>
                <BaseTooltipContent>
                  {ticket.gameHash.name ?? ticket.gameHash.md5}
                </BaseTooltipContent>
              </BaseTooltipPortal>
            </BaseTooltip>

            <span className="font-mono text-2xs break-all text-neutral-500">
              {ticket.gameHash.md5}
            </span>
          </span>
        ) : (
          t('Unknown')
        )}
      </PropertyRow>
    </>
  );
};

interface PropertyRowProps {
  children: ReactNode;
  t_label: TranslatedString;
}

const PropertyRow: FC<PropertyRowProps> = ({ children, t_label }) => {
  return (
    <BaseTableRow className="first:rounded-t-lg last:rounded-b-lg">
      <BaseTableHead
        scope="row"
        className="h-auto text-right align-top whitespace-nowrap text-text"
      >
        {t_label}
      </BaseTableHead>

      <BaseTableCell className="wrap-break-word">{children}</BaseTableCell>
    </BaseTableRow>
  );
};
