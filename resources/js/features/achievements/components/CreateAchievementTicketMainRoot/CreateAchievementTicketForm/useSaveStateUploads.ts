import { useEffect, useEffectEvent, useState } from 'react';

import { usePageProps } from '@/common/hooks/usePageProps';
import { useTicketAttachmentUploadQueue } from '@/common/hooks/useTicketAttachmentUploadQueue';

interface UseSaveStateUploadsProps {
  createdTicket: { ticketId: number; canCreateAttachments: boolean } | undefined;
  emulatorName: string | undefined;
}

export function useSaveStateUploads({ createdTicket, emulatorName }: UseSaveStateUploadsProps) {
  const {
    attachmentRules,
    can,
    emulators,
    rapFileEmulatorIds,
    savSaveStateAttachmentRules,
    savSaveStateEmulatorIds,
  } = usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();

  const pickedEmulator = emulators.find((emulator) => emulator.name === emulatorName);

  // Tickets from emulators that cannot debug triggers start quarantined and cannot accept attachments.
  const shouldShowSaveStatesField =
    !!can.createTicketAttachments && !!pickedEmulator?.canDebugTriggers;
  const shouldAskForRapFile = !!pickedEmulator && rapFileEmulatorIds.includes(pickedEmulator.id);
  const isSavSaveStateEmulator =
    !!pickedEmulator && savSaveStateEmulatorIds.includes(pickedEmulator.id);
  const rules = isSavSaveStateEmulator ? savSaveStateAttachmentRules : attachmentRules;

  const [uploadedFileCount, setUploadedFileCount] = useState(0);

  // Hold picked files until the ticket exists. Every attachment must belong to a ticket.
  const canCreatedTicketAcceptAttachments = !!createdTicket?.canCreateAttachments;
  const uploadQueue = useTicketAttachmentUploadQueue({
    existingFileCount: uploadedFileCount,
    rules,
    ticketId: canCreatedTicketAcceptAttachments ? createdTicket?.ticketId : undefined,
    onRegistered: async () => setUploadedFileCount((count) => count + 1),
    shouldSkipAlreadyAttachedFiles: true,
  });

  // File rules depend on the selected emulator.
  // Clear any files picked for the previous emulator.
  const clearPickedFiles = useEffectEvent(() => {
    for (const item of uploadQueue.items) {
      uploadQueue.removeItem(item.id);
    }
  });

  useEffect(() => {
    clearPickedFiles();
  }, [emulatorName]);

  return {
    rules,
    shouldAskForRapFile,
    shouldShowSaveStatesField,
    uploadQueue,
    hasPendingUploads: canCreatedTicketAcceptAttachments && uploadQueue.items.length > 0,
  };
}
