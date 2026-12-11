import { createFactory } from '../createFactory';

export const createAttachmentRules = createFactory<App.Platform.Data.AttachmentRules>(() => {
  return {
    maxFileSizeBytes: 157286400,
    maxFiles: 5,
    uploadUrlLifetimeMinutes: 15,
    fileNamePatterns: ['\\.state\\d*$', '\\.srm$'],
    batterySaveFileNamePatterns: ['\\.srm$'],
    archiveFileNamePatterns: ['\\.zip$'],
  };
});
