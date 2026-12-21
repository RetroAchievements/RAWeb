import { useAttachmentUploadQueue } from '@/common/components/AttachmentPicker/hooks/useAttachmentUploadQueue';
import type { AttachmentUploadQueue } from '@/common/components/AttachmentPicker/models';

import { useRegisterTicketAttachmentMutation } from './mutations/useRegisterTicketAttachmentMutation';
import { useRequestTicketAttachmentUploadMutation } from './mutations/useRequestTicketAttachmentUploadMutation';

interface UseTicketAttachmentUploadQueueProps {
  existingFileCount: number;
  rules: App.Platform.Data.AttachmentRules;
  ticketId: number | undefined;

  onRegistered?: () => Promise<void>;
}

export function useTicketAttachmentUploadQueue({
  existingFileCount,
  onRegistered,
  rules,
  ticketId,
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
      await registerMutation.mutateAsync({ ticketId: ticketId!, payload });
      await onRegistered?.();
    },
  });
}
