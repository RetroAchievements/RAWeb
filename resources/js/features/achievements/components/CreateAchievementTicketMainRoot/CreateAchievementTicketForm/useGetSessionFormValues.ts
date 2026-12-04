import { usePageProps } from '@/common/hooks/usePageProps';

import { getSessionMode } from './getSessionMode';
import type { CreateAchievementTicketFormValues } from './useCreateAchievementTicketForm';

type SessionFormValues = Pick<
  CreateAchievementTicketFormValues,
  'playerSessionId' | 'emulator' | 'emulatorVersion' | 'core' | 'hash'
> & {
  mode?: CreateAchievementTicketFormValues['mode'];
};

export function useGetSessionFormValues() {
  const { auth, gameHashes, selectedMode } =
    usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();

  const fallbackMode = getDefaultSelectedMode(selectedMode, {
    hardcore: auth!.user.points,
    casual: auth!.user.pointsSoftcore,
  });

  // If there's only one hash, just default to it.
  const fallbackHash = gameHashes.length === 1 ? String(gameHashes[0].id) : '';

  const getSessionFormValues = (
    session: App.Platform.Data.TicketCreationSession | undefined,
  ): SessionFormValues => ({
    playerSessionId: session?.id,
    emulator: session?.emulator ?? '',
    emulatorVersion: session?.emulatorVersion ?? '',
    core: session?.emulatorCore ?? '',
    hash: session?.gameHashId ? String(session.gameHashId) : fallbackHash,
    mode: getSessionMode(session) ?? fallbackMode,
  });

  return { getSessionFormValues };
}

function getDefaultSelectedMode(
  selectedMode: number | null,
  currentUserPoints: { hardcore: number; casual: number },
): CreateAchievementTicketFormValues['mode'] | undefined {
  if (selectedMode === 1) return 'hardcore';
  if (selectedMode === 0) return 'casual';

  const hasNoPoints = !currentUserPoints.hardcore && !currentUserPoints.casual;
  const hasEqualPoints = currentUserPoints.hardcore === currentUserPoints.casual;
  if (hasNoPoints || hasEqualPoints) {
    return;
  }

  return currentUserPoints.hardcore >= currentUserPoints.casual ? 'hardcore' : 'casual';
}
