import { createFactory } from '../createFactory';

export const createTicketCreationSession = createFactory<App.Platform.Data.TicketCreationSession>(
  (faker) => ({
    id: faker.number.int({ min: 1, max: 99999 }),
    lastPlayedAt: faker.date.recent().toISOString(),
    isUnlockSession: false,
    emulator: 'RetroArch',
    emulatorVersion: '1.19.1',
    emulatorCore: 'gambatte',
    gameHashId: null,
    isHardcore: true,
  }),
);
