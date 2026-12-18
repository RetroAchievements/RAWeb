import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { route } from 'ziggy-js';

import type { AttachmentUploadTarget } from '@/common/components/AttachmentPicker/models';

interface Variables {
  ticketId: number;
  payload: {
    fileName: string;
    sizeBytes: number;
  };
}

export function useRequestTicketAttachmentUploadMutation() {
  return useMutation({
    mutationFn: ({ ticketId, payload }: Variables) =>
      axios.post<AttachmentUploadTarget>(
        route('api.ticket.attachment-upload.store', { ticket: ticketId }),
        payload,
      ),
  });
}
