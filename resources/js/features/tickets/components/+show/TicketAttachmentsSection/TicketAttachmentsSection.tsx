import type { TFunction } from 'i18next';
import type { TargetAndTransition } from 'motion/react';
import { AnimatePresence, useReducedMotion } from 'motion/react';
import * as m from 'motion/react-m';
import { type FC, type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { LuLoaderCircle, LuPaperclip, LuX } from 'react-icons/lu';
import { route } from 'ziggy-js';

import { BaseButton } from '@/common/components/+vendor/BaseButton';
import { toastMessage } from '@/common/components/+vendor/BaseToaster';
import { AttachmentPicker } from '@/common/components/AttachmentPicker';
import { useAttachmentUploadQueue } from '@/common/components/AttachmentPicker/hooks/useAttachmentUploadQueue';
import { attachmentMotion } from '@/common/components/AttachmentPicker/utils/attachmentMotion';
import { useFormatDate } from '@/common/hooks/useFormatDate';
import { usePageProps } from '@/common/hooks/usePageProps';
import { cn } from '@/common/utils/cn';
import { formatFileSize } from '@/common/utils/formatFileSize';
import { getAttachmentKindLabel } from '@/common/utils/getAttachmentKindLabel';
import { getIsTicketStateOpen } from '@/common/utils/getIsTicketStateOpen';

import { useDeleteTicketAttachmentMutation } from '../../../hooks/mutations/useDeleteTicketAttachmentMutation';
import { useRegisterTicketAttachmentMutation } from '../../../hooks/mutations/useRegisterTicketAttachmentMutation';
import { useRequestTicketAttachmentUploadMutation } from '../../../hooks/mutations/useRequestTicketAttachmentUploadMutation';
import { TicketCollapsibleSection } from '../../TicketCollapsibleSection';
import { TicketUserValue } from '../../TicketUserValue';

/**
 * Matches the gap-4 that TicketCollapsibleSection puts between its children.
 */
const SECTION_GAP_PX = 16;

export const TicketAttachmentsSection: FC = () => {
  const { attachmentRules, attachments, auth, can, isViewerReporter, shouldAskForRapFile, ticket } =
    usePageProps<App.Platform.Data.TicketShowPageProps>();
  const { t } = useTranslation();

  const requestUploadMutation = useRequestTicketAttachmentUploadMutation();
  const registerMutation = useRegisterTicketAttachmentMutation();

  const fileCount = attachments.length;

  // Only reporters share the ticket-wide attachment cap. Non-reporters get a personal limit of 1,
  // and once they upload a file, the back-end disables createTicketAttachments for their account.
  const existingAttachmentCount = isViewerReporter ? fileCount : 0;

  // Keep queue state above the collapsible section so collapsing it preserves queued and in-progress uploads.
  const uploadQueue = useAttachmentUploadQueue({
    existingFileCount: existingAttachmentCount,
    rules: attachmentRules,
    requestUpload: async (file) => {
      const { data } = await requestUploadMutation.mutateAsync({
        ticketId: ticket.id,
        payload: { fileName: file.name, sizeBytes: file.size },
      });

      return data;
    },
    register: (payload) => registerMutation.mutateAsync({ ticketId: ticket.id, payload }),
  });

  if (!fileCount && !can.createTicketAttachments) {
    return null;
  }

  const limitMessage = getAttachmentLimitMessage({
    attachments,
    canCreateAttachments: !!can.createTicketAttachments,
    isViewerReporter,
    maxFiles: attachmentRules.maxFiles,
    t,
    ticket,
    viewerDisplayName: auth?.user.displayName,
  });

  return (
    <TicketCollapsibleSection
      Icon={LuPaperclip}
      label={fileCount ? t('Save states ({{val, number}})', { val: fileCount }) : t('Save states')}
      className={cn(
        'rounded-lg border border-neutral-700 bg-embed',
        'light:border-neutral-200 light:bg-white',
      )}
    >
      <AttachmentList attachments={attachments} />

      <AttachmentPickerSlot isShown={!!can.createTicketAttachments}>
        <AttachmentPicker
          queue={uploadQueue}
          rules={attachmentRules}
          shouldAskForRapFile={shouldAskForRapFile}
        />
      </AttachmentPickerSlot>

      <AttachmentLimitNotice message={limitMessage} />
    </TicketCollapsibleSection>
  );
};

interface AttachmentPickerSlotProps {
  children: ReactNode;
  isShown: boolean;
}

const AttachmentPickerSlot: FC<AttachmentPickerSlotProps> = ({ children, isShown }) => {
  const doesPreferReducedMotion = useReducedMotion();

  const [hasBeenHidden, setHasBeenHidden] = useState(!isShown);
  if (!isShown && !hasBeenHidden) {
    setHasBeenHidden(true);
  }

  const gapCancel = { marginTop: -SECTION_GAP_PX };

  return (
    <AnimatePresence>
      {isShown ? (
        <m.div
          key="attachment-picker"
          variants={buildOpeningVariants({ doesPreferReducedMotion, gapCancel })}
          initial={hasBeenHidden ? 'closed' : false}
          animate="open"
          exit={buildLeavingTarget({ doesPreferReducedMotion, gapCancel })}
        >
          {children}
        </m.div>
      ) : null}
    </AnimatePresence>
  );
};

interface AttachmentListProps {
  attachments: App.Platform.Data.Attachment[];
}

const AttachmentList: FC<AttachmentListProps> = ({ attachments }) => {
  const doesPreferReducedMotion = useReducedMotion();

  const fileCount = attachments.length;

  const [hasListBeenEmpty, setHasListBeenEmpty] = useState(fileCount === 0);
  if (fileCount === 0 && !hasListBeenEmpty) {
    setHasListBeenEmpty(true);
  }

  return (
    <AnimatePresence initial={false}>
      {fileCount ? (
        <m.div
          key="attachment-list"
          initial={doesPreferReducedMotion ? false : { marginBottom: -SECTION_GAP_PX }}
          animate={{ marginBottom: 0 }}
          transition={{ duration: 0.22, ease: attachmentMotion.ease }}
          exit={buildLeavingTarget({
            doesPreferReducedMotion,
            gapCancel: { marginBottom: -SECTION_GAP_PX },
          })}
        >
          <ul className="flex flex-col gap-2">
            <AnimatePresence initial={hasListBeenEmpty}>
              {attachments.map((attachment, index) => (
                <AttachmentItem
                  key={attachment.id}
                  attachment={attachment}
                  hasRowAbove={index > 0}
                />
              ))}
            </AnimatePresence>
          </ul>
        </m.div>
      ) : null}
    </AnimatePresence>
  );
};

interface AttachmentLimitNoticeProps {
  message: string | null;
}

const AttachmentLimitNotice: FC<AttachmentLimitNoticeProps> = ({ message }) => {
  const doesPreferReducedMotion = useReducedMotion();

  const gapCancel = { marginTop: -SECTION_GAP_PX };

  return (
    <AnimatePresence initial={false}>
      {message ? (
        <m.p
          key="attachment-limit-notice"
          variants={buildOpeningVariants({ doesPreferReducedMotion, gapCancel })}
          initial="closed"
          animate="open"
          exit={buildLeavingTarget({ doesPreferReducedMotion, gapCancel })}
          className="text-xs text-neutral-400 light:text-neutral-600"
        >
          {message}
        </m.p>
      ) : null}
    </AnimatePresence>
  );
};

interface AttachmentItemProps {
  attachment: App.Platform.Data.Attachment;
  hasRowAbove: boolean;
}

const AttachmentItem: FC<AttachmentItemProps> = ({ attachment, hasRowAbove }) => {
  const { i18n, t } = useTranslation();
  const { formatDate } = useFormatDate();

  const doesPreferReducedMotion = useReducedMotion();

  const downloadUrl = route('attachment.download', { attachment: attachment.id });
  const shouldShowEmulator = attachment.kind === 'save_state' || attachment.kind === 'archive';

  const opening = buildOpeningVariants({
    doesPreferReducedMotion,
    gapCancel: hasRowAbove ? { marginTop: -8 } : {},
  });

  return (
    <m.li
      variants={{
        entering: { ...opening.closed, y: doesPreferReducedMotion ? 0 : 6 },
        settled: { ...opening.open, y: 0 },
        leaving: buildLeavingTarget({
          doesPreferReducedMotion,
          gapCancel: { marginTop: -8 },
          shouldShrink: true,
        }),
      }}
      initial="entering"
      animate="settled"
      exit="leaving"
      style={{ originX: 1 }}
    >
      <div className="relative isolate flex items-center gap-2.5 rounded-md bg-neutral-800 px-3 py-2 light:bg-neutral-100">
        <m.span
          aria-hidden={true}
          variants={{
            entering: { opacity: 1 },
            settled: {
              opacity: 0,
              transition: { duration: 0.6, delay: 0.3, ease: attachmentMotion.ease },
            },
          }}
          className="pointer-events-none absolute inset-0 -z-10 rounded-md bg-link/10"
        />

        <div className="flex min-w-0 grow flex-col gap-0.5">
          <a href={downloadUrl} className="max-w-full self-start truncate text-sm">
            {attachment.fileName}
          </a>

          <p className="flex flex-col text-2xs text-neutral-400 sm:flex-row sm:flex-wrap sm:gap-x-1.5 light:text-neutral-600">
            <span>{getAttachmentKindLabel(attachment.kind, t)}</span>

            <span>
              <span aria-hidden={true} className="hidden sm:mr-1.5 sm:inline">
                {'·'}
              </span>
              {formatFileSize(attachment.sizeBytes, i18n.language)}
            </span>

            {shouldShowEmulator ? (
              <span>
                <span aria-hidden={true} className="hidden sm:mr-1.5 sm:inline">
                  {'·'}
                </span>
                {formatEmulatorSummary(attachment, t)}
              </span>
            ) : null}
          </p>
        </div>

        <div className="flex flex-none flex-col items-end gap-0.5 text-2xs text-neutral-400 light:text-neutral-600">
          <TicketUserValue user={attachment.uploader} variant="quiet" />
          <span suppressHydrationWarning={true}>{formatDate(attachment.createdAt, 'll')}</span>
        </div>

        {attachment.canDelete ? <DeleteAttachmentButton attachment={attachment} /> : null}
      </div>
    </m.li>
  );
};

interface DeleteAttachmentButtonProps {
  attachment: App.Platform.Data.Attachment;
}

const DeleteAttachmentButton: FC<DeleteAttachmentButtonProps> = ({ attachment }) => {
  const { ticket } = usePageProps<App.Platform.Data.TicketShowPageProps>();
  const { t } = useTranslation();

  const mutation = useDeleteTicketAttachmentMutation();

  const isDeleting = mutation.isPending || mutation.isSuccess;

  return (
    <BaseButton
      type="button"
      variant="ghost"
      size="icon"
      className="size-7 flex-none rounded-full text-neutral-400 hover:bg-neutral-700 light:text-neutral-500 light:hover:bg-neutral-200"
      aria-label={t('Delete {{fileName}}', { fileName: attachment.fileName })}
      disabled={isDeleting}
      onClick={() => {
        toastMessage.promise(
          mutation.mutateAsync({ ticketId: ticket.id, attachmentId: attachment.id }),
          {
            loading: t('Deleting...'),
            success: t('Deleted!'),
            error: t('Something went wrong.'),
          },
        );
      }}
    >
      {isDeleting ? (
        <LuLoaderCircle className="size-4 motion-safe:animate-spin" aria-hidden={true} />
      ) : (
        <LuX className="size-4" aria-hidden={true} />
      )}
    </BaseButton>
  );
};

interface AttachmentLimitMessageOptions {
  attachments: App.Platform.Data.Attachment[];
  canCreateAttachments: boolean;
  isViewerReporter: boolean;
  maxFiles: number;
  t: TFunction;
  ticket: App.Platform.Data.TicketListEntry;
  viewerDisplayName: string | undefined;
}

function getAttachmentLimitMessage({
  attachments,
  canCreateAttachments,
  isViewerReporter,
  maxFiles,
  t,
  ticket,
  viewerDisplayName,
}: AttachmentLimitMessageOptions): string | null {
  if (canCreateAttachments || !viewerDisplayName || !getIsTicketStateOpen(ticket.state)) {
    return null;
  }

  if (isViewerReporter && attachments.length >= maxFiles) {
    return t('This ticket has the maximum of {{val, number}} files.', { val: maxFiles });
  }

  const hasViewerUploaded = attachments.some(
    (attachment) => attachment.uploader?.displayName === viewerDisplayName,
  );

  if (!isViewerReporter && hasViewerUploaded) {
    return t('Only the reporter can add more files.');
  }

  return null;
}

function formatEmulatorSummary(attachment: App.Platform.Data.Attachment, t: TFunction): string {
  if (!attachment.emulator) {
    return t('Unknown emulator');
  }

  const emulatorLabel = [attachment.emulator.name, attachment.emulatorVersion]
    .filter(Boolean)
    .join(' ');

  return t('Last played on {{emulator}}', {
    emulator: attachment.emulatorCore
      ? `${emulatorLabel} (${attachment.emulatorCore})`
      : emulatorLabel,
  });
}

interface LeavingTargetOptions {
  doesPreferReducedMotion: boolean | null;

  /**
   * Offsets the parent's flex gap, which would otherwise vanish in one frame
   * when the element unmounts.
   */
  gapCancel: { marginTop?: number; marginBottom?: number };

  shouldShrink?: boolean;
}

/**
 * Fades an element out while it closes the space it took up.
 * We want whatever sits below the thing to slide up instead of
 * skipping around, which may feel disorienting to the user.
 */
function buildLeavingTarget({
  doesPreferReducedMotion,
  gapCancel,
  shouldShrink = false,
}: LeavingTargetOptions): TargetAndTransition {
  if (doesPreferReducedMotion) {
    return { opacity: 0, transition: { duration: 0.15, ease: attachmentMotion.ease } };
  }

  return {
    opacity: 0,
    ...(shouldShrink && { scale: 0.96, filter: 'blur(2px)' }),
    height: 0,
    overflow: 'hidden',
    ...gapCancel,
    transition: { duration: 0.2, ease: attachmentMotion.ease },
  };
}

interface OpeningVariantsOptions {
  doesPreferReducedMotion: boolean | null;

  /**
   * Offsets the parent's flex gap, which would otherwise appear in one frame
   * when the element mounts.
   */
  gapCancel: { marginTop?: number; marginBottom?: number };
}

/**
 * Opens the space for an element, then fades it in. This avoids the 1 frame
 * pop on animations that is otherwise disorienting.
 *
 * Animated elements must have no vertical padding of their own, since the
 * height measured at the start would leave it out.
 */
function buildOpeningVariants({ doesPreferReducedMotion, gapCancel }: OpeningVariantsOptions): {
  closed: TargetAndTransition;
  open: TargetAndTransition;
} {
  if (doesPreferReducedMotion) {
    return {
      closed: { opacity: 0 },
      open: { opacity: 1, transition: { duration: 0.15, ease: attachmentMotion.ease } },
    };
  }

  const expand = { duration: 0.22, ease: attachmentMotion.ease };

  return {
    closed: { opacity: 0, height: 0, overflow: 'hidden', ...gapCancel },
    open: {
      opacity: 1,
      height: 'auto',
      marginTop: 0,
      marginBottom: 0,
      transition: {
        default: { duration: 0.2, delay: 0.06, ease: attachmentMotion.ease },
        height: expand,
        marginTop: expand,
        marginBottom: expand,
      },
      transitionEnd: { overflow: 'visible' },
    },
  };
}
