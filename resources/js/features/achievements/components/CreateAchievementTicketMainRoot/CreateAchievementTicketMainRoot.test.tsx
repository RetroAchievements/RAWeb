import { router } from '@inertiajs/react';
import userEvent from '@testing-library/user-event';
import axios, { AxiosError, type AxiosResponse } from 'axios';
import { route } from 'ziggy-js';

import { createAuthenticatedUser } from '@/common/models';
import { render, screen, waitFor } from '@/test';
import {
  createAchievement,
  createAttachmentRules,
  createEmulator,
  createGame,
  createGameHash,
  createSystem,
  createTicketCreationSession,
  createZiggyProps,
} from '@/test/factories';

import { CreateAchievementTicketMainRoot } from './CreateAchievementTicketMainRoot';

// Suppress "Not implemented: navigation (except hash changes)"
console.error = vi.fn();

async function fillOutAndSubmitTicketForm(
  issueTypeOptionPattern: RegExp,
  description = 'I met the requirement, but it never unlocked.',
  filesToAttach: File[] = [],
) {
  await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
  await userEvent.click(screen.getByRole('option', { name: issueTypeOptionPattern }));

  await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
  await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

  await userEvent.type(screen.getByRole('textbox', { name: /emulator version/i }), '1.16.0');
  await userEvent.type(screen.getByRole('textbox', { name: /emulator core/i }), 'gambatte');
  await userEvent.click(screen.getByRole('radio', { name: /casual/i }));

  await userEvent.click(screen.getByRole('combobox', { name: /supported game hash/i }));
  await userEvent.click(screen.getByRole('option', { name: /hash a/i }));

  await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
  await userEvent.paste(description);

  if (filesToAttach.length) {
    await userEvent.upload(screen.getByLabelText(/choose save files/i), filesToAttach);
  }

  await userEvent.click(screen.getByRole('button', { name: /submit/i }));
}

describe('Component: CreateAchievementTicketMainRoot', () => {
  beforeEach(() => {
    window.HTMLElement.prototype.hasPointerCapture = vi.fn();
    window.HTMLElement.prototype.scrollIntoView = vi.fn();
    window.HTMLElement.prototype.setPointerCapture = vi.fn();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('displays an accessible heading', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('heading', { name: /create ticket/i })).toBeVisible();
  });

  it('displays breadcrumbs', () => {
    // ARRANGE
    const system = createSystem({ name: 'Nintendo 64' });
    const game = createGame({ system, title: 'StarCraft 64' });
    const achievement = createAchievement({ game, title: 'Saved' });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('navigation', { name: /breadcrumb/i })).toBeVisible();
    expect(screen.getByRole('link', { name: /all games/i })).toBeVisible();
    expect(screen.getByRole('link', { name: /nintendo 64/i })).toBeVisible();
    expect(screen.getByRole('link', { name: /starcraft 64/i })).toBeVisible();
    expect(screen.getAllByRole('link', { name: /saved/i })[0]).toBeVisible();
  });

  it('given there is no type query param, does not set a default value for the Issue select field', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ASSERT
    const issueFieldEl = screen.getByRole('combobox', { name: /issue/i });

    expect(issueFieldEl).toBeVisible();
    expect(issueFieldEl).toHaveTextContent(/select an issue/i);
  });

  it('given there is a type=triggered_at_wrong_time query param, sets the Issue select to "Triggered at the wrong time"', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'triggered_at_wrong_time' } }),
        },
      },
    );

    // ASSERT
    const issueFieldEl = screen.getByRole('combobox', { name: /issue/i });

    expect(issueFieldEl).toBeVisible();
    expect(issueFieldEl).toHaveTextContent(/triggered at the wrong time/i);
    expect(screen.getByText(/the achievement unlocked unexpectedly/i)).toBeVisible();
  });

  it('given there is a type=did_not_trigger query param, sets the Issue select to "Did not trigger"', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'did_not_trigger' } }),
        },
      },
    );

    // ASSERT
    const issueFieldEl = screen.getByRole('combobox', { name: /issue/i });

    expect(issueFieldEl).toBeVisible();
    expect(issueFieldEl).toHaveTextContent(/did not trigger/i);
    expect(screen.getByText(/it didn't unlock/i)).toBeVisible();
  });

  it('given the user has no known selected emulator, tells them to select an emulator', () => {
    // ARRANGE
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          emulators,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    const comboboxEl = screen.getByRole('combobox', { name: 'Emulator' });

    expect(comboboxEl).toHaveTextContent(/select an emulator/i);
  });

  it('given the user has a default session, selects that session and hides the associated emulator fields', () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const session = createTicketCreationSession({
      emulator: 'RetroArch',
      gameHashId: gameHashes[1].id,
      isHardcore: true,
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes,
          sessions: [session],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /retroarch/i })).toBeChecked();

    expect(screen.queryByRole('combobox', { name: 'Emulator' })).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: /emulator version/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: /emulator core/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('radio', { name: /toggle hardcore/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: /game hash/i })).not.toBeInTheDocument();
  });

  it('given the default session is from an unexpected client, shows the emulator fields with the session values', () => {
    // ARRANGE
    const session = createTicketCreationSession({
      emulator: null,
      emulatorVersion: '0.3',
      emulatorCore: null,
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash()],
          sessions: [session],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('combobox', { name: 'Emulator' })).toHaveTextContent(
      /select an emulator/i,
    );
    expect(screen.getByRole('textbox', { name: /emulator version/i })).toHaveValue('0.3');
  });

  it('given the reporter picks a session that did not record a hash or mode, shows those fields', async () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const fullSession = createTicketCreationSession({
      emulator: 'RetroArch',
      gameHashId: gameHashes[0].id,
      isHardcore: true,
      emulatorCore: 'pcsx_rearmed',
    });
    const multiDiscSession = createTicketCreationSession({
      emulator: 'RetroArch',
      gameHashId: null,
      isHardcore: null,
      emulatorCore: 'swanstation',
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes,
          sessions: [fullSession, multiDiscSession],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('radio', { name: /swanstation/i }));

    // ASSERT
    expect(screen.getByRole('combobox', { name: /game hash/i })).toBeVisible();
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).toBeVisible();
    expect(screen.queryByRole('combobox', { name: 'Emulator' })).not.toBeInTheDocument();
  });

  it('given the reporter switches to a session with no recorded mode and there is no fallback mode, keeps the previous mode', async () => {
    // ARRANGE
    const casualSession = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorCore: 'snes9x',
      isHardcore: false,
    });
    const noModeSession = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorCore: 'bsnes',
      isHardcore: null, // !!
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 0 }) }, // !!
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash()],
          sessions: [casualSession, noModeSession],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('radio', { name: /bsnes/i }));

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle casual/i })).toBeChecked();
  });

  it('given the reporter picks "None of these", shows every manual field', async () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const session = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorVersion: '1.19.1',
      gameHashId: gameHashes[0].id,
      isHardcore: true,
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes,
          sessions: [session],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('radio', { name: /none of these/i }));

    // ASSERT
    expect(screen.getByRole('combobox', { name: 'Emulator' })).toHaveTextContent('RetroArch');
    expect(screen.getByRole('textbox', { name: /emulator version/i })).toHaveValue('1.19.1');
    expect(screen.getByRole('combobox', { name: /game hash/i })).toHaveTextContent(/hash a/i);
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).toBeChecked();
  });

  it('given the unlock session is not the newest session, selects the unlock session', () => {
    // ARRANGE
    const newerSession = createTicketCreationSession({ emulatorCore: 'snes9x' });
    const unlockSession = createTicketCreationSession({
      isUnlockSession: true,
      emulatorCore: 'bsnes',
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash()],
          sessions: [newerSession, unlockSession],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /bsnes/i })).toBeChecked();
    expect(screen.getByRole('radio', { name: /snes9x/i })).not.toBeChecked();
  });

  it('given the reporter switches to a session from a client the form does not offer, clears the emulator values from the previous session', async () => {
    // ARRANGE
    const knownSession = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorVersion: '1.19.1',
      emulatorCore: 'snes9x',
    });
    const unknownSession = createTicketCreationSession({
      emulator: null,
      emulatorVersion: '0.3',
      emulatorCore: null,
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash()],
          sessions: [knownSession, unknownSession],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('radio', { name: /unrecognized emulator/i }));

    // ASSERT
    expect(screen.getByRole('combobox', { name: 'Emulator' })).toHaveTextContent(
      /select an emulator/i,
    );
    expect(screen.getByRole('textbox', { name: /emulator version/i })).toHaveValue('0.3');
    expect(screen.getByRole('textbox', { name: /emulator core/i })).toHaveValue('');
  });

  it('given the picked session recorded an emulator but did not record a version, shows only the version field', () => {
    // ARRANGE
    const session = createTicketCreationSession({ emulator: 'RetroArch', emulatorVersion: null });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash()],
          sessions: [session],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('textbox', { name: /emulator version/i })).toHaveValue('');
    expect(screen.queryByRole('combobox', { name: 'Emulator' })).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: /emulator core/i })).not.toBeInTheDocument();
  });

  it('given the server does not specify the user mode and the user has no points, does not preselect a mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 0 }) },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).not.toBeChecked();
    expect(screen.getByRole('radio', { name: /toggle casual/i })).not.toBeChecked();
  });

  it('given the server does not specify the user mode and the user has equal points in hardcore and casual, does not preselect a mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 500 }) },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).not.toBeChecked();
    expect(screen.getByRole('radio', { name: /toggle casual/i })).not.toBeChecked();
  });

  it('given the server states the user had a hardcore session, preselects hardcore mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          selectedMode: 1, // !!
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).toBeChecked();
  });

  it('given the server states the user had a casual session, preselects casual mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          selectedMode: 0, // !!
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle casual/i })).toBeChecked();
  });

  it('given the server does not specify the user mode and the user has more hardcore points than casual points, preselects hardcore mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 1000, pointsSoftcore: 0 }) },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle hardcore/i })).toBeChecked();
  });

  it('given the server does not specify the user mode and the user has more casual points than hardcore points, preselects select mode', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 1000 }) },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /toggle casual/i })).toBeChecked();
  });

  it('given the server does not specify the selected hash id and there are multiple hashes available, does not preselect a hash', () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          gameHashes,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 1000 }) },
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    const comboboxEl = screen.getByRole('combobox', { name: /game hash/i });

    expect(comboboxEl).toBeVisible();
    expect(comboboxEl).toHaveTextContent(/select a hash/i);
  });

  it('given a selectable hash has no name, still lets the user select it by md5', async () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: null }), createGameHash({ name: null })];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          gameHashes,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 1000 }) },
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /game hash/i }));

    expect(screen.getByRole('option', { name: gameHashes[0].md5 })).toBeVisible();
    expect(screen.getByRole('option', { name: gameHashes[1].md5 })).toBeVisible();
  });

  it('given there is only a single game hash available, preselects that game hash', () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' })];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          gameHashes,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 0, pointsSoftcore: 1000 }) },
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    const comboboxEl = screen.getByRole('combobox', { name: /game hash/i });

    expect(comboboxEl).toHaveTextContent(/hash a/i);
  });

  it('given the reporter switches sessions and submits, sends the picked session id and its values', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const latestSession = createTicketCreationSession({
      emulator: 'RetroArch',
      gameHashId: gameHashes[0].id,
      isHardcore: true,
    });
    const earlierSession = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorVersion: '1.20.0',
      emulatorCore: 'snes9x',
      gameHashId: gameHashes[1].id,
      isHardcore: false,
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes,
          sessions: [latestSession, earlierSession],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));
    await userEvent.click(screen.getByRole('radio', { name: /snes9x/i }));
    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste('I collected every star in the level and it never unlocked.');
    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(postSpy).toHaveBeenCalledOnce();
    });

    expect(postSpy).toHaveBeenCalledWith(['api.ticket.store'], {
      core: 'snes9x',
      description: 'I collected every star in the level and it never unlocked.',
      emulator: 'RetroArch',
      emulatorVersion: '1.20.0',
      extra: null,
      gameHashId: gameHashes[1].id,
      issue: 'did_not_trigger',
      mode: 'casual',
      playerSessionId: earlierSession.id,
      ticketableId: achievement.id,
      ticketableModel: 'achievement',
    });
  });

  it('given the reporter picks "None of these" and submits, sends no session id', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const gameHash = createGameHash();
    const session = createTicketCreationSession({ emulator: 'RetroArch', gameHashId: gameHash.id });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [gameHash],
          sessions: [session],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));
    await userEvent.click(screen.getByRole('radio', { name: /none of these/i }));
    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste('I played this on my handheld, which was offline the whole time.');
    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(postSpy).toHaveBeenCalledOnce();
    });

    expect(postSpy).toHaveBeenCalledWith(
      ['api.ticket.store'],
      expect.objectContaining({ playerSessionId: null }),
    );
  });

  it('given the user picks a hash but no emulator and submits, shows the required error only for the emulator field', async () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          gameHashes,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          emulators: [createEmulator({ name: 'RetroArch' })],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /supported game hash/i }));
    await userEvent.click(screen.getByRole('option', { name: /hash a/i }));

    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste('The achievement did not unlock after I beat the first boss.');

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getAllByText('Required')).toHaveLength(1);
    });
  });

  it('given the user picks an emulator but no hash and submits, shows the required error for the hash field', async () => {
    // ARRANGE
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          gameHashes,
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          emulators: [createEmulator({ name: 'RetroArch' })],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste('The achievement did not unlock after I beat the first boss.');

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getAllByText('Required')).toHaveLength(1);
    });
  });

  it('given the user selects they had a network problem, shows a manual unlock request link and disables the submit button', async () => {
    // ARRANGE
    const achievement = createAchievement({
      id: 14,
      title: 'Street-Smart Scorer',
      game: createGame({ title: 'Streets of Rage 2' }),
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          auth: { user: createAuthenticatedUser() },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.type(
      screen.getByRole('textbox', { name: /description/i }),
      'network dropped midway',
    );

    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /not showing as earned/i }));

    // ASSERT
    expect(screen.getByText(/please do not create a ticket for this issue/i)).toBeVisible();
    expect(screen.getByRole('link', { name: /request manual unlock/i })).toBeVisible();
    expect(route).toHaveBeenCalledWith('message-thread.create', {
      to: 'UnlockTeam',
      subject: 'Manual Unlock: Street-Smart Scorer [14] (Streets of Rage 2)',
      message: `I'd like a manual unlock for [ach=14]:
(Provide link to video/screenshot showing evidence)`,
      templateKind: 'manual-unlock',
    });
    expect(screen.getByRole('button', { name: /submit/i })).toBeDisabled();
  });

  it('given the user does not modify the description field, keeps the Submit button disabled', async () => {
    // ARRANGE
    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    await userEvent.type(screen.getByRole('textbox', { name: /emulator version/i }), '1.16.0');

    await userEvent.type(screen.getByRole('textbox', { name: /emulator core/i }), 'gambatte');

    await userEvent.click(screen.getByRole('radio', { name: /casual/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /supported game hash/i }));
    await userEvent.click(screen.getByRole('option', { name: /hash a/i }));

    // ASSERT
    expect(screen.getByRole('button', { name: /submit/i })).toBeDisabled();
  });

  it('allows the user to submit the form with the "Triggered at the wrong time" issue type', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(
      /triggered at the wrong time/i,
      'Something is very wrong with this achievement. I tried many things and it just wont unlock. Help.',
    );

    // ASSERT
    await waitFor(() => {
      expect(postSpy).toHaveBeenCalledOnce();
    });

    expect(postSpy).toHaveBeenCalledWith(['api.ticket.store'], {
      core: 'gambatte',
      description:
        'Something is very wrong with this achievement. I tried many things and it just wont unlock. Help.',
      emulator: 'RetroArch',
      emulatorVersion: '1.16.0',
      extra: null,
      gameHashId: gameHashes[0].id,
      issue: 'triggered_at_wrong_time',
      mode: 'casual',
      ticketableId: achievement.id,
      ticketableModel: 'achievement',
      playerSessionId: null,
    });
  });

  it('given there are no emulators or hashes to pick from, hides those fields and still allows the user to submit the form', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const achievement = createAchievement();

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators: [],
          gameHashes: [],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    expect(screen.queryByRole('combobox', { name: /emulator/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: /emulator version/i })).not.toBeInTheDocument();
    expect(
      screen.queryByRole('combobox', { name: /supported game hash/i }),
    ).not.toBeInTheDocument();

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /triggered at the wrong time/i }));
    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste('The achievement unlocked before I finished the first journey.');
    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(postSpy).toHaveBeenCalledOnce();
    });

    expect(postSpy).toHaveBeenCalledWith(['api.ticket.store'], {
      core: '',
      description: 'The achievement unlocked before I finished the first journey.',
      emulator: null,
      emulatorVersion: null,
      extra: null,
      gameHashId: null,
      issue: 'triggered_at_wrong_time',
      mode: 'hardcore',
      ticketableId: achievement.id,
      ticketableModel: 'achievement',
      playerSessionId: null,
    });
  });

  it('sends along data from the ?extra query param if that data is provided', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({
            query: {
              // !!!!!
              extra:
                'eyJ0cmlnZ2VyUmljaFByZXNlbmNlIjoi8J+Qukxpbmsg8J+Xuu+4j0RlYXRoIE1vdW50YWluIOKdpO+4jzMvMyDwn5GlMS80IPCfp78wLzQg8J+RuzAvNjAg8J+QnDAvMjQg8J+SgDUg8J+VmTEyOjAwIEFN8J+MmSJ9',
            },
          }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    await userEvent.type(screen.getByRole('textbox', { name: /emulator core/i }), 'gambatte');

    await userEvent.click(screen.getByRole('radio', { name: /casual/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /supported game hash/i }));
    await userEvent.click(screen.getByRole('option', { name: /hash a/i }));

    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste(
      'Something is very wrong with this achievement. I tried many things and it just wont unlock. Help.',
    );

    // ... wait for the submit button to become enabled before clicking ...
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /submit/i })).toBeEnabled();
    });

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(postSpy).toHaveBeenCalledOnce();
    });

    expect(postSpy).toHaveBeenCalledWith(['api.ticket.store'], {
      core: 'gambatte',
      description:
        'Something is very wrong with this achievement. I tried many things and it just wont unlock. Help.',
      emulator: 'RetroArch',
      emulatorVersion: null,
      extra:
        'eyJ0cmlnZ2VyUmljaFByZXNlbmNlIjoi8J+Qukxpbmsg8J+Xuu+4j0RlYXRoIE1vdW50YWluIOKdpO+4jzMvMyDwn5GlMS80IPCfp78wLzQg8J+RuzAvNjAg8J+QnDAvMjQg8J+SgDUg8J+VmTEyOjAwIEFN8J+MmSJ9',
      gameHashId: gameHashes[0].id,
      issue: 'did_not_trigger',
      mode: 'casual',
      ticketableId: achievement.id,
      ticketableModel: 'achievement',
      playerSessionId: null,
    });
  });

  it('given the user is using a non-English locale, shows a warning about their ticket description', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ locale: 'pt_BR' }) }, // !!
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(screen.getByText(/please write your ticket description in english/i)).toBeVisible();
  });

  it('given the logic changed and the user is reporting a missing trigger, shows a notice', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          didLogicChangeSinceLastPlayed: true, // !!
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'did_not_trigger' } }),
        },
      },
    );

    // ASSERT
    expect(
      screen.getByText(/the logic for this achievement has changed since you last played/i),
    ).toBeVisible();
    expect(screen.getByText(/reload the game and try again/i)).toBeVisible();
  });

  it('given the logic changed but the user has already unlocked the achievement, does not display the retry label', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement({ unlockedAt: new Date('2026-03-04').toISOString() }), // !!
          auth: { user: createAuthenticatedUser() },
          didLogicChangeSinceLastPlayed: true,
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'did_not_trigger' } }),
        },
      },
    );

    // ASSERT
    expect(
      screen.getByText(/the logic for this achievement has changed since you last played/i),
    ).toBeVisible();
    expect(screen.queryByText(/reload the game and try again/i)).not.toBeInTheDocument();
  });

  it('given the logic did not change, does not show the notice', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          didLogicChangeSinceLastPlayed: false, // !!
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'did_not_trigger' } }),
        },
      },
    );

    // ASSERT
    expect(
      screen.queryByText(/the logic for this achievement has changed since you last played/i),
    ).not.toBeInTheDocument();
    expect(screen.queryByText(/reload the game and try again/i)).not.toBeInTheDocument();
  });

  it('given the logic changed but the user is reporting a wrong-time trigger, does not show the notice', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser() },
          didLogicChangeSinceLastPlayed: true,
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: { type: 'triggered_at_wrong_time' } }), // !!
        },
      },
    );

    // ASSERT
    expect(
      screen.queryByText(/the logic for this achievement has changed since you last played/i),
    ).not.toBeInTheDocument();
    expect(screen.queryByText(/reload the game and try again/i)).not.toBeInTheDocument();
  });

  it('given the user enters some unhelpful text, displays a warning and does not allow the user to submit the form', async () => {
    // ARRANGE
    const postSpy = vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: 123 } });

    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /issue/i }));
    await userEvent.click(screen.getByRole('option', { name: /did not trigger/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    await userEvent.type(screen.getByRole('textbox', { name: /emulator core/i }), 'gambatte');

    await userEvent.click(screen.getByRole('radio', { name: /casual/i }));

    await userEvent.click(screen.getByRole('combobox', { name: /supported game hash/i }));
    await userEvent.click(screen.getByRole('option', { name: /hash a/i }));

    await userEvent.type(screen.getByRole('textbox', { name: /description/i }), "doesn't work"); // !!

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/please be more specific with your issue/i)).toBeVisible();
    });

    expect(postSpy).not.toHaveBeenCalled();
  });

  it('given the user starts writing about network issues, displays a warning', async () => {
    // ARRANGE
    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.type(screen.getByRole('textbox', { name: /description/i }), 'manual unlock');

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/please do not open tickets for network issues/i)).toBeVisible();
    });

    const linkEl = screen.getByRole('link', { name: 'here' });
    expect(linkEl).toBeVisible();
    expect(linkEl).toHaveAttribute('href', expect.stringContaining('docs.retroachievements.org'));
  });

  it('given the user writes a description "doesn\'t work", displays a warning on attempted submit', async () => {
    // ARRANGE
    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.type(screen.getByRole('textbox', { name: /description/i }), "doesn't work");

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/please be more specific/i)).toBeVisible();
    });
  });

  it('given the user writes a description that is too small, pops validation on submit', async () => {
    // ARRANGE
    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.type(screen.getByRole('textbox', { name: /description/i }), 'foo');
    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/please be more specific/i)).toBeVisible();
    });
  });

  it('given the user writes a perfectly valid description with the phrase "not trigger", does not pop validation on submit', async () => {
    // ARRANGE
    const achievement = createAchievement();
    const gameHashes = [createGameHash({ name: 'Hash A' }), createGameHash({ name: 'Hash B' })];
    const emulators = [
      createEmulator({ name: 'Bizhawk' }),
      createEmulator({ name: 'RALibRetro' }),
      createEmulator({ name: 'RetroArch' }),
    ];

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement,
          emulators,
          gameHashes,
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('textbox', { name: /description/i }));
    await userEvent.paste(
      `
        Steps to reproduce:
        Played as Waluigi in Party Mode on Shy Guy's board, 10 turns, 3 easy CPUs (Mario, Luigi and Peach) and
        handicap of 1 star to each CPU. Mario and Peach collected 1 star each, I stayed at 0 stars all game.
        During the last 5 turns, the challenge marker correctly appeared. When the board finished,
        I won by getting the minigame and coin stars. No one got the happening space star.
        The achievement did not trigger, but the marker continued to be displayed through the display
        results screen, all the way until the game booted me back to the mode selection screen. Once I
        selected Party Mode again, the icon disappeared.
        As extra information, before encountering this issue, I started this playing session by playing
        some minigames in the Extra Room. I tried Doors of Doom and Bob-omb X-ing, then won the Volleyball
        Battle Mode. After that, I went straight into Party Mode to attempt this achievement.

        Other than the handicap, default settings were used (no teams, 10 turns, all minigames, bonus on).
        `,
    );

    await userEvent.click(screen.getByRole('button', { name: /submit/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.queryByText(/please be more specific/i)).not.toBeInTheDocument();
    });
  });

  it('displays a disclaimer stating that ticket creation does not unlock achievements on profiles', () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          auth: { user: createAuthenticatedUser({ locale: 'en_US' }) },
          gameHashes: [createGameHash()],
          emulators: [createEmulator()],
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps(),
        },
      },
    );

    // ASSERT
    expect(
      screen.getByText(
        'A ticket tells the developer about the bug. It does not add the achievement to your profile.',
      ),
    ).toBeVisible();
  });

  it('given the user is submitting a "did not trigger" ticket, replaces the form with the confirmation panel', async () => {
    // ARRANGE
    const mockTicketId = 456;
    vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: mockTicketId } });
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    const targetAchievement = createAchievement({
      id: 25,
      title: 'Labyrinth Zone Survivor',
      game: createGame({ title: 'Sonic the Hedgehog' }),
    });

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: targetAchievement,
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/did not trigger/i);

    // ASSERT
    const confirmationHeader = await screen.findByRole('heading', { name: /ticket submitted/i });
    expect(confirmationHeader).toBeVisible();
    expect(confirmationHeader).toHaveFocus();

    expect(screen.queryByRole('button', { name: /submit/i })).not.toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: /issue/i })).not.toBeInTheDocument();

    const manualUnlockButton = screen.getByRole('link', { name: /request manual unlock/i });
    expect(manualUnlockButton).toBeVisible();
    expect(manualUnlockButton).toHaveClass('plausible-event-name=Click+Request+Manual+Unlock');
    expect(route).toHaveBeenCalledWith('message-thread.create', {
      to: 'UnlockTeam',
      subject: 'Manual Unlock: Labyrinth Zone Survivor [25] (Sonic the Hedgehog)',
      message: `I'd like a manual unlock for [ach=25]:
(Provide link to video/screenshot showing evidence)
Ticket: [ticket=456]`,
      templateKind: 'manual-unlock',
    });

    expect(screen.getByRole('link', { name: /view your ticket/i })).toBeVisible();
    expect(route).toHaveBeenCalledWith('ticket.show', { ticket: mockTicketId });
    expect(visitSpy).not.toHaveBeenCalled();
  });

  it('given the user is submitting a "triggered at the wrong time" ticket, maintains the form and visits the ticket page on submit', async () => {
    // ARRANGE
    const mockTicketId = 789;
    vi.spyOn(axios, 'post').mockResolvedValueOnce({ data: { ticketId: mockTicketId } });
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: {},
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i);

    // ASSERT
    await waitFor(() => {
      expect(visitSpy).toHaveBeenCalledWith(['ticket.show', { ticket: mockTicketId }]);
    });

    expect(screen.queryByRole('heading', { name: /ticket submitted/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /submit/i })).toBeVisible();
  });

  it('given the user attaches a save state, uploads the file to the new ticket after submitting and then visits the new ticket page', async () => {
    // ARRANGE
    const postSpy = vi
      .spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 812, canCreateAttachments: true } })
      .mockResolvedValueOnce({ data: { uploadId: 31, uploadUrl: 'https://uploads.test/state' } })
      .mockResolvedValueOnce({ data: { success: true } });
    const { promise: putPromise, resolve: resolvePut } = Promise.withResolvers<object>();
    const putSpy = vi.spyOn(axios, 'put').mockReturnValueOnce(putPromise);
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['state'], 'Sonic 2.state3'),
    ]);

    // ASSERT
    await waitFor(() => {
      expect(putSpy).toHaveBeenCalled();
    });
    expect(visitSpy).not.toHaveBeenCalled();

    resolvePut({});

    await waitFor(() => {
      expect(visitSpy).toHaveBeenCalledWith(['ticket.show', { ticket: 812 }]);
    });

    expect(postSpy).toHaveBeenNthCalledWith(
      2,
      ['api.ticket.attachment-upload.store', { ticket: 812 }],
      { fileName: 'Sonic 2.state3', sizeBytes: 5 },
    );
    expect(putSpy).toHaveBeenCalledWith(
      'https://uploads.test/state',
      expect.any(File),
      expect.anything(),
    );
    expect(postSpy).toHaveBeenNthCalledWith(3, ['api.ticket.attachment.store', { ticket: 812 }], {
      uploadId: 31,
      kind: 'save_state',
    });
  });

  it('given the user attaches a save state to a "did not trigger" ticket, shows the confirmation panel once the upload finishes', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 813, canCreateAttachments: true } })
      .mockResolvedValueOnce({ data: { uploadId: 32, uploadUrl: 'https://uploads.test/state' } })
      .mockResolvedValueOnce({ data: { success: true } });
    vi.spyOn(axios, 'put').mockResolvedValueOnce({});
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/did not trigger/i, undefined, [
      new File(['state'], 'Sonic 2.state3'),
    ]);

    // ASSERT
    expect(await screen.findByRole('heading', { name: /ticket submitted/i })).toBeVisible();
    expect(visitSpy).not.toHaveBeenCalled();
  });

  it('given the save state upload fails after submitting, stays on the form until the user removes the file', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 814, canCreateAttachments: true } })
      .mockResolvedValueOnce({ data: { uploadId: 33, uploadUrl: 'https://uploads.test/state' } });
    vi.spyOn(axios, 'put').mockRejectedValueOnce(new Error('Network Error'));
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['state'], 'Sonic 2.state3'),
    ]);

    expect(await screen.findByRole('button', { name: /retry/i })).toBeVisible();
    expect(visitSpy).not.toHaveBeenCalled();
    expect(screen.getByRole('combobox', { name: /emulator/i })).toBeDisabled();

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /remove sonic 2\.state3/i }));

    // ASSERT
    await waitFor(() => {
      expect(visitSpy).toHaveBeenCalledWith(['ticket.show', { ticket: 814 }]);
    });
  });

  it('given the ticket is still being submitted, does not let the user change the emulator value', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post').mockReturnValueOnce(new Promise(() => {}));

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [
            createEmulator({ name: 'RetroArch', canDebugTriggers: true }),
            createEmulator({ name: 'BizHawk', canDebugTriggers: true }),
          ],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['state'], 'Sonic 2.state3'),
    ]);

    await waitFor(() => {
      expect(screen.getByRole('combobox', { name: /emulator/i })).toBeDisabled();
    });

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));

    // ASSERT
    expect(screen.queryByRole('option', { name: /bizhawk/i })).not.toBeInTheDocument();
    expect(screen.getByText('Sonic 2.state3')).toBeVisible();
  });

  it('given one save state uploaded and another failed, still counts the uploaded file toward the file limit', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 816, canCreateAttachments: true } })
      .mockResolvedValueOnce({ data: { uploadId: 34, uploadUrl: 'https://uploads.test/first' } })
      .mockResolvedValueOnce({ data: {} })
      .mockResolvedValueOnce({ data: { uploadId: 35, uploadUrl: 'https://uploads.test/second' } });
    vi.spyOn(axios, 'put')
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce(new Error('Network Error'));

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules({ maxFiles: 2 }),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['first'], 'Sonic 2.state1'),
      new File(['second'], 'Sonic 2.state2'),
    ]);

    expect(await screen.findByRole('button', { name: /retry/i })).toBeVisible();

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['third'], 'Sonic 2.state3'),
    );

    // ASSERT
    expect(await screen.findByText(/you can only attach up to 2 files/i)).toBeVisible();
    expect(screen.queryByText('Sonic 2.state3')).not.toBeInTheDocument();
  });

  it('given the server reports a renamed copy as already attached, drops that copy and still visits the ticket page', async () => {
    // ARRANGE
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());
    vi.spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 816, canCreateAttachments: true } })
      .mockResolvedValueOnce({ data: { uploadId: 34, uploadUrl: 'https://uploads.test/first' } })
      .mockResolvedValueOnce({ data: {} })
      .mockResolvedValueOnce({ data: { uploadId: 35, uploadUrl: 'https://uploads.test/second' } })
      .mockRejectedValueOnce(
        new AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, {
          data: { error: 'file_already_attached' },
          status: 422,
        } as AxiosResponse),
      );
    const putSpy = vi.spyOn(axios, 'put').mockResolvedValue({});

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['same'], 'Sonic 2.state1'),
      new File(['same'], 'Sonic 2 copy.state1'),
    ]);

    // ASSERT
    await waitFor(() => {
      expect(visitSpy).toHaveBeenCalledOnce();
    });
    expect(putSpy).toHaveBeenCalledTimes(2);
    expect(screen.queryByText(/this file is already attached/i)).not.toBeInTheDocument();
  });

  it('given the new ticket cannot accept save files, visits the ticket page without uploading', async () => {
    // ARRANGE
    const postSpy = vi
      .spyOn(axios, 'post')
      .mockResolvedValueOnce({ data: { ticketId: 815, canCreateAttachments: false } });
    const putSpy = vi.spyOn(axios, 'put');
    const visitSpy = vi.spyOn(router, 'visit').mockImplementation(vi.fn());

    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await fillOutAndSubmitTicketForm(/triggered at the wrong time/i, undefined, [
      new File(['state'], 'Sonic 2.state3'),
    ]);

    // ASSERT
    await waitFor(() => {
      expect(visitSpy).toHaveBeenCalledWith(['ticket.show', { ticket: 815 }]);
    });
    expect(postSpy).toHaveBeenCalledOnce();
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given the user cannot attach files, does not show the save states field', async () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: false },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    // ASSERT
    expect(screen.queryByRole('group', { name: /save states/i })).not.toBeInTheDocument();
  });

  it('given the selected emulator cannot debug triggers, does not show the save states field', async () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: false })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));

    // ASSERT
    expect(screen.queryByRole('group', { name: /save states/i })).not.toBeInTheDocument();
  });

  it('given the selected emulator writes save states as .sav files, labels a .sav file as a save state', async () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ id: 18, name: 'Dolphin', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules({
            fileNamePatterns: ['\\.sav$'],
            batterySaveFileNamePatterns: ['\\.sav$'],
          }),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules({
            fileNamePatterns: ['\\.sav$'],
            batterySaveFileNamePatterns: [],
          }),
          savSaveStateEmulatorIds: [18],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /dolphin/i }));

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Metroid Prime.sav'),
    );

    // ASSERT
    expect(screen.getByText('Metroid Prime.sav').parentElement).toHaveTextContent(/save state ·/i);
  });

  it('given the user changes the emulator after picking files, clears any queued files', async () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [
            createEmulator({ id: 12, name: 'RetroArch', canDebugTriggers: true }),
            createEmulator({ id: 14, name: 'BizHawk', canDebugTriggers: true }),
          ],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules({ fileNamePatterns: ['\\.state\\d*$'] }),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /retroarch/i }));
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Super Metroid.state1'),
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /bizhawk/i }));

    // ASSERT
    expect(screen.queryByText('Super Metroid.state1')).not.toBeInTheDocument();
  });

  it('given the selected emulator uses .rap files, asks the user to zip the save state with its .rap file', async () => {
    // ARRANGE
    render<App.Platform.Data.CreateAchievementTicketPageProps>(
      <CreateAchievementTicketMainRoot />,
      {
        pageProps: {
          achievement: createAchievement(),
          emulators: [createEmulator({ id: 3, name: 'RAVBA', canDebugTriggers: true })],
          gameHashes: [createGameHash({ name: 'Hash A' })],
          auth: { user: createAuthenticatedUser({ points: 500, pointsSoftcore: 0 }) },
          sessions: [],
          attachmentRules: createAttachmentRules(),
          can: { createTicketAttachments: true },
          rapFileEmulatorIds: [3],
          savSaveStateAttachmentRules: createAttachmentRules(),
          savSaveStateEmulatorIds: [],
          ziggy: createZiggyProps({ query: {} }),
        },
      },
    );

    // ACT
    await userEvent.click(screen.getByRole('combobox', { name: /emulator/i }));
    await userEvent.click(screen.getByRole('option', { name: /ravba/i }));

    // ASSERT
    expect(screen.getByText(/zip the save state with its \.rap file/i)).toBeVisible();
  });
});
