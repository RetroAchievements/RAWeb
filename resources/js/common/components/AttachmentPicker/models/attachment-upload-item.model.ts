import type { AttachmentUploadErrorCode } from './attachment-upload-error-code.model';

/**
 * A file queued for upload in the attachment picker.
 */
export interface AttachmentUploadItem {
  id: string;
  file: File;
  kind: App.Platform.Enums.AttachmentKind;
  status: 'queued' | 'uploading' | 'registering' | 'failed';
  progressPercent: number;

  errorCode?: AttachmentUploadErrorCode;
}
