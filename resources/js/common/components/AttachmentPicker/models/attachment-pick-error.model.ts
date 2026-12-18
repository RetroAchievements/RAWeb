import type { AttachmentUploadErrorCode } from './attachment-upload-error-code.model';

export interface AttachmentPickError {
  code: AttachmentUploadErrorCode;

  fileName?: string;
}
