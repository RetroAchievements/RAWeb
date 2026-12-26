import { render, screen } from '@/test';
import {
  createAchievement,
  createGame,
  createLeaderboard,
  createTicketListEntry,
  createUser,
} from '@/test/factories';

import { TicketShowRoot } from './TicketShowRoot';

describe('Component: TicketShowRoot', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketShowRoot />, {
      pageProps: {
        allowedTicketActions: [],
        can: {},
        comments: [],
        changelog: [],
        attachments: [],
        relatedTickets: [],
        achievement: createAchievement(),
        ticket: createTicketListEntry({ state: 'open', ticketableType: 'achievement' }),
      },
    });

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('given an achievement ticket, displays breadcrumbs, the achievement header, the facts list, and the comments', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketShowRoot />, {
      pageProps: {
        allowedTicketActions: [],
        can: {},
        comments: [],
        changelog: [],
        attachments: [],
        relatedTickets: [],
        siblingResolvedTicketCount: 0,
        siblingUnresolvedTicketCount: 3,
        achievement: createAchievement({ title: 'Crate Crusher', points: 15 }),
        ticket: createTicketListEntry({
          id: 888,
          state: 'open',
          ticketableType: 'achievement',
          ticketableTitle: 'Crate Crusher',
          game: createGame({ title: 'Crash Bandicoot' }),
          reporter: createUser({ displayName: 'PixelHero' }),
        }),
      },
    });

    // ASSERT
    expect(screen.getByText('Ticket #888')).toBeVisible();
    expect(screen.getByRole('heading', { level: 1, name: 'Crate Crusher (15)' })).toBeVisible();
    expect(screen.getByRole('link', { name: '3 other open tickets' })).toBeVisible();
    expect(screen.getByRole('heading', { level: 2, name: 'Comments' })).toBeVisible();
  });

  it('given an unlock request, displays the unlock request label and body without the facts list', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketShowRoot />, {
      pageProps: {
        allowedTicketActions: [],
        can: {},
        comments: [],
        changelog: [],
        attachments: [],
        relatedTickets: [],
        siblingResolvedTicketCount: 0,
        siblingUnresolvedTicketCount: 3,
        achievement: createAchievement(),
        reportBody: 'Here is my video.',
        ticket: createTicketListEntry({
          kind: 'unlock_request',
          state: 'open',
          type: undefined,
          ticketableType: 'achievement',
        }),
      },
    });

    // ASSERT
    expect(screen.getByText('Manual unlock request')).toBeVisible();
    expect(screen.getByText('Here is my video.')).toBeVisible();
    expect(screen.queryByRole('link', { name: '3 other open tickets' })).not.toBeInTheDocument();
  });

  it('given a leaderboard ticket, displays the leaderboard header', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketShowRoot />, {
      pageProps: {
        allowedTicketActions: [],
        can: {},
        comments: [],
        changelog: [],
        attachments: [],
        relatedTickets: [],
        leaderboard: createLeaderboard({ format: 'SCORE', rankAsc: true }),
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'leaderboard',
          ticketableTitle: 'Grand Prix Record',
        }),
      },
    });

    // ASSERT
    expect(screen.getByRole('heading', { level: 1, name: 'Grand Prix Record' })).toBeVisible();
  });
});
