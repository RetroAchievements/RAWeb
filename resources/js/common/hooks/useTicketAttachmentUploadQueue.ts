import { useAttachmentUploadQueue } from '@/common/components/AttachmentPicker/hooks/useAttachmentUploadQueue';
import type { AttachmentUploadQueue } from '@/common/components/AttachmentPicker/models';
import { getAttachmentUploadErrorCode } from '@/common/components/AttachmentPicker/utils/getAttachmentUploadErrorCode';

import { useRegisterTicketAttachmentMutation } from './mutations/useRegisterTicketAttachmentMutation';
import { useRequestTicketAttachmentUploadMutation } from './mutations/useRequestTicketAttachmentUploadMutation';

interface UseTicketAttachmentUploadQueueProps {
  existingFileCount: number;
  rules: App.Platform.Data.AttachmentRules;
  ticketId: number | undefined;

  onRegistered?: () => Promise<void>;

  /** When truthy, drops a file from the queue if the ticket already has the same bytes. */
  shouldSkipAlreadyAttachedFiles?: boolean;
}

export function useTicketAttachmentUploadQueue({
  existingFileCount,
  onRegistered,
  rules,
  ticketId,
  shouldSkipAlreadyAttachedFiles = false,
}: UseTicketAttachmentUploadQueueProps): AttachmentUploadQueue {
  const requestUploadMutation = useRequestTicketAttachmentUploadMutation();
  const registerMutation = useRegisterTicketAttachmentMutation();

  return useAttachmentUploadQueue({
    existingFileCount,
    rules,
    shouldStartUploads: ticketId !== undefined,
    requestUpload: async (file) => {
      const { data } = await requestUploadMutation.mutateAsync({
        ticketId: ticketId!,
        payload: { fileName: file.name, sizeBytes: file.size },
      });

      return data;
    },
    register: async (payload) => {
      try {
        await registerMutation.mutateAsync({ ticketId: ticketId!, payload });
      } catch (error) {
        if (
          shouldSkipAlreadyAttachedFiles &&
          getAttachmentUploadErrorCode(error, 'request_failed') === 'file_already_attached'
        ) {
          return;
        }

        throw error;
      }

      await onRegistered?.();
    },
  });
}
