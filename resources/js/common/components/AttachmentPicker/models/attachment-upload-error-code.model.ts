/**
 * Known upload error codes, combining backend API responses with client-side
 * validation and network failures.
 */
export type AttachmentUploadErrorCode =
  | 'file_already_attached'
  | 'file_empty'
  | 'file_limit_reached'
  | 'file_too_large'
  | 'file_type_not_allowed'
  | 'request_failed'
  | 'upload_expired'
  | 'upload_failed'
  | 'upload_missing';
