import { useEffect, useEffectEvent, useRef, useState } from 'react';

import type {
  AttachmentPickError,
  AttachmentUploadAnnouncement,
  AttachmentUploadErrorCode,
  AttachmentUploadItem,
  AttachmentUploadQueue,
  AttachmentUploadTarget,
} from '../models';
import { addPickedAttachmentFiles } from '../utils/addPickedAttachmentFiles';
import { getAttachmentUploadErrorCode } from '../utils/getAttachmentUploadErrorCode';
import { putAttachmentFile } from '../utils/putAttachmentFile';

interface RequestedUploadTarget extends AttachmentUploadTarget {
  requestedAt: number;
}

interface UseAttachmentUploadQueueProps {
  existingFileCount: number;

  /** Notifies the backend to finalize a completed upload. */
  register: (payload: {
    uploadId: number;
    kind: App.Platform.Enums.AttachmentKind;
  }) => Promise<unknown>;

  /** Requests a presigned upload URL for a file from the backend. */
  requestUpload: (file: File) => Promise<AttachmentUploadTarget>;

  rules: App.Platform.Data.AttachmentRules;

  /** When false, keeps added files queued until the upload target exists (such as a ticket before submission). */
  shouldStartUploads?: boolean;
}

/**
 * Uploads files one at a time as soon as they are added: requests a presigned URL,
 * uploads directly to storage, then registers the attachment. Files added during an upload
 * wait their turn. Call this above any collapsible parent so queued and in-flight uploads
 * survive unmounting the picker.
 */
export function useAttachmentUploadQueue({
  existingFileCount,
  register,
  requestUpload,
  rules,
  shouldStartUploads = true,
}: UseAttachmentUploadQueueProps): AttachmentUploadQueue {
  const [items, setItems] = useState<AttachmentUploadItem[]>([]);
  const [pickError, setPickError] = useState<AttachmentPickError | null>(null);
  const [announcement, setAnnouncement] = useState<AttachmentUploadAnnouncement | null>(null);

  // Reuse a file's presigned URL on retry while it is still valid so retries do not consume a second slot.
  const uploadTargetsRef = useRef(new Map<File, RequestedUploadTarget>());

  const abortControllersRef = useRef(new Map<string, AbortController>());
  useEffect(() => {
    const abortControllers = abortControllersRef.current;

    return () => {
      for (const abortController of abortControllers.values()) {
        abortController.abort();
      }
    };
  }, []);

  const updateItem = (itemId: string, changes: Partial<AttachmentUploadItem>) => {
    setItems((previous) =>
      previous.map((item) => (item.id === itemId ? { ...item, ...changes } : item)),
    );
  };

  const getUploadTarget = async (file: File): Promise<RequestedUploadTarget> => {
    const existingTarget = uploadTargetsRef.current.get(file);
    const lifetimeMs = rules.uploadUrlLifetimeMinutes * 60 * 1000;

    if (existingTarget && Date.now() - existingTarget.requestedAt < lifetimeMs) {
      return existingTarget;
    }

    // Timestamp before the request so we never overestimate the URL's remaining lifetime.
    const requestedAt = Date.now();
    const target = { ...(await requestUpload(file)), requestedAt };
    uploadTargetsRef.current.set(file, target);

    return target;
  };

  const failItem = (item: AttachmentUploadItem, errorCode: AttachmentUploadErrorCode) => {
    updateItem(item.id, { status: 'failed', errorCode });
    setAnnouncement({ type: 'failed', fileName: item.file.name, errorCode });
  };

  const uploadItem = async (item: AttachmentUploadItem, signal: AbortSignal) => {
    updateItem(item.id, { status: 'uploading', progressPercent: 0, errorCode: undefined });
    setAnnouncement({ type: 'uploading', fileName: item.file.name });

    let target: RequestedUploadTarget;
    try {
      target = await getUploadTarget(item.file);
    } catch (error) {
      if (!signal.aborted) {
        failItem(item, getAttachmentUploadErrorCode(error, 'request_failed'));
      }

      return;
    }

    // The file was removed while its upload URL was being requested.
    if (signal.aborted) {
      uploadTargetsRef.current.delete(item.file);

      return;
    }

    try {
      await putAttachmentFile(target.uploadUrl, item.file, {
        signal,
        onProgress: (loadedBytes) => {
          updateItem(item.id, {
            progressPercent: Math.round((loadedBytes / item.file.size) * 100),
          });
        },
      });
    } catch {
      if (!signal.aborted) {
        failItem(item, 'upload_failed');
      }

      return;
    }

    updateItem(item.id, { status: 'registering' });

    try {
      await register({ uploadId: target.uploadId, kind: item.kind });
    } catch (error) {
      failItem(item, getAttachmentUploadErrorCode(error, 'request_failed'));

      return;
    }

    uploadTargetsRef.current.delete(item.file);
    setItems((previous) => previous.filter((previousItem) => previousItem.id !== item.id));
    setAnnouncement({ type: 'added', fileName: item.file.name });
  };

  // Reads the latest render's items and callbacks to mitigate the possibility of using a stale callback.
  const startNextUpload = useEffectEvent(async () => {
    const item = findNextItemToUpload(items);
    if (!item) {
      return;
    }

    const abortController = new AbortController();
    abortControllersRef.current.set(item.id, abortController);

    await uploadItem(item, abortController.signal);

    abortControllersRef.current.delete(item.id);
  });

  const nextItemId = shouldStartUploads ? findNextItemToUpload(items)?.id : undefined;
  useEffect(() => {
    void startNextUpload();
  }, [nextItemId]);

  const addFiles = (pickedFiles: File[]) => {
    const result = addPickedAttachmentFiles(pickedFiles, {
      existingFileCount,
      rules,
      queuedFiles: items.map((item) => item.file),
    });
    if (result.error) {
      setPickError(result.error);

      return;
    }

    setPickError(null);
    setItems((previous) => [...previous, ...result.newItems]);
  };

  const removeItem = (itemId: string) => {
    abortControllersRef.current.get(itemId)?.abort();

    const removedItem = items.find((item) => item.id === itemId);
    if (removedItem) {
      uploadTargetsRef.current.delete(removedItem.file);
    }

    setItems((previous) => previous.filter((item) => item.id !== itemId));
    setPickError(null);
    setAnnouncement(null);
  };

  const retryItem = (itemId: string) => {
    if (items.some((item) => item.id === itemId && item.status === 'failed')) {
      updateItem(itemId, { status: 'queued', errorCode: undefined });
    }
  };

  return {
    addFiles,
    announcement,
    items,
    pickError,
    removeItem,
    retryItem,
  };
}

function findNextItemToUpload(items: AttachmentUploadItem[]): AttachmentUploadItem | undefined {
  const isAnyItemInFlight = items.some(
    (item) => item.status === 'uploading' || item.status === 'registering',
  );
  if (isAnyItemInFlight) {
    return undefined;
  }

  return items.find((item) => item.status === 'queued');
}
