import { router } from '@inertiajs/react';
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

    // Uploading an attachment can reopen the ticket, therefore we'll reload all page props rather
    // than only the attachment list. Returning the reload keeps the mutation pending until the new props land.
    onSuccess: () =>
      new Promise<void>((resolve) => {
        router.reload({ onFinish: () => resolve() });
      }),
  });
}
