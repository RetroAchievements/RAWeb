import { isAxiosError } from 'axios';

import type { AttachmentUploadErrorCode } from '../models';

const SERVER_ERROR_CODES: AttachmentUploadErrorCode[] = [
  'file_already_attached',
  'file_empty',
  'file_limit_reached',
  'file_too_large',
  'upload_expired',
  'upload_missing',
];

/**
 * Extracts a known machine-readable error code from an upload endpoint response,
 * falling back to the given code for unexpected or network failures.
 */
export function getAttachmentUploadErrorCode(
  error: unknown,
  fallback: AttachmentUploadErrorCode,
): AttachmentUploadErrorCode {
  if (!isAxiosError<{ error?: unknown }>(error)) {
    return fallback;
  }

  const serverCode = error.response?.data?.error;

  return SERVER_ERROR_CODES.find((code) => code === serverCode) ?? fallback;
}
