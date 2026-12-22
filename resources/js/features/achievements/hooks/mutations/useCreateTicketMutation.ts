import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { route } from 'ziggy-js';

interface Variables {
  payload: {
    ticketableModel: 'achievement' | 'leaderboard';
    ticketableId: number;
    mode: 'hardcore' | 'casual';
    issue: App.Community.Enums.TicketType;
    description: string;
    emulator: string | null;
    emulatorVersion: string | null;
    gameHashId: number | null;
    playerSessionId: number | null;

    core?: string;
    extra?: string | Record<string, string>;
  };
}

export function useCreateTicketMutation() {
  return useMutation({
    mutationFn: ({ payload }: Variables) =>
      axios.post<{ message: string; ticketId: number; canCreateAttachments: boolean }>(
        route('api.ticket.store'),
        payload,
      ),
  });
}
