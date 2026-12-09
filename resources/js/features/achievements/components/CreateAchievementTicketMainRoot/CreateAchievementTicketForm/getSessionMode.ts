import type { CreateAchievementTicketFormValues } from './useCreateAchievementTicketForm';

export function getSessionMode(
  session: App.Platform.Data.TicketCreationSession | undefined,
): CreateAchievementTicketFormValues['mode'] | null {
  if (typeof session?.isHardcore !== 'boolean') {
    return null;
  }

  return session.isHardcore ? 'hardcore' : 'casual';
}
