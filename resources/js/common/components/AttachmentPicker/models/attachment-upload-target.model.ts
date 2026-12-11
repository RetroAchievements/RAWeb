/**
 * Presigned upload destination and pending upload ID returned by the server.
 */
export interface AttachmentUploadTarget {
  uploadId: number;
  uploadUrl: string;
}
