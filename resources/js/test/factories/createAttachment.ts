import { createFactory } from '../createFactory';
import { createEmulator } from './createEmulator';
import { createUser } from './createUser';

export const createAttachment = createFactory<App.Platform.Data.Attachment>((faker) => {
  return {
    id: faker.number.int({ min: 1, max: 100000 }),
    kind: 'save_state',
    fileName: `${faker.word.noun()}.state`,
    sizeBytes: faker.number.int({ min: 1024, max: 157286400 }),
    uploader: createUser(),
    createdAt: faker.date.recent().toISOString(),
    emulator: createEmulator(),
    emulatorVersion: faker.system.semver(),
    emulatorCore: null,
    canDelete: false,
  };
});
