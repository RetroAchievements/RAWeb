import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { route } from 'ziggy-js';

interface Variables {
  ticketId: number;
  payload: { uploadId: number; kind: App.Platform.Enums.AttachmentKind };
}

export function useRegisterTicketAttachmentMutation() {
  return useMutation({
    mutationFn: ({ ticketId, payload }: Variables) =>
      axios.post(route('api.ticket.attachment.store', { ticket: ticketId }), payload),
  });
}
