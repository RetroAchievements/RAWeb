import type { FC } from 'react';
import { useTranslation } from 'react-i18next';
import { LuPaperclip } from 'react-icons/lu';

import {
  BaseTooltip,
  BaseTooltipContent,
  BaseTooltipTrigger,
} from '@/common/components/+vendor/BaseTooltip';

interface TicketAttachmentGlyphProps {
  attachmentKinds: App.Platform.Enums.AttachmentKind[];
  hasTooltip: boolean;
}

const countKeyByKind = {
  save_state: 'saveStateCount',
  battery_save: 'batterySaveCount',
  archive: 'archiveCount',
} as const satisfies Record<App.Platform.Enums.AttachmentKind, string>;

const orderedKinds = Object.keys(countKeyByKind) as App.Platform.Enums.AttachmentKind[];

export const TicketAttachmentGlyph: FC<TicketAttachmentGlyphProps> = ({
  attachmentKinds,
  hasTooltip,
}) => {
  const { t } = useTranslation();

  const attachmentCounts = orderedKinds.flatMap((kind) => {
    const count = attachmentKinds.filter((attachmentKind) => attachmentKind === kind).length;

    return count ? [{ kind, label: t(countKeyByKind[kind], { count }) }] : [];
  });

  const ariaLabel = t('Attached: {{fileCounts}}', {
    fileCounts: attachmentCounts.map((entry) => entry.label).join(', '),
  });

  const glyph = (
    <span
      role="img"
      aria-label={ariaLabel}
      className="relative z-10 flex flex-none items-center justify-center text-neutral-400 before:absolute before:inset-[-0.5em] before:content-[''] light:text-neutral-500"
    >
      <LuPaperclip className="size-4" aria-hidden="true" />
    </span>
  );

  if (!hasTooltip) {
    return glyph;
  }

  return (
    <BaseTooltip>
      <BaseTooltipTrigger asChild>{glyph}</BaseTooltipTrigger>

      <BaseTooltipContent>
        {attachmentCounts.map((entry) => (
          <p key={entry.kind}>{entry.label}</p>
        ))}
      </BaseTooltipContent>
    </BaseTooltip>
  );
};
