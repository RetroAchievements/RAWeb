import type { AttachmentPickError, AttachmentUploadItem } from '../models';

let lastItemId = 0;

interface AddPickedAttachmentFilesOptions {
  existingFileCount: number;
  queuedFiles: File[];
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
  { existingFileCount, queuedFiles, rules }: AddPickedAttachmentFilesOptions,
): AttachmentPickResult {
  const fileNamePatterns = rules.fileNamePatterns.map((pattern) => new RegExp(pattern, 'i'));
  const batterySavePatterns = rules.batterySaveFileNamePatterns.map(
    (pattern) => new RegExp(pattern, 'i'),
  );
  const archivePatterns = rules.archiveFileNamePatterns.map((pattern) => new RegExp(pattern, 'i'));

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

    // Compare metadata only.
    // The server compares the actual bytes after upload via etag.
    const isAlreadyQueued = queuedFiles.some(
      (queuedFile) =>
        queuedFile.name === file.name &&
        queuedFile.size === file.size &&
        queuedFile.lastModified === file.lastModified,
    );
    if (isAlreadyQueued) {
      return { error: { code: 'file_already_attached', fileName: file.name } };
    }
  }

  if (existingFileCount + queuedFiles.length + pickedFiles.length > rules.maxFiles) {
    return { error: { code: 'file_limit_reached' } };
  }

  return {
    newItems: pickedFiles.map((file) =>
      createUploadItem(file, getAttachmentKind(file.name, archivePatterns, batterySavePatterns)),
    ),
  };
}

function getAttachmentKind(
  fileName: string,
  archivePatterns: RegExp[],
  batterySavePatterns: RegExp[],
): App.Platform.Enums.AttachmentKind {
  if (archivePatterns.some((pattern) => pattern.test(fileName))) {
    return 'archive';
  }

  if (batterySavePatterns.some((pattern) => pattern.test(fileName))) {
    return 'battery_save';
  }

  return 'save_state';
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
