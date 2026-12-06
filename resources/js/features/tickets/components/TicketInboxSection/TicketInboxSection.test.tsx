import { render, screen } from '@/test';
import { createTicketInboxSection, createTicketListEntry, createUser } from '@/test/factories';
import type { TranslatedString } from '@/types/i18next';

import { TicketInboxSection } from './TicketInboxSection';

function renderSection(
  props: Partial<React.ComponentProps<typeof TicketInboxSection>> = {},
  sectionLimit = 8,
) {
  return render<App.Platform.Data.TicketInboxPageProps>(
    <TicketInboxSection
      counterpartyColumnId="reporter"
      section={createTicketInboxSection()}
      t_heading={'Waiting on you' as TranslatedString}
      {...props}
    />,
    { pageProps: { sectionLimit, sections: [], attentionCount: 0, can: {} } },
  );
}

describe('Component: TicketInboxSection', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = renderSection({
      section: createTicketInboxSection({ count: 1, tickets: [createTicketListEntry()] }),
    });

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('given the section is empty, shows no content', () => {
    // ARRANGE
    renderSection();

    // ASSERT
    expect(screen.queryByRole('heading', { level: 2 })).not.toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.queryByText('0')).not.toBeInTheDocument();
  });

  it('given the section has rows, shows the count and the rows', () => {
    // ARRANGE
    renderSection({
      section: createTicketInboxSection({
        count: 3,
        tickets: [
          createTicketListEntry({ id: 1001, ticketableTitle: 'First Blood' }),
          createTicketListEntry({ id: 1002, ticketableTitle: 'Second Wind' }),
        ],
      }),
    });

    // ASSERT
    expect(screen.getByRole('heading', { level: 2, name: /Waiting on you/ })).toHaveTextContent(
      '3',
    );
    expect(screen.getAllByText('First Blood').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Second Wind').length).toBeGreaterThan(0);
  });

  it('given the user is a developer and a row has signal data attached to it, it shows the signal data', () => {
    // ARRANGE
    render<App.Platform.Data.TicketInboxPageProps>(
      <TicketInboxSection
        counterpartyColumnId="reporter"
        t_heading={'Waiting on you' as TranslatedString}
        section={createTicketInboxSection({
          count: 1,
          tickets: [
            createTicketListEntry({
              id: 1003,
              createdAt: '2026-06-17T12:00:00Z',
              signals: {
                verdict: 'probably-not-defect',
                kinds: ['many-recent-unlocks'],
                unlockCount: 316,
                windowStartedAt: '2026-06-14T12:00:00Z',
                hasRecentLogicChange: true,
                reporterEarnedAt: null,
                reporterRecord: null,
                accuracy: null,
              },
            }),
          ],
        })}
      />,
      {
        pageProps: {
          can: { viewTriageSignals: true },
          sectionLimit: 8,
          sections: [],
          attentionCount: 0,
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('button', { name: 'Probably not a bug' })).toBeVisible();
  });

  it('given the count is above the section hard limit, shows a View all link', () => {
    // ARRANGE
    renderSection({
      section: createTicketInboxSection({ count: 12, tickets: [createTicketListEntry()] }),
      viewAllHref: '/user/Scott/tickets',
    });

    // ASSERT
    expect(screen.getByRole('link', { name: 'View all' })).toHaveAttribute(
      'href',
      '/user/Scott/tickets',
    );
  });

  it('given the count is within the section hard limit, shows no View all link', () => {
    // ARRANGE
    renderSection({
      section: createTicketInboxSection({ count: 2, tickets: [createTicketListEntry()] }),
      viewAllHref: '/user/Scott/tickets',
    });

    // ASSERT
    expect(screen.queryByRole('link', { name: 'View all' })).not.toBeInTheDocument();
  });

  it('given a counterparty column, shows that column', () => {
    // ARRANGE
    renderSection({
      counterpartyColumnId: 'developer',
      section: createTicketInboxSection({ count: 1, tickets: [createTicketListEntry()] }),
    });

    // ASSERT
    const headers = screen.getAllByRole('columnheader').map((header) => header.textContent);
    expect(headers).toEqual(['ID', 'Issue with', 'Developer', 'Created']);
  });

  it('given the resolved by you section, shows the resolved date column', () => {
    // ARRANGE
    renderSection({
      section: createTicketInboxSection({
        kind: 'resolvedByYou',
        count: 1,
        tickets: [createTicketListEntry()],
      }),
    });

    // ASSERT
    expect(screen.getByRole('columnheader', { name: 'Resolved' })).toBeVisible();
  });

  it('given a "gone" developer, does not show a profile link or hover link styling', () => {
    // ARRANGE
    const assignee = createUser({ displayName: 'Banned', isGone: true });

    // ACT
    renderSection({
      counterpartyColumnId: 'developer',
      section: createTicketInboxSection({
        count: 1,
        tickets: [createTicketListEntry({ assignee })],
      }),
    });

    // ASSERT
    expect(screen.getByText('Banned')).not.toHaveClass('group-hover/entity:text-link');
    expect(screen.queryByRole('link', { name: /Banned/ })).not.toBeInTheDocument();
  });

  it('given an active developer, shows a profile link with hover link styling', () => {
    // ARRANGE
    const assignee = createUser({ displayName: 'Active', isGone: false });

    // ACT
    renderSection({
      counterpartyColumnId: 'developer',
      section: createTicketInboxSection({
        count: 1,
        tickets: [createTicketListEntry({ assignee })],
      }),
    });

    // ASSERT
    expect(screen.getByText('Active')).toHaveClass('group-hover/entity:text-link');
    expect(screen.getByRole('link', { name: /Active/ })).toBeVisible();
  });
});
