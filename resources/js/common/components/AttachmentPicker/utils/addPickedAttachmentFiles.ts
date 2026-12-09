import type { AttachmentPickError, AttachmentUploadItem } from '../models';

let lastItemId = 0;

interface AddPickedAttachmentFilesOptions {
  /** Files already attached, plus files already in the queue. */
  takenSlotCount: number;
  rules: App.Platform.Data.AttachmentRules;
}

type AttachmentPickResult =
  | { newItems: AttachmentUploadItem[]; error?: undefined }
  | { error: AttachmentPickError; newItems?: undefined };

/**
 * Validates selected files against the upload rules and turns them into new queue items.
 * Rejects the entire batch if any file fails validation.
 */
export function addPickedAttachmentFiles(
  pickedFiles: File[],
  { takenSlotCount, rules }: AddPickedAttachmentFilesOptions,
): AttachmentPickResult {
  const fileNamePatterns = rules.fileNamePatterns.map((pattern) => new RegExp(pattern, 'i'));
  const batterySavePatterns = rules.batterySaveFileNamePatterns.map(
    (pattern) => new RegExp(pattern, 'i'),
  );

  for (const file of pickedFiles) {
    if (!fileNamePatterns.some((pattern) => pattern.test(file.name))) {
      return { error: { code: 'file_type_not_allowed', fileName: file.name } };
    }

    if (file.size === 0) {
      return { error: { code: 'file_empty', fileName: file.name } };
    }

    if (file.size > rules.maxFileSizeBytes) {
      return { error: { code: 'file_too_large', fileName: file.name } };
    }
  }

  if (takenSlotCount + pickedFiles.length > rules.maxFiles) {
    return { error: { code: 'file_limit_reached' } };
  }

  return {
    newItems: pickedFiles.map((file) => {
      const isBatterySave = batterySavePatterns.some((pattern) => pattern.test(file.name));

      return createUploadItem(file, isBatterySave ? 'battery_save' : 'save_state');
    }),
  };
}

function createUploadItem(
  file: File,
  kind: App.Platform.Enums.AttachmentKind,
): AttachmentUploadItem {
  lastItemId += 1;

  return {
    id: `attachment-upload-${lastItemId}`,
    file,
    kind,
    status: 'queued',
    progressPercent: 0,
  };
}
