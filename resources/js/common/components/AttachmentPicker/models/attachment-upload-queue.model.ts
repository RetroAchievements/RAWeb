import type { AttachmentPickError } from './attachment-pick-error.model';
import type { AttachmentUploadAnnouncement } from './attachment-upload-announcement.model';
import type { AttachmentUploadItem } from './attachment-upload-item.model';

/**
 * State and actions for managing queued attachment uploads.
 */
export interface AttachmentUploadQueue {
  addFiles: (pickedFiles: File[]) => void;
  announcement: AttachmentUploadAnnouncement | null;
  items: AttachmentUploadItem[];
  pickError: AttachmentPickError | null;
  removeItem: (itemId: string) => void;
  retryItem: (itemId: string) => void;
}
