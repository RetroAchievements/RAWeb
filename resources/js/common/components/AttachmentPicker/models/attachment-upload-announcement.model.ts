import type { AttachmentUploadErrorCode } from './attachment-upload-error-code.model';

export type AttachmentUploadAnnouncement =
  | { type: 'uploading'; fileName: string }
  | { type: 'added'; fileName: string }
  | { type: 'failed'; fileName: string; errorCode: AttachmentUploadErrorCode };
