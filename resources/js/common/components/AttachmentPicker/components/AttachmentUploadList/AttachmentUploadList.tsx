import { useReducedMotion } from 'motion/react';
import * as m from 'motion/react-m';
import type { FC } from 'react';
import { useTranslation } from 'react-i18next';
import { LuLoaderCircle, LuX } from 'react-icons/lu';

import { BaseButton } from '@/common/components/+vendor/BaseButton';
import { BaseProgress } from '@/common/components/+vendor/BaseProgress';
import { formatFileSize } from '@/common/utils/formatFileSize';
import { getAttachmentKindLabel } from '@/common/utils/getAttachmentKindLabel';

import type { AttachmentUploadItem } from '../../models';
import { attachmentMotion } from '../../utils/attachmentMotion';
import { canRetryAttachmentUpload } from '../../utils/canRetryAttachmentUpload';
import { AttachmentUploadErrorMessage } from '../AttachmentUploadErrorMessage';

interface AttachmentUploadListProps {
  items: AttachmentUploadItem[];
  mountedItemIds: ReadonlySet<string>;
  onRemove: (itemId: string) => void;
  onRetry: (itemId: string) => void;
  rules: App.Platform.Data.AttachmentRules;
}

export const AttachmentUploadList: FC<AttachmentUploadListProps> = ({
  items,
  mountedItemIds,
  onRemove,
  onRetry,
  rules,
}) => {
  const doesPreferReducedMotion = useReducedMotion();

  return (
    <ul className="flex flex-col gap-2 p-3">
      {items.map((item) => (
        <AttachmentUploadCard
          key={item.id}
          doesPreferReducedMotion={!!doesPreferReducedMotion}
          item={item}
          onRemove={onRemove}
          onRetry={onRetry}
          rules={rules}
          shouldClickIn={!doesPreferReducedMotion && !mountedItemIds.has(item.id)}
        />
      ))}
    </ul>
  );
};

interface AttachmentUploadCardProps {
  doesPreferReducedMotion: boolean;
  item: AttachmentUploadItem;
  onRemove: (itemId: string) => void;
  onRetry: (itemId: string) => void;
  rules: App.Platform.Data.AttachmentRules;
  shouldClickIn: boolean;
}

const AttachmentUploadCard: FC<AttachmentUploadCardProps> = ({
  doesPreferReducedMotion,
  item,
  onRemove,
  onRetry,
  rules,
  shouldClickIn,
}) => {
  const { i18n, t } = useTranslation();

  const isItemInFlight = item.status === 'uploading' || item.status === 'registering';
  const isItemRegistering = item.status === 'registering';
  const isItemFailed = item.status === 'failed';
  const canRetry = isItemFailed && canRetryAttachmentUpload(item.errorCode);

  return (
    <m.li
      variants={{
        lifted: { y: attachmentMotion.clickIn.keyframes[0] },
        settled: {
          y: shouldClickIn ? attachmentMotion.clickIn.keyframes : 0,
          transition: attachmentMotion.clickIn.transition,
        },
      }}
      initial={shouldClickIn ? 'lifted' : false}
      animate="settled"
    >
      <m.div
        variants={{
          shown: { x: 0 },
          failed: {
            x: doesPreferReducedMotion ? 0 : attachmentMotion.shake.keyframes,
            transition: attachmentMotion.shake.transition,
          },
        }}
        initial={false}
        animate={isItemFailed ? 'failed' : 'shown'}
        className="relative flex items-center gap-2.5 overflow-hidden rounded-md bg-neutral-800 py-2 pr-3 pl-2 light:bg-neutral-100"
      >
        {isItemInFlight ? (
          <BaseProgress
            aria-label={t('Upload progress for {{fileName}}', { fileName: item.file.name })}
            className="absolute inset-0 isolate h-full rounded-none bg-transparent light:bg-transparent"
            segments={[{ value: item.progressPercent, className: 'bg-link/15' }]}
          />
        ) : null}

        {isItemRegistering ? (
          <span
            aria-hidden={true}
            className="relative flex size-7 flex-none items-center justify-center text-link"
          >
            <LuLoaderCircle className="size-4 motion-safe:animate-spin" />
          </span>
        ) : (
          <BaseButton
            type="button"
            variant="ghost"
            size="icon"
            className="relative size-7 flex-none rounded-full text-neutral-400 hover:bg-neutral-700 light:text-neutral-500 light:hover:bg-neutral-200"
            aria-label={t('Remove {{fileName}}', { fileName: item.file.name })}
            onClick={() => onRemove(item.id)}
          >
            <LuX className="size-4" aria-hidden={true} />
          </BaseButton>
        )}

        <div className="relative flex min-w-0 grow flex-col gap-0.5">
          <p
            className="truncate text-sm text-neutral-100 light:text-neutral-900"
            title={item.file.name}
          >
            {item.file.name}
          </p>

          {isItemFailed && item.errorCode ? (
            <p className="truncate text-2xs text-red-500">
              <AttachmentUploadErrorMessage errorCode={item.errorCode} rules={rules} />
            </p>
          ) : (
            <p className="text-2xs text-neutral-400 light:text-neutral-600">
              {getAttachmentKindLabel(item.kind, t)}
              <span aria-hidden={true}>{' · '}</span>
              {formatFileSize(item.file.size, i18n.language)}
            </p>
          )}
        </div>

        {isItemInFlight ? (
          <span
            aria-hidden={true}
            className="relative min-w-[4ch] text-right text-xs text-neutral-400 tabular-nums light:text-neutral-600"
          >
            {`${Math.round(item.progressPercent)}%`}
          </span>
        ) : null}

        {canRetry ? (
          <BaseButton type="button" size="sm" variant="secondary" onClick={() => onRetry(item.id)}>
            {t('Retry')}
          </BaseButton>
        ) : null}
      </m.div>
    </m.li>
  );
};
