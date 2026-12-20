import type { ColumnFiltersState } from '@tanstack/react-table';
import type { FC } from 'react';
import { useTranslation } from 'react-i18next';

import { DataTablePaginationControls } from '@/common/components/DataTablePaginationControls';
import { usePageProps } from '@/common/hooks/usePageProps';

import { useTicketListColumnDefinitions } from '../../hooks/useTicketListColumnDefinitions';
import { useTicketListFilterProperties } from '../../hooks/useTicketListFilterProperties';
import { useTicketListTableRoot } from '../../hooks/useTicketListTableRoot';
import { buildTicketListFilterLinkParams } from '../../utils/buildTicketListFilterLinkParams';
import { buildTicketListTargetParams } from '../../utils/buildTicketListTargetParams';
import { getActiveTicketListFilterProperties } from '../../utils/getActiveTicketListFilterProperties';
import { getAreTicketListFiltersNonDefault } from '../../utils/getAreTicketListFiltersNonDefault';
import { getDoesTicketListFilterApplyToStatus } from '../../utils/getDoesTicketListFilterApplyToStatus';
import { getTicketListColumnFiltersForSort } from '../../utils/getTicketListColumnFiltersForSort';
import { getTicketListColumnFiltersForStatus } from '../../utils/getTicketListColumnFiltersForStatus';
import { getTicketListFilterValue } from '../../utils/getTicketListFilterValue';
import { setTicketListColumnFilterValue } from '../../utils/setTicketListColumnFilterValue';
import { TicketListDisplayPanel } from '../TicketListDisplayPanel';
import { TicketListEmptyState } from '../TicketListEmptyState';
import { TicketListFilterChips } from '../TicketListFilterChips';
import { TicketListFilterControl } from '../TicketListFilterControl';
import { TicketListHeading } from '../TicketListHeading';
import { TicketListResetFiltersButton } from '../TicketListResetFiltersButton';
import { TicketListTable } from '../TicketListTable';

export const TicketIndexRoot: FC = () => {
  const {
    achievement,
    availableFilters,
    can,
    defaultSortParam,
    defaultStatusFilter,
    facetCounts,
    grouping,
    groupFields,
    hasStatusFilter,
    game,
    paginatedTickets,
    scope,
    stateCounts,
    user,
  } = usePageProps<App.Platform.Data.TicketListPageProps>();
  const { t } = useTranslation();

  const serverDefaultColumnFilters: ColumnFiltersState = [
    { id: 'status', value: [defaultStatusFilter] },
    ...availableFilters.map((filter) => ({ id: filter.kind, value: [filter.values[0]] })),
  ];

  const { ticketListTableProps } = useTicketListTableRoot({
    serverDefaultColumnFilters,
    facetCounts,
    grouping,
    paginatedTickets,
    scope,
    stateCounts,
    serverDefaultSortParam: defaultSortParam,
    targetParams: buildTicketListTargetParams({ achievement, game, user }),
  });

  const shouldShowGameTitle =
    scope !== 'game' && scope !== 'achievement' && ticketListTableProps.grouping?.field !== 'game';
  const allColumnDefinitions = useTicketListColumnDefinitions(shouldShowGameTitle);

  const shouldShowTicketable = ticketListTableProps.grouping?.field !== 'ticketable';
  const columnDefinitions = shouldShowTicketable
    ? allColumnDefinitions
    : allColumnDefinitions.filter(
        (columnDefinition) => columnDefinition.id !== 'id' && columnDefinition.id !== 'ticketable',
      );

  const statusValue =
    getTicketListFilterValue<App.Platform.Enums.TicketListStatusFilter>(
      ticketListTableProps.columnFilters,
      'status',
    ) ?? defaultStatusFilter;

  const filtersForStatus = availableFilters.filter((filter) =>
    getDoesTicketListFilterApplyToStatus(filter.kind, statusValue),
  );

  const appliedColumnFilters = getTicketListColumnFiltersForStatus(
    ticketListTableProps.columnFilters,
  );

  const filterProperties = useTicketListFilterProperties(
    filtersForStatus,
    ticketListTableProps.stateCounts,
    ticketListTableProps.facetCounts,
    hasStatusFilter,
  );

  const hasFilterChips =
    getActiveTicketListFilterProperties(filterProperties, ticketListTableProps.columnFilters)
      .length > 0;

  const hasNonDefaultFilters = getAreTicketListFiltersNonDefault(
    appliedColumnFilters,
    serverDefaultColumnFilters,
  );

  const visibleTotal = ticketListTableProps.paginatedTickets.total;
  const unfilteredTotal = ticketListTableProps.paginatedTickets.unfilteredTotal;

  const prefetchStatus = (value: string) => {
    ticketListTableProps.prefetchList({
      columnFilters: setTicketListColumnFilterValue(
        ticketListTableProps.columnFilters,
        'status',
        value,
      ),
    });
  };

  return (
    <div
      id="pagination-scroll-target"
      data-testid="ticket-list"
      className="flex scroll-mt-16 flex-col gap-4"
    >
      <TicketListHeading />

      <div className="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        {hasFilterChips ? (
          <div className="flex flex-wrap items-center gap-2 sm:contents">
            <TicketListFilterChips
              onPrefetchStatus={prefetchStatus}
              columnFilters={ticketListTableProps.columnFilters}
              properties={filterProperties}
              setColumnFilters={ticketListTableProps.setColumnFilters}
            />
          </div>
        ) : null}

        <div className="flex flex-wrap items-center gap-2 sm:contents">
          {filterProperties.length ? (
            <TicketListFilterControl
              columnFilters={ticketListTableProps.columnFilters}
              isLabelHidden={hasFilterChips && hasNonDefaultFilters}
              onPrefetchStatus={prefetchStatus}
              properties={filterProperties}
              setColumnFilters={ticketListTableProps.setColumnFilters}
            />
          ) : null}

          {hasNonDefaultFilters ? (
            <TicketListResetFiltersButton
              onPrefetch={() =>
                ticketListTableProps.prefetchList({ columnFilters: serverDefaultColumnFilters })
              }
              serverDefaultColumnFilters={serverDefaultColumnFilters}
              setColumnFilters={ticketListTableProps.setColumnFilters}
            />
          ) : null}

          <div className="ml-auto flex items-center gap-2">
            {visibleTotal > 0 || (unfilteredTotal !== null && unfilteredTotal !== undefined) ? (
              <p className="whitespace-nowrap text-neutral-200 light:text-neutral-900">
                {unfilteredTotal && unfilteredTotal !== visibleTotal
                  ? t('{{visible, number}} of {{total, number}} tickets', {
                      visible: visibleTotal,
                      total: unfilteredTotal,
                      count: unfilteredTotal,
                    })
                  : t('{{val, number}} tickets', { count: visibleTotal, val: visibleTotal })}
              </p>
            ) : null}

            <TicketListDisplayPanel
              columnDefinitions={columnDefinitions}
              columnVisibility={ticketListTableProps.columnVisibility}
              groupField={ticketListTableProps.groupField}
              groupFields={groupFields}
              hasColumnVisibilityOverrides={ticketListTableProps.hasColumnVisibilityOverrides}
              onGroupChange={ticketListTableProps.setGroupField}
              onPrefetchDisplay={({
                groupField = ticketListTableProps.groupField,
                sortParam = ticketListTableProps.sortParam,
              }) =>
                ticketListTableProps.prefetchList({
                  groupField,
                  sortParam,
                  columnFilters: getTicketListColumnFiltersForSort(
                    ticketListTableProps.columnFilters,
                    sortParam,
                  ),
                })
              }
              onResetDisplay={ticketListTableProps.resetDisplay}
              onSortChange={ticketListTableProps.setSortParam}
              onToggleColumn={ticketListTableProps.toggleColumnVisibility}
              serverDefaultSortParam={ticketListTableProps.serverDefaultSortParam}
              sortParam={ticketListTableProps.sortParam}
            />
          </div>
        </div>
      </div>

      <TicketListTable
        shouldShowGameTitle={shouldShowGameTitle}
        shouldShowTicketable={shouldShowTicketable}
        hasAttachmentSlot={!!can.viewAnyAttachments}
        hasVerdictSlot={!!can.viewTriageSignals}
        columnDefinitions={columnDefinitions}
        columnVisibility={ticketListTableProps.columnVisibility}
        isFetching={ticketListTableProps.isFetching}
        paginatedTickets={ticketListTableProps.paginatedTickets}
        grouping={ticketListTableProps.grouping}
        groupLinkFilterParams={buildTicketListFilterLinkParams(
          appliedColumnFilters,
          serverDefaultColumnFilters,
        )}
        emptyStateNode={
          <TicketListEmptyState
            scope={scope}
            unfilteredTotal={unfilteredTotal}
            onPrefetchResetFilters={() =>
              ticketListTableProps.prefetchList({ columnFilters: serverDefaultColumnFilters })
            }
            onResetFilters={
              hasNonDefaultFilters
                ? () => ticketListTableProps.setColumnFilters(serverDefaultColumnFilters)
                : undefined
            }
          />
        }
        paginatorNode={
          <div className="flex items-center justify-center sm:justify-end">
            <DataTablePaginationControls
              currentPage={ticketListTableProps.paginatedTickets.currentPage}
              lastPage={ticketListTableProps.paginatedTickets.lastPage}
              onPageChange={ticketListTableProps.setPageNumber}
              onPrefetchPage={(pageNumber) => ticketListTableProps.prefetchList({ pageNumber })}
            />
          </div>
        }
      />
    </div>
  );
};
