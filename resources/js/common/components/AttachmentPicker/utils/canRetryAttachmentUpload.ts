import type { AttachmentUploadErrorCode } from '../models';

const FINAL_ERROR_CODES: AttachmentUploadErrorCode[] = [
  'file_already_attached',
  'file_empty',
  'file_too_large',
];

export function canRetryAttachmentUpload(
  errorCode: AttachmentUploadErrorCode | undefined,
): boolean {
  return !errorCode || !FINAL_ERROR_CODES.includes(errorCode);
}
