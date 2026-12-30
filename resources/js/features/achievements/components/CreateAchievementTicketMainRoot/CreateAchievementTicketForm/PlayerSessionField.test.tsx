import type { FC, ReactNode } from 'react';
import { FormProvider, useForm } from 'react-hook-form';

import { createAuthenticatedUser } from '@/common/models';
import { render, screen } from '@/test';
import { createEmulator, createGameHash, createTicketCreationSession } from '@/test/factories';

import { PlayerSessionField } from './PlayerSessionField';

const Wrapper: FC<{ children: ReactNode; playerSessionId?: number | null }> = ({
  children,
  playerSessionId = null,
}) => {
  const form = useForm({ defaultValues: { playerSessionId } });

  return <FormProvider {...form}>{children}</FormProvider>;
};

describe('Component: PlayerSessionField', () => {
  it('displays the setup, mode, and when it was last played for each option', () => {
    // ARRANGE
    const gameHash = createGameHash({ name: 'Super Mario 64 (USA)' });
    const session = createTicketCreationSession({
      lastPlayedAt: new Date(Date.now() - 2 * 24 * 60 * 60 * 1000).toISOString(),
      emulator: 'RetroArch',
      emulatorVersion: '1.19.1',
      emulatorCore: 'mupen64plus_next',
      gameHashId: gameHash.id,
      isHardcore: false,
      isUnlockSession: true,
    });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [gameHash],
          sessions: [session],
        },
      },
    );

    // ASSERT
    const sessionRadioEl = screen.getByRole('radio', { name: /retroarch 1\.19\.1/i });

    expect(sessionRadioEl).toHaveAccessibleName(/mupen64plus_next/i);
    expect(sessionRadioEl).toHaveAccessibleName(/super mario 64 \(usa\)/i);
    expect(sessionRadioEl).toHaveAccessibleName(/casual/i);
    expect(sessionRadioEl).toHaveAccessibleName(/last played 2 days ago/i);
    expect(sessionRadioEl).toHaveAccessibleName(/unlocked here/i);
  });

  it('given a setup from a client not offered by the form, labels it as an unrecognized emulator', () => {
    // ARRANGE
    const session = createTicketCreationSession({
      emulator: null,
      emulatorVersion: '1.2.1',
      emulatorCore: null,
    });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [],
          sessions: [session],
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /unrecognized emulator 1\.2\.1/i })).toBeChecked();
  });

  it('given the picked setup uses an emulator that does not support the toolkit, shows our standard warning message', () => {
    // ARRANGE
    const session = createTicketCreationSession({ emulator: 'RA2SNES' });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RA2SNES', canDebugTriggers: false })], // !!
          gameHashes: [],
          sessions: [session],
        },
      },
    );

    // ASSERT
    expect(screen.getByText(/developers may not be able to easily debug issues/i)).toBeVisible();
  });

  it('given the picked setup uses an emulator that supports the toolkit, does not show our standard warning message', () => {
    // ARRANGE
    const session = createTicketCreationSession({ emulator: 'RetroArch' });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch', canDebugTriggers: true })],
          gameHashes: [],
          sessions: [session],
        },
      },
    );

    // ASSERT
    expect(
      screen.queryByText(/developers may not be able to easily debug issues/i),
    ).not.toBeInTheDocument();
  });

  it('given the setup hash has no name, shows its md5 instead', () => {
    // ARRANGE
    const gameHash = createGameHash({ name: null, md5: 'c0ffee5eedc0ffee5eedc0ffee5eed17' }); // !!
    const session = createTicketCreationSession({ gameHashId: gameHash.id });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [gameHash],
          sessions: [session],
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /c0ffee5eedc0ffee5eedc0ffee5eed17/i })).toBeVisible();
  });

  it('given the setup recorded no mode and no play time, shows only the setup', () => {
    // ARRANGE
    const session = createTicketCreationSession({
      emulator: 'RetroArch',
      emulatorVersion: '1.19.1',
      emulatorCore: 'gambatte',
      gameHashId: null,
      isHardcore: null, // !!
      lastPlayedAt: null, // !!
    });

    render(
      <Wrapper playerSessionId={session.id}>
        <PlayerSessionField />
      </Wrapper>,
      {
        pageProps: {
          auth: { user: createAuthenticatedUser() },
          emulators: [createEmulator({ name: 'RetroArch' })],
          gameHashes: [],
          sessions: [session],
        },
      },
    );

    // ASSERT
    expect(screen.getByRole('radio', { name: /retroarch/i })).toHaveAccessibleName(
      'RetroArch 1.19.1 · gambatte',
    );
  });
});
