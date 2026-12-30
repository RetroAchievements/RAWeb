import type { VisibilityState } from '@tanstack/react-table';
import userEvent from '@testing-library/user-event';
import { FC } from 'react';
import { route } from 'ziggy-js';

import { fireEvent, render, screen, within } from '@/test';
import {
  createEmulator,
  createGame,
  createGameHash,
  createPaginatedData,
  createSystem,
  createTicketListEntry,
  createUser,
} from '@/test/factories';

import { useTicketListColumnDefinitions } from '../../hooks/useTicketListColumnDefinitions';
import type { TicketListColumnDefinition } from '../../models';
import { TICKET_LIST_COLUMN_IDS } from '../../utils/ticketListColumnIds';
import { TicketListTable } from './TicketListTable';

const allVisible = Object.fromEntries(
  TICKET_LIST_COLUMN_IDS.map((id) => [id, true]),
) as VisibilityState;
const noneVisible = Object.fromEntries(
  TICKET_LIST_COLUMN_IDS.map((id) => [id, false]),
) as VisibilityState;

interface TestHarnessProps {
  columnVisibility?: VisibilityState;
  emptyStateNode?: React.ReactNode;
  hasAttachmentSlot?: boolean;
  hasVerdictSlot?: boolean;
  grouping?: App.Platform.Data.TicketListGrouping | null;
  groupLinkFilterParams?: Record<string, string>;
  isFetching?: boolean;
  lastPage?: number;
  paginatorNode?: React.ReactNode;
  shouldShowGameTitle?: boolean;
  shouldShowTicketable?: boolean;
  tickets?: App.Platform.Data.TicketListEntry[];
}

const TestHarness: FC<TestHarnessProps> = ({
  emptyStateNode,
  grouping,
  groupLinkFilterParams,
  isFetching,
  paginatorNode,
  columnVisibility = { ...noneVisible, id: true, ticketable: true, age: true },
  hasAttachmentSlot = false,
  hasVerdictSlot = false,
  lastPage = 1,
  shouldShowGameTitle = true,
  shouldShowTicketable = true,
  tickets = [createTicketListEntry()],
}) => {
  const columnDefinitions: TicketListColumnDefinition[] =
    useTicketListColumnDefinitions(shouldShowGameTitle);

  const paginatedTickets = createPaginatedData(tickets, {
    lastPage,
    currentPage: 1,
    perPage: 50,
    total: tickets.length,
  });

  return (
    <TicketListTable
      columnDefinitions={columnDefinitions}
      columnVisibility={columnVisibility}
      hasAttachmentSlot={hasAttachmentSlot}
      hasVerdictSlot={hasVerdictSlot}
      emptyStateNode={emptyStateNode}
      grouping={grouping}
      groupLinkFilterParams={groupLinkFilterParams}
      isFetching={isFetching}
      paginatedTickets={paginatedTickets}
      paginatorNode={paginatorNode}
      shouldShowGameTitle={shouldShowGameTitle}
      shouldShowTicketable={shouldShowTicketable}
    />
  );
};

describe('Component: TicketListTable', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render(<TestHarness />);

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('given the list is grouped by game, puts a header with the full group size above each game and correctly links it', () => {
    // ARRANGE
    const zelda = createGame({
      id: 1,
      title: 'Zelda',
      system: createSystem({ nameShort: 'NES' }),
    });
    const metroid = createGame({
      id: 2,
      title: 'Metroid',
      system: createSystem({ nameShort: 'SNES' }),
    });

    render(
      <TestHarness
        grouping={{ field: 'game', counts: { '1': 61, '2': 1 }, isFirstGroupContinued: false }}
        tickets={[
          createTicketListEntry({ id: 11, game: zelda }),
          createTicketListEntry({ id: 12, game: zelda }),
          createTicketListEntry({ id: 13, game: metroid }),
        ]}
      />,
    );

    // ASSERT
    const groupHeaders = screen.getAllByRole('rowheader');
    expect(groupHeaders).toHaveLength(2);
    expect(groupHeaders[0]).toHaveTextContent(/Zelda.*NES.*61 tickets/);
    expect(groupHeaders[1]).toHaveTextContent(/Metroid.*SNES.*1 ticket$/);

    const bodyRows = screen.getAllByRole('row').slice(1);
    expect(
      bodyRows.map((row) => (within(row).queryByRole('rowheader') ? 'group header' : 'ticket')),
    ).toEqual(['group header', 'ticket', 'ticket', 'group header', 'ticket']);
    expect(within(groupHeaders[0]).getByRole('link', { name: 'Zelda' })).toHaveAttribute(
      'href',
      expect.stringContaining('game.tickets,'),
    );
  });

  it('given filter params for the group links, pushes them to the game ticket list', () => {
    // ARRANGE
    render(
      <TestHarness
        grouping={{ field: 'game', counts: { '1': 3 }, isFirstGroupContinued: false }}
        groupLinkFilterParams={{
          'filter[status]': 'all',
          'filter[signal]': 'probably-defect',
        }}
        tickets={[createTicketListEntry({ game: createGame({ id: 1, title: 'Zelda' }) })]}
      />,
    );

    // ASSERT
    expect(route).toHaveBeenCalledWith('game.tickets', {
      game: 1,
      'filter[status]': 'all',
      'filter[signal]': 'probably-defect',
    });
  });

  it('given the list is grouped by achievement or leaderboard, keeps an achievement and a leaderboard with the same ID apart', () => {
    // ARRANGE
    render(
      <TestHarness
        shouldShowGameTitle={false}
        grouping={{
          field: 'ticketable',
          counts: { 'achievement:7': 2, 'leaderboard:7': 2 },
          isFirstGroupContinued: false,
        }}
        tickets={[
          createTicketListEntry({
            ticketableType: 'achievement',
            ticketableId: 7,
            ticketableTitle: 'Boss Rush',
          }),
          createTicketListEntry({
            ticketableType: 'achievement',
            ticketableId: 7,
            ticketableTitle: 'Boss Rush',
          }),
          createTicketListEntry({
            ticketableType: 'leaderboard',
            ticketableId: 7,
            ticketableTitle: 'Fastest Clear',
          }),
          createTicketListEntry({
            ticketableType: 'leaderboard',
            ticketableId: 7,
            ticketableTitle: 'Fastest Clear',
          }),
        ]}
      />,
    );

    // ASSERT
    const groupHeaders = screen.getAllByRole('rowheader');
    expect(groupHeaders).toHaveLength(2);
    expect(groupHeaders[0]).toHaveTextContent(/Boss Rush.*2 tickets/);
    expect(groupHeaders[1]).toHaveTextContent(/Fastest Clear.*2 tickets/);
  });

  it('given the list is grouped by achievement, links each achievement in its header', () => {
    // ARRANGE
    render(
      <TestHarness
        shouldShowGameTitle={false}
        shouldShowTicketable={false}
        columnVisibility={{ ...allVisible, id: false, ticketable: false }}
        grouping={{
          field: 'ticketable',
          counts: { 'achievement:7': 1, 'achievement:8': 2 },
          isFirstGroupContinued: false,
        }}
        tickets={[
          createTicketListEntry({
            id: 11,
            ticketableType: 'achievement',
            ticketableId: 7,
            ticketableTitle: 'All Clear',
          }),
          createTicketListEntry({
            id: 12,
            ticketableType: 'achievement',
            ticketableId: 8,
            ticketableTitle: 'Boss Rush',
          }),
          createTicketListEntry({
            id: 13,
            ticketableType: 'achievement',
            ticketableId: 8,
            ticketableTitle: 'Boss Rush',
          }),
        ]}
      />,
    );

    // ASSERT
    const bodyRows = screen.getAllByRole('row').slice(1);
    expect(
      bodyRows.map((row) => (within(row).queryByRole('rowheader') ? 'group header' : 'ticket')),
    ).toEqual(['group header', 'ticket', 'group header', 'ticket', 'ticket']);

    const groupHeaders = screen.getAllByRole('rowheader');
    expect(groupHeaders[0]).toHaveTextContent(/All Clear.*1 ticket$/);
    expect(groupHeaders[1]).toHaveTextContent(/Boss Rush.*2 tickets/);
    expect(within(groupHeaders[1]).getByRole('link', { name: 'Boss Rush' })).toHaveAttribute(
      'href',
      expect.stringContaining('achievement.show,'),
    );

    expect(bodyRows[3]).not.toHaveTextContent('Boss Rush');
    expect(within(bodyRows[3]).getByRole('cell', { name: 'Ticket #12' })).toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'ID' })).not.toBeInTheDocument();

    const columnHeaderCount = screen.getAllByRole('columnheader').length;
    expect(groupHeaders[0]).toHaveAttribute('aria-colspan', String(columnHeaderCount + 1));
  });

  it('given the first group started on the previous page, says so in that group header only', () => {
    // ARRANGE
    render(
      <TestHarness
        grouping={{
          field: 'ticketable',
          counts: { 'achievement:8': 5, 'achievement:7': 1 },
          isFirstGroupContinued: true,
        }}
        tickets={[
          createTicketListEntry({ ticketableType: 'achievement', ticketableId: 8 }),
          createTicketListEntry({ ticketableType: 'achievement', ticketableId: 7 }),
        ]}
      />,
    );

    // ASSERT
    const groupHeaders = screen.getAllByRole('rowheader');
    expect(groupHeaders[0]).toHaveTextContent(/5 tickets.*continued from previous page/);
    expect(groupHeaders[1]).not.toHaveTextContent(/continued/);
  });

  it('given the list is not grouped, shows no group headers', () => {
    // ARRANGE
    render(
      <TestHarness grouping={null} tickets={[createTicketListEntry(), createTicketListEntry()]} />,
    );

    // ASSERT
    expect(screen.queryByRole('rowheader')).not.toBeInTheDocument();
  });

  it('given the visible columns are id, ticketable, and age, the header has exactly those three labels in order', () => {
    // ARRANGE
    render(
      <TestHarness columnVisibility={{ ...noneVisible, id: true, ticketable: true, age: true }} />,
    );

    // ASSERT
    const headers = screen.getAllByRole('columnheader');
    expect(headers.map((header) => header.textContent)).toEqual(['ID', 'Issue with', 'Created']);
  });

  it('given every column is visible, renders all the headers in registry order', () => {
    // ARRANGE
    render(<TestHarness columnVisibility={allVisible} />);

    // ASSERT
    expect(screen.getAllByRole('columnheader').map((header) => header.textContent)).toEqual([
      'ID',
      'Issue with',
      'Issue type',
      'Mode',
      'Developer',
      'Reporter',
      'Resolved by',
      'Resolution',
      'Emulator',
      'Version',
      'Core',
      'Hash',
      'Created',
      'Resolved',
    ]);
  });

  it('synchronizes horizontal scrolling between the separate header element and row elements', () => {
    // ARRANGE
    render(<TestHarness columnVisibility={allVisible} />);

    const table = screen.getByRole('table');
    const header = screen.getAllByRole('columnheader')[0].parentElement!;
    const headerViewport = header.parentElement!;
    const row = within(table).getAllByRole('row')[1];
    const bodyViewport = row.parentElement!;

    // ASSERT
    fireEvent.scroll(bodyViewport, { target: { scrollLeft: 200 } });
    expect(headerViewport.scrollLeft).toBe(200);
    fireEvent.scroll(headerViewport, { target: { scrollLeft: 100 } });
    expect(bodyViewport.scrollLeft).toBe(100);
  });

  it('given created and resolved dates, shows their separate values and the exact date on hover in a tooltip', async () => {
    // ARRANGE
    vi.setSystemTime(new Date('2026-09-10T12:00:00Z'));
    const ticket = createTicketListEntry({
      id: 501,
      state: 'resolved',
      createdAt: '2026-09-05T12:00:00Z',
      resolvedAt: '2026-09-08T12:00:00Z',
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{ ...noneVisible, age: true, resolvedAt: true }}
      />,
    );

    // ASSERT
    const cells = within(screen.getByRole('row', { name: /Ticket #501/ })).getAllByRole('cell');
    expect(cells.at(-2)).toHaveTextContent('5d ago');
    expect(cells.at(-1)).toHaveTextContent('2d ago');

    await userEvent.hover(screen.getByText('2d ago'));
    expect(await screen.findByRole('tooltip')).toHaveTextContent('Sep 8, 2026 12:00 PM');
  });

  it('given no resolved date, shows a dash as the column value', () => {
    // ARRANGE
    render(
      <TestHarness
        tickets={[createTicketListEntry({ resolvedAt: null })]}
        columnVisibility={{ ...noneVisible, resolvedAt: true }}
      />,
    );

    // ASSERT
    expect(screen.getByText('-')).toBeVisible();
  });

  it('given zero rows, shows the empty state copy and no table', () => {
    // ARRANGE
    render(<TestHarness tickets={[]} />);

    // ASSERT
    expect(screen.getByText('No tickets match these filters.')).toBeVisible();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('given zero rows and a custom empty state node, renders that node instead', () => {
    // ARRANGE
    render(<TestHarness tickets={[]} emptyStateNode={<p>Nothing to resolve.</p>} />);

    // ASSERT
    expect(screen.getByText('Nothing to resolve.')).toBeVisible();
    expect(screen.queryByText('No tickets match these filters.')).not.toBeInTheDocument();
  });

  it('given a row, both the row and the id link to the ticket', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ id: 512, ticketableTitle: 'Beat the first boss' });

    render(<TestHarness tickets={[ticket]} />);

    // ASSERT
    const rowLinkEl = screen.getByRole('link', { name: 'Ticket #512' });
    expect(rowLinkEl).toHaveAttribute('href', expect.stringContaining('ticket.show'));

    const idLinkEl = screen.getByRole('link', { name: '512' });
    expect(idLinkEl).toHaveAttribute('href', expect.stringContaining('ticket.show'));
    expect(route).toHaveBeenCalledWith('ticket.show', { ticket: 512 });

    const ticketLinks = screen
      .getAllByRole('link')
      .filter((linkEl) => linkEl.getAttribute('href')?.includes('ticket.show'));
    expect(ticketLinks).toHaveLength(2);
  });

  it('given an achievement ticket, links only the badge to the achievement page', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      ticketableType: 'achievement',
      ticketableId: 777,
      ticketableTitle: 'Ring Collector',
      ticketableBadgeUrl: 'https://example.com/badge.png',
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{ ...noneVisible, id: true, ticketable: true }}
      />,
    );

    // ASSERT
    const linkEl = screen.getByRole('link', { name: 'Ring Collector' });
    expect(linkEl).toHaveAttribute('href', expect.stringContaining('achievement.show'));
    expect(linkEl).toHaveAttribute(
      'x-data',
      expect.stringContaining("dynamicType: 'achievement', dynamicId: '777'"),
    );
    expect(within(linkEl).getByRole('presentation')).toHaveAttribute(
      'src',
      'https://example.com/badge.png',
    );
    expect(route).toHaveBeenCalledWith('achievement.show', { achievement: 777 });

    for (const titleEl of screen.getAllByText('Ring Collector')) {
      expect(titleEl.closest('a')).toBeNull();
    }
  });

  it('given a leaderboard ticket, links only its icon to the leaderboard page', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      ticketableType: 'leaderboard',
      ticketableId: 88,
      ticketableTitle: 'Fastest lap',
      ticketableBadgeUrl: null,
    });

    render(<TestHarness tickets={[ticket]} />);

    // ASSERT
    expect(screen.getByRole('link', { name: 'Fastest lap' })).toHaveAttribute(
      'href',
      expect.stringContaining('leaderboard.show'),
    );
    expect(route).toHaveBeenCalledWith('leaderboard.show', { leaderboard: 88 });
    expect(screen.queryByRole('img', { name: 'Fastest lap' })).not.toBeInTheDocument();
    for (const titleEl of screen.getAllByText('Fastest lap')) {
      expect(titleEl.closest('a')).toBeNull();
    }
  });

  it('given a reporter and a developer, both user cells link to the user page', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      ticketableTitle: 'Ring Collector',
      assignee: createUser({ displayName: 'Dev' }),
      reporter: createUser({ displayName: 'Scott' }),
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{
          ...noneVisible,
          id: true,
          ticketable: true,
          developer: true,
          reporter: true,
        }}
      />,
    );

    // ASSERT
    expect(screen.getByRole('link', { name: /scott/i })).toHaveAttribute(
      'href',
      expect.stringContaining('user.show'),
    );
    expect(screen.getByRole('link', { name: /dev/i })).toBeVisible();
    expect(route).toHaveBeenCalledWith('user.show', ['Scott']);
    expect(route).toHaveBeenCalledWith('user.show', ['Dev']);
  });

  it('given a null reporter and a null assignee, falls back to the deleted user text with no links', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 640,
      assignee: null,
      reporter: null,
      ticketableTitle: 'Some achievement',
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{
          ...noneVisible,
          id: true,
          ticketable: true,
          developer: true,
          reporter: true,
        }}
      />,
    );

    // ASSERT
    expect(screen.getAllByText('Deleted user')).toHaveLength(2);
    expect(screen.getAllByRole('link')).toHaveLength(3);
    expect(screen.getByRole('link', { name: 'Ticket #640' })).toBeVisible();
    expect(screen.getByRole('link', { name: '640' })).toBeVisible();
    expect(route).not.toHaveBeenCalledWith('user.show', expect.anything());
  });

  it('given a claimed ticket, the developer column marks the assignee', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      assignee: createUser({ displayName: 'Batman' }),
      isClaimed: true,
    });

    render(
      <TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, developer: true }} />,
    );

    // ASSERT
    expect(screen.getByRole('link', { name: /batman/i })).toBeVisible();
    expect(screen.getByText('Claimed')).toBeVisible();
  });

  it('given a ticket still with its maintainer, the assignee stays unmarked', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      assignee: createUser({ displayName: 'Maintainer' }),
      isClaimed: false,
    });

    render(
      <TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, developer: true }} />,
    );

    // ASSERT
    expect(screen.queryByText('Claimed')).not.toBeInTheDocument();
  });

  it('leaves an unassigned resolver empty but labels a deleted resolver', () => {
    // ARRANGE
    const unresolvedTicket = createTicketListEntry({ id: 640, state: 'open', resolver: null });
    const resolvedTicket = createTicketListEntry({ id: 641, state: 'resolved', resolver: null });

    render(
      <TestHarness
        tickets={[unresolvedTicket, resolvedTicket]}
        columnVisibility={{ ...noneVisible, resolver: true }}
      />,
    );

    // ASSERT
    const unresolvedRow = screen.getByRole('row', { name: /Ticket #640/ });
    expect(within(unresolvedRow).getAllByRole('cell').at(-1)).toBeEmptyDOMElement();
    expect(screen.getAllByText('Deleted user')).toHaveLength(1);
  });

  it('given the resolution column is visible, shows the label on a closed ticket and does not show a label on an open ticket', () => {
    // ARRANGE
    const openTicket = createTicketListEntry({ id: 640, state: 'open', resolution: null });
    const closedTicket = createTicketListEntry({
      id: 641,
      state: 'closed',
      resolution: 'unable_to_reproduce',
    });

    render(
      <TestHarness
        tickets={[openTicket, closedTicket]}
        columnVisibility={{ ...noneVisible, resolution: true }}
      />,
    );

    // ASSERT
    const openRow = screen.getByRole('row', { name: /Ticket #640/ });
    expect(within(openRow).getAllByRole('cell').at(-1)).toHaveTextContent(/^$/);

    const closedRow = screen.getByRole('row', { name: /Ticket #641/ });
    expect(within(closedRow).getByText('Unable to reproduce')).toBeVisible();
  });

  it('given a game, shows its title beneath the issue title as plain text', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      game: createGame({
        id: 1234,
        title: 'Sonic the Hedgehog',
        badgeUrl: 'https://example.com/game.png',
        system: createSystem({ name: 'Mega Drive', nameShort: 'MD' }),
      }),
      ticketableBadgeUrl: null,
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{ ...noneVisible, id: true, ticketable: true }}
      />,
    );

    // ASSERT
    expect(screen.getAllByText('Sonic the Hedgehog')[0]).toBeVisible();
    expect(screen.queryByRole('link', { name: /sonic the hedgehog/i })).not.toBeInTheDocument();
    expect(route).not.toHaveBeenCalledWith('game.show', expect.anything());
  });

  it('given the id column is hidden, the state glyph leads the row and a ticket label stands in for the ID', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ id: 6230, state: 'open' });

    render(<TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, age: true }} />);

    // ASSERT
    expect(screen.getAllByRole('columnheader').map((el) => el.textContent)).toEqual([
      'Ticket',
      'Created',
    ]);
    expect(screen.getByRole('cell', { name: 'Ticket #6230' })).toBeInTheDocument();
    expect(screen.getAllByRole('img', { name: 'Open' })).toHaveLength(2);
  });

  it('given a new page is being fetched, marks the table busy and dims it', () => {
    // ARRANGE
    render(<TestHarness isFetching={true} />);

    // ASSERT
    expect(screen.getByRole('table')).toHaveAttribute('aria-busy', 'true');
    expect(screen.getByRole('table')).toHaveClass('opacity-50');
  });

  it('given more than one page exists, renders the given paginator element', () => {
    // ARRANGE
    const { rerender } = render(
      <TestHarness lastPage={5} paginatorNode={<div data-testid="paginator" />} />,
    );

    // ASSERT
    expect(screen.getByTestId('paginator')).toBeVisible();

    // it should be hidden for a single page
    rerender(<TestHarness lastPage={1} paginatorNode={<div data-testid="paginator" />} />);
    expect(screen.queryByTestId('paginator')).not.toBeInTheDocument();
  });

  it('given a list with different games, the mobile row shows the formatted game title', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 12345,
      ticketableTitle: 'That Was Easy',
      game: createGame({ title: 'Sonic the Hedgehog' }),
    });

    render(
      <TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, ticketable: true }} />,
    );

    // ASSERT
    const mobileCell = within(screen.getByRole('row', { name: /Ticket #12345/ })).getAllByRole(
      'cell',
    )[0];
    expect(within(mobileCell).getByText('That Was Easy')).toBeVisible();
    expect(within(mobileCell).getByText('Sonic the Hedgehog')).toBeVisible();
  });

  it('given a game-scoped list, omits the game title on desktop and mobile', () => {
    // ARRANGE
    render(
      <TestHarness
        shouldShowGameTitle={false}
        tickets={[createTicketListEntry({ game: createGame({ title: 'Sonic the Hedgehog' }) })]}
      />,
    );

    // ASSERT
    expect(screen.queryByText('Sonic the Hedgehog')).not.toBeInTheDocument();
  });

  it('given a ticket whose reporter was deleted, the mobile row omits the avatar', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      ticketableType: 'achievement',
      ticketableBadgeUrl: null,
      reporter: null,
    });

    render(<TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, id: true }} />);

    // ASSERT
    expect(screen.queryByRole('presentation')).not.toBeInTheDocument();
  });

  it('given the type column is visible, shows the translated issue type', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ type: 'submitted_wrong_value' });

    render(<TestHarness tickets={[ticket]} columnVisibility={{ ...noneVisible, type: true }} />);

    // ASSERT
    expect(screen.getByText('Submitted wrong value')).toBeVisible();
  });

  it('given the mode column is visible, shows the mode, and shows nothing when the mode is unknown', () => {
    // ARRANGE
    const hardcoreTicket = createTicketListEntry({ hardcore: true });
    const casualTicket = createTicketListEntry({ hardcore: false });
    const unknownTicket = createTicketListEntry({ id: 7303, hardcore: null });

    render(
      <TestHarness
        tickets={[hardcoreTicket, casualTicket, unknownTicket]}
        columnVisibility={{ ...noneVisible, mode: true }}
      />,
    );

    // ASSERT
    expect(screen.getByText('Hardcore')).toBeVisible();
    expect(screen.getByText('Casual')).toBeVisible();
    expect(
      within(screen.getByRole('row', { name: /Ticket #7303/ })).queryByText(/Hardcore|Casual/),
    ).not.toBeInTheDocument();
  });

  it('given the emulator columns are visible, shows the emulator, version, and core', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      emulator: createEmulator({ name: 'Bizhawk' }),
      emulatorVersion: '2.9.1',
      emulatorCore: 'mGBA',
    });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{ ...noneVisible, emulator: true, version: true, core: true }}
      />,
    );

    // ASSERT
    expect(screen.getByText('Bizhawk')).toBeVisible();
    expect(screen.getByText('2.9.1')).toBeVisible();
    expect(screen.getByText('mGBA')).toBeVisible();
  });

  it('given the hash column is visible, shows the hash name tags and falls back to a short md5', async () => {
    // ARRANGE
    const namedTicket = createTicketListEntry({
      gameHash: createGameHash({
        name: 'Sonic The Hedgehog (USA, Europe).md',
        md5: 'aaaaaaaabbbbbbbbccccccccdddddddd',
      }),
    });
    const unnamedTicket = createTicketListEntry({
      gameHash: createGameHash({ name: null, md5: 'bbbbbbbbccccccccddddddddeeeeeeee' }),
    });

    render(
      <TestHarness
        tickets={[namedTicket, unnamedTicket]}
        columnVisibility={{ ...noneVisible, hash: true }}
      />,
    );

    // ASSERT
    expect(screen.getByText('(USA, Europe)')).toBeVisible();
    expect(screen.getByText('bbbbbbbb')).toBeVisible();

    // ... the full name and md5 are available in a tooltip ...
    await userEvent.hover(screen.getByText('(USA, Europe)'));
    expect((await screen.findAllByText('Sonic The Hedgehog (USA, Europe).md'))[0]).toBeVisible();
  });

  it('given the ticket has no emulator or hash, those cells stay empty', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ id: 7404, emulator: null, gameHash: null });

    render(
      <TestHarness
        tickets={[ticket]}
        columnVisibility={{ ...noneVisible, id: true, emulator: true, hash: true }}
      />,
    );

    // ASSERT
    const row = screen.getByRole('row', { name: /Ticket #7404/ });
    const [emulatorCell, hashCell] = within(row).getAllByRole('cell').slice(-2);
    expect(emulatorCell.textContent).toEqual('');
    expect(hashCell.textContent).toEqual('');
  });

  it('given a verdict slot and a probably-not-a-bug row, shows the verdict with the evidence', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 8101,
      createdAt: '2026-06-17T12:00:00Z',
      signals: {
        verdict: 'probably-not-defect',
        kinds: ['many-recent-unlocks'],
        unlockCount: 316,
        windowStartedAt: '2026-03-19T12:00:00Z',
        hasRecentLogicChange: false,
        reporterEarnedAt: null,
        reporterRecord: null,
        accuracy: { ticketCount: 4000, correctCount: 3480 },
      },
    });

    render(<TestHarness tickets={[ticket]} hasVerdictSlot={true} />);

    // ASSERT
    const verdictButton = screen.getByRole('button', { name: 'Probably not a bug' });
    expect(verdictButton).toBeVisible();
    expect(verdictButton).toHaveAccessibleDescription(
      '316 players unlocked this achievement in the 90 days before the report. 87% of past tickets with this verdict were closed without a logic change.',
    );
  });

  it('given a verdict slot and a probably-a-real-bug row without stored accuracy, falls back to the estimated accuracy alongside the evidence', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 8102,
      createdAt: '2026-06-17T12:00:00Z',
      signals: {
        verdict: 'probably-defect',
        kinds: ['no-recent-unlocks'],
        unlockCount: 0,
        windowStartedAt: '2026-06-14T12:00:00Z',
        hasRecentLogicChange: true,
        reporterEarnedAt: null,
        reporterRecord: null,
        accuracy: null,
      },
    });

    render(<TestHarness tickets={[ticket]} hasVerdictSlot={true} />);

    // ASSERT
    expect(screen.getByRole('button', { name: 'Probably a real bug' })).toHaveAccessibleDescription(
      'No players unlocked this achievement since its logic was last updated, 3 days before the report. Nearly 4 in 5 tickets with this verdict receive a logic change.',
    );
  });

  it('given a verdict slot and a not-a-bug row where the reporter later earned it on the same logic, lists both reasons', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 8103,
      createdAt: '2026-06-17T12:00:00Z',
      signals: {
        verdict: 'probably-not-defect',
        kinds: ['many-recent-unlocks', 'earned-with-same-logic'],
        unlockCount: 316,
        windowStartedAt: '2026-03-19T12:00:00Z',
        hasRecentLogicChange: false,
        reporterEarnedAt: '2026-06-23T12:00:00Z',
        reporterRecord: null,
        accuracy: null,
      },
    });

    render(<TestHarness tickets={[ticket]} hasVerdictSlot={true} />);

    // ASSERT
    expect(screen.getByRole('button', { name: 'Probably not a bug' })).toHaveAccessibleDescription(
      '316 players unlocked this achievement in the 90 days before the report. The reporter unlocked this achievement 6 days after the report, with the same logic they reported. Nearly 9 in 10 past tickets with this verdict were closed without a logic change.',
    );
  });

  it('given a verdict slot and a row where the reporter earned it after a logic change, notes it was probably fixed already', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 8107,
      createdAt: '2026-06-17T12:00:00Z',
      signals: {
        verdict: 'probably-defect',
        kinds: ['earned-after-logic-change'],
        unlockCount: 23,
        windowStartedAt: '2026-03-19T12:00:00Z',
        hasRecentLogicChange: false,
        reporterEarnedAt: '2026-06-23T12:00:00Z',
        reporterRecord: null,
        accuracy: { ticketCount: 1950, correctCount: 1600 },
      },
    });

    render(<TestHarness tickets={[ticket]} hasVerdictSlot={true} />);

    // ASSERT
    expect(screen.getByRole('button', { name: 'Probably a real bug' })).toHaveAccessibleDescription(
      'The reporter unlocked this achievement 6 days after the report, after its logic changed. This was probably fixed already. 82% of tickets with this verdict receive a logic change.',
    );
  });

  it('given a row without signals, renders no verdict', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ id: 8106 });

    render(<TestHarness tickets={[ticket]} hasVerdictSlot={true} />);

    // ASSERT
    expect(screen.queryByRole('button', { name: /probably/i })).not.toBeInTheDocument();
  });

  it('given an attachment slot and a row with attachments, shows a paperclip with the count for each attachment kind', () => {
    // ARRANGE
    const ticket = createTicketListEntry({
      id: 8107,
      attachmentKinds: ['archive', 'save_state', 'battery_save', 'save_state'],
    });

    render(<TestHarness tickets={[ticket]} hasAttachmentSlot={true} />);

    // ASSERT
    expect(
      screen.getAllByRole('img', {
        name: 'Attached: 2 save states, 1 battery save, 1 archive',
      })[0],
    ).toBeVisible();
  });

  it('given no attachment slot, does not show a paperclip even when the row has attachments', () => {
    // ARRANGE
    const ticket = createTicketListEntry({ id: 8108, attachmentKinds: ['save_state'] });

    render(<TestHarness tickets={[ticket]} hasAttachmentSlot={false} />);

    // ASSERT
    expect(screen.queryByRole('img', { name: /attached/i })).not.toBeInTheDocument();
  });

  it('given an attachment slot, shows a paperclip only on rows with attachments', () => {
    // ARRANGE
    const ticketWithFiles = createTicketListEntry({ id: 8109, attachmentKinds: ['battery_save'] });
    const ticketWithoutFiles = createTicketListEntry({ id: 8110 });

    render(
      <TestHarness tickets={[ticketWithFiles, ticketWithoutFiles]} hasAttachmentSlot={true} />,
    );

    // ASSERT
    const paperclips = screen.getAllByRole('img', { name: /attached/i });
    expect(paperclips).toHaveLength(2);
    for (const paperclip of paperclips) {
      expect(paperclip).toHaveAccessibleName('Attached: 1 battery save');
    }
  });
});
