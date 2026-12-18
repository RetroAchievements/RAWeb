import { router } from '@inertiajs/react';
import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { route } from 'ziggy-js';

interface Variables {
  ticketId: number;
  attachmentId: number;
}

export function useDeleteTicketAttachmentMutation() {
  return useMutation({
    mutationFn: ({ ticketId, attachmentId }: Variables) =>
      axios.delete(
        route('api.ticket.attachment.destroy', { ticket: ticketId, attachment: attachmentId }),
      ),

    // A non-reporter gets their upload slot back with the file.
    // This means we must reload the `can` perms.
    // Returning the reload keeps the mutation pending until the new props land.
    onSuccess: () =>
      new Promise<void>((resolve) => {
        router.reload({ only: ['attachments', 'can'], onFinish: () => resolve() });
      }),
  });
}
