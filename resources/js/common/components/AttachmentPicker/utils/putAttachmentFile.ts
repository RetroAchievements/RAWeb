import axios from 'axios';

interface PutAttachmentFileOptions {
  onProgress: (loadedBytes: number) => void;
  signal: AbortSignal;
}

/**
 * Uploads a file directly to object storage via a presigned PUT URL, bypassing the app server.
 */
export function putAttachmentFile(
  uploadUrl: string,
  file: File,
  { onProgress, signal }: PutAttachmentFileOptions,
) {
  return axios.put(uploadUrl, file, {
    signal,
    headers: { 'Content-Type': 'application/octet-stream' },
    onUploadProgress: (event) => onProgress(event.loaded),
  });
}
