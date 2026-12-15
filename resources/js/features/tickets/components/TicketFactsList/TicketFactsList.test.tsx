import userEvent from '@testing-library/user-event';

import { render, screen } from '@/test';
import { createLeaderboardEntry, createTicketListEntry, createUser } from '@/test/factories';

import { TicketFactsList } from './TicketFactsList';

describe('Component: TicketFactsList', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({ state: 'open', ticketableType: 'achievement' }),
      },
    });

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('given the game has no other open tickets, does not render the game tickets row', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        isViewerReporter: true,
        siblingResolvedTicketCount: 69,
        siblingUnresolvedTicketCount: 0,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          resolvedAt: null,
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(screen.queryAllByRole('listitem')).toHaveLength(0);
    expect(screen.queryByText(/this game has/i)).not.toBeInTheDocument();
  });

  it('given the game has other open tickets, renders the game tickets row', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        isViewerReporter: true,
        siblingResolvedTicketCount: 69,
        siblingUnresolvedTicketCount: 19,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          resolvedAt: null,
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(screen.getByRole('listitem')).toHaveTextContent(
      'This game has 19 other open tickets. It has 69 other resolved tickets.',
    );
  });

  it('given a request ticket and a viewer who is not the reporter, names who the developer is waiting on', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        isViewerReporter: false,
        ticket: createTicketListEntry({
          state: 'request',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent('Waiting for Reporter to reply.');
    expect(container).not.toHaveTextContent('We need more information from you.');
  });

  it('given a request ticket and a viewer who is the reporter, asks for more information', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        isViewerReporter: true,
        ticket: createTicketListEntry({
          state: 'request',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      'We need more information from you. Reply in the comments below.',
    );
    expect(container).not.toHaveTextContent('Waiting for');
  });

  it.each([true, false])(
    'given a request ticket with a close date, and a viewer who is the reporter (%s), states when the ticket will close',
    (isViewerReporter) => {
      // ARRANGE
      const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
        pageProps: {
          can: {},
          relatedTickets: [],
          isViewerReporter,
          autoCloseAt: '2026-11-19T12:00:00Z',
          ticket: createTicketListEntry({
            state: 'request',
            ticketableType: 'achievement',
            reporter: createUser({ displayName: 'Reporter' }),
          }),
        },
      });

      // ASSERT
      expect(container).toHaveTextContent(
        'If there is no reply by Nov 19, 2026, we will close this ticket.',
      );
    },
  );

  it('given a quarantined ticket, shows an explanation', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'quarantined',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      'We did not send this quarantined ticket to the author because we do not fully support this emulator or core.',
    );
  });

  it('given a finished ticket, shows the outcome', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        isViewerReporter: false,
        ticket: createTicketListEntry({
          state: 'closed',
          resolution: 'wrong_rom',
          ticketableType: 'achievement',
          createdAt: '2024-05-01T12:00:00Z',
          resolvedAt: '2024-05-03T12:00:00Z',
          resolver: createUser({ displayName: 'Scott' }),
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      'Scott closed this ticket 2 days after the report because the reporter used the wrong ROM.',
    );
  });

  it.each([
    ['achievement', 'If the achievement still does not work for you, you can open a new ticket.'],
    ['leaderboard', 'If the leaderboard still does not work for you, you can open a new ticket.'],
  ] as const)(
    'given a resolved %s ticket and a viewer who is the reporter, says they can still open a new ticket',
    (ticketableType, expectedSentence) => {
      // ARRANGE
      const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
        pageProps: {
          can: {},
          relatedTickets: [],
          isViewerReporter: true,
          ticket: createTicketListEntry({
            state: 'resolved',
            ticketableType,
            resolvedAt: '2024-05-03T12:00:00Z',
            resolver: createUser({ displayName: 'Scott' }),
            reporter: createUser({ displayName: 'Reporter' }),
          }),
        },
      });

      // ASSERT
      expect(container).toHaveTextContent(expectedSentence);
    },
  );

  it.each([
    ['resolved', false],
    ['closed', true],
  ] as const)(
    'given a %s ticket and isViewerReporter %s, does not show the new ticket note',
    (state, isViewerReporter) => {
      // ARRANGE
      const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
        pageProps: {
          can: {},
          relatedTickets: [],
          isViewerReporter,
          ticket: createTicketListEntry({
            state,
            ticketableType: 'achievement',
            resolvedAt: '2024-05-03T12:00:00Z',
            resolver: createUser({ displayName: 'Scott' }),
            reporter: createUser({ displayName: 'Reporter' }),
          }),
        },
      });

      // ASSERT
      expect(container).not.toHaveTextContent('you can open a new ticket');
    },
  );

  it('given a reporter unlock, shows the reporter unlock row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        reporterUnlock: {
          unlockedAt: '2024-05-03T12:00:00Z',
          isHardcore: false,
          unlocker: null,
        },
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
          createdAt: '2024-05-01T12:00:00Z',
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      'Reporter unlocked this achievement in casual mode 2 days after the report.',
    );
  });

  it('given reporter history access and no unlock, renders the no unlock row', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        hasReporterHistoryAccess: true,
        relatedTickets: [],
        reporterUnlock: null,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Curator' }),
        }),
      },
    });

    // ASSERT
    expect(screen.getByText(/has not unlocked this achievement/i)).toBeVisible();
  });

  it('given no reporter history access, omits the no unlock row', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        hasReporterHistoryAccess: false,
        relatedTickets: [],
        reporterUnlock: null,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Wayfarer' }),
        }),
      },
    });

    // ASSERT
    expect(screen.queryByText(/has not unlocked this achievement/i)).not.toBeInTheDocument();
  });

  it('given a leaderboard ticket, omits the no unlock row', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        hasReporterHistoryAccess: true,
        relatedTickets: [],
        reporterUnlock: null,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'leaderboard',
          reporter: createUser({ displayName: 'Mason' }),
        }),
      },
    });

    // ASSERT
    expect(screen.queryByText(/has not unlocked this achievement/i)).not.toBeInTheDocument();
  });

  it('given an unlock count of zero, still shows the unlock count row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        unlocksSinceReported: 0,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
          createdAt: '2024-05-01T12:00:00Z',
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent('No one has unlocked this achievement in the');
  });

  it('given a recent other hash unlock count, says how many recent unlocks there were and that none were on the reporter hash', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        recentOtherHashUnlockCount: 51,
        ticket: createTicketListEntry({ state: 'open', ticketableType: 'achievement' }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      "None of the last 51 unlocks before the report were on the reporter's hash.",
    );
  });

  it('given an open ticket whose logic changed, shows the logic changed row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        reportedTriggerVersion: 3,
        currentTriggerVersion: 5,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent('The logic changed from v3 to v5 after the report.');
  });

  it.each([
    ['resolved', 3, 5],
    ['open', 3, 3],
  ] as const)(
    'given a %s ticket with logic v%s and v%s, does not show the logic changed row',
    (state, reportedTriggerVersion, currentTriggerVersion) => {
      // ARRANGE
      const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
        pageProps: {
          can: {},
          relatedTickets: [],
          reportedTriggerVersion,
          currentTriggerVersion,
          ticket: createTicketListEntry({
            state,
            ticketableType: 'achievement',
            resolvedAt: '2024-05-03T12:00:00Z',
            resolver: createUser({ displayName: 'Scott' }),
            reporter: createUser({ displayName: 'Reporter' }),
          }),
        },
      });

      // ASSERT
      expect(container).not.toHaveTextContent('The logic changed');
    },
  );

  it('given a leaderboard ticket with a reporter entry, shows the leaderboard entry row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        leaderboardEntryCount: 20,
        reporterLeaderboardEntry: createLeaderboardEntry({ rank: 2, formattedScore: '1:13.01' }),
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'leaderboard',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent(
      'Reporter has an entry on this leaderboard: #2 of 20, 1:13.01.',
    );
  });

  it('given a leaderboard ticket without a reporter entry, shows the no entry row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'leaderboard',
          reporter: createUser({ displayName: 'Reporter' }),
        }),
      },
    });

    // ASSERT
    expect(container).toHaveTextContent('Reporter has no entry yet on this leaderboard.');
  });

  it('given a leaderboard ticket with a deleted reporter, does not show the leaderboard entry row', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'leaderboard',
          reporter: null,
        }),
      },
    });

    // ASSERT
    expect(container).not.toHaveTextContent('on this leaderboard');
  });

  it('given a ticket with signals, shows the verdict and reveals the verdict reasoning on click', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          createdAt: '2026-06-17T12:00:00Z',
          signals: {
            verdict: 'probably-defect',
            kinds: ['earned-after-logic-change', 'no-recent-unlocks'],
            unlockCount: 0,
            windowStartedAt: '2026-06-14T12:00:00Z',
            hasRecentLogicChange: true,
            reporterEarnedAt: '2026-06-23T12:00:00Z',
            reporterRecord: null,
            accuracy: { ticketCount: 1950, correctCount: 1600 },
          },
        }),
      },
    });

    const verdictToggle = screen.getByRole('button', { name: /probably a real bug/i });
    expect(verdictToggle).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByText(/82% of tickets/i)).not.toBeInTheDocument();

    // ACT
    await userEvent.click(verdictToggle);

    // ASSERT
    expect(verdictToggle).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getAllByRole('listitem')[0]).toHaveTextContent(
      'Probably a real bugThe reporter unlocked this achievement 6 days after the report, after its logic changed. This was probably fixed already.No players unlocked this achievement since its logic was last updated, 3 days before the report.82% of tickets with this verdict receive a logic change.',
    );
  });

  it('given signals with no stored accuracy, falls back to the estimated accuracy', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          createdAt: '2026-06-17T12:00:00Z',
          signals: {
            verdict: 'probably-not-defect',
            kinds: ['many-recent-unlocks'],
            unlockCount: 316,
            windowStartedAt: '2026-03-19T12:00:00Z',
            hasRecentLogicChange: false,
            reporterEarnedAt: null,
            reporterRecord: null,
            accuracy: null,
          },
        }),
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /probably not a bug/i }));

    // ASSERT
    expect(screen.getAllByRole('listitem')[0]).toHaveTextContent(
      'Probably not a bug316 players unlocked this achievement in the 90 days before the report.Nearly 9 in 10 past tickets with this verdict were closed without a logic change.',
    );
  });

  it('given a reporter ticket record signal, shows the record in the verdict reasons', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          createdAt: '2026-06-17T12:00:00Z',
          signals: {
            verdict: 'probably-not-defect',
            kinds: ['many-recent-unlocks', 'reporter-ticket-record'],
            unlockCount: 316,
            windowStartedAt: '2026-03-19T12:00:00Z',
            hasRecentLogicChange: false,
            reporterEarnedAt: null,
            reporterRecord: { finishedCount: 12, fixedCount: 1 },
            accuracy: null,
          },
        }),
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /probably not a bug/i }));

    // ASSERT
    expect(screen.getByText("1 of this reporter's 12 past tickets was fixed.")).toBeVisible();
  });

  it('given an unlock window signal and an unlock count, shows the count in its own row while the verdict is collapsed', () => {
    // ARRANGE
    vi.setSystemTime(new Date('2026-07-17T12:00:00Z'));

    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        unlocksSinceReported: 0,
        ticket: createTicketListEntry({
          state: 'open',
          ticketableType: 'achievement',
          createdAt: '2026-06-17T12:00:00Z',
          signals: {
            verdict: 'probably-defect',
            kinds: ['no-recent-unlocks'],
            unlockCount: 0,
            windowStartedAt: '2026-03-19T12:00:00Z',
            hasRecentLogicChange: false,
            reporterEarnedAt: null,
            reporterRecord: null,
            accuracy: null,
          },
        }),
      },
    });

    // ASSERT
    expect(screen.getByRole('button', { name: /probably a real bug/i })).toHaveAttribute(
      'aria-expanded',
      'false',
    );
    expect(screen.getByText(/no one has unlocked this achievement/i)).toBeVisible();
  });

  it('given a ticket without signals, does not show signal data', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketFactsList />, {
      pageProps: {
        can: {},
        relatedTickets: [],
        ticket: createTicketListEntry({ state: 'open', ticketableType: 'achievement' }),
      },
    });

    // ASSERT
    expect(screen.queryByText(/probably/i)).not.toBeInTheDocument();
  });
});
