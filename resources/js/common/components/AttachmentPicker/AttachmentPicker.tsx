import { type FC, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { LuPlus } from 'react-icons/lu';

import { BaseButton } from '@/common/components/+vendor/BaseButton';
import { cn } from '@/common/utils/cn';

import { AttachmentDropZone } from './components/AttachmentDropZone';
import { AttachmentUploadErrorMessage } from './components/AttachmentUploadErrorMessage';
import { AttachmentUploadList } from './components/AttachmentUploadList';
import type { AttachmentUploadAnnouncement, AttachmentUploadQueue } from './models';

interface AttachmentPickerProps {
  existingFileCount: number;
  /** Returned by `useAttachmentUploadQueue` */
  queue: AttachmentUploadQueue;
  rules: App.Platform.Data.AttachmentRules;

  shouldAskForRapFile?: boolean;
}

export const AttachmentPicker: FC<AttachmentPickerProps> = ({
  existingFileCount,
  queue,
  rules,
  shouldAskForRapFile = false,
}) => {
  const { t } = useTranslation();

  const containerRef = useRef<HTMLDivElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const openFileBrowser = () => fileInputRef.current?.click();

  const { addFiles, announcement, items, pickError, removeItem, retryItem } = queue;

  const remainingFileCount = Math.max(rules.maxFiles - existingFileCount - items.length, 0);
  const hasStatusMessage = !!pickError || shouldAskForRapFile;

  // The picker unmounts when its section collapses.
  const [mountedItemIds] = useState<ReadonlySet<string>>(
    () => new Set(items.map((item) => item.id)),
  );

  const [mountedAnnouncement] = useState(() => announcement);

  // A pick, removal, or finished upload can unmount the focused control and drop focus to the page.
  // Move focus to the last button in the picker so keyboard users keep their place.
  const previousItemCountRef = useRef(items.length);
  useEffect(() => {
    if (previousItemCountRef.current === items.length) {
      return;
    }

    previousItemCountRef.current = items.length;

    if (document.activeElement !== document.body) {
      return;
    }

    const buttons = containerRef.current?.querySelectorAll<HTMLButtonElement>('button');
    buttons?.[buttons.length - 1]?.focus();
  }, [items.length]);

  return (
    <div ref={containerRef} className="flex flex-col">
      <input
        ref={fileInputRef}
        type="file"
        multiple={true}
        aria-label={t('Choose save files')}
        className="hidden"
        onChange={(event) => {
          addFiles(Array.from(event.target.files ?? []));

          // Reset the input so selecting the same file again triggers onChange.
          event.target.value = '';
        }}
      />

      <AttachmentDropZone
        isEmpty={!items.length}
        onBrowse={openFileBrowser}
        onDropFiles={addFiles}
        pickError={pickError}
        shouldPromptFadeIn={announcement?.type === 'added' && announcement !== mountedAnnouncement}
      >
        <div className="flex flex-col">
          <div className="flex grow flex-col justify-center">
            <AttachmentUploadList
              items={items}
              mountedItemIds={mountedItemIds}
              onRemove={removeItem}
              onRetry={retryItem}
              rules={rules}
            />
          </div>

          {remainingFileCount ? (
            <div className="flex items-center border-t border-neutral-800 px-3 py-2 light:border-neutral-200">
              <BaseButton type="button" size="sm" onClick={openFileBrowser}>
                <LuPlus className="mr-1.5 size-4" aria-hidden={true} />
                {t('Add another')}
              </BaseButton>
            </div>
          ) : null}
        </div>
      </AttachmentDropZone>

      <div
        className={cn(
          'grid transition-[grid-template-rows] duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none',
          hasStatusMessage ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]',
        )}
      >
        <div className="min-h-0 overflow-hidden">
          <div className="pt-2 text-xs">
            {pickError ? (
              <p role="alert" className="text-red-500">
                {pickError.fileName ? (
                  <span className="break-all">{`${pickError.fileName}: `}</span>
                ) : null}
                <AttachmentUploadErrorMessage errorCode={pickError.code} rules={rules} />
              </p>
            ) : null}

            {!pickError && shouldAskForRapFile ? (
              <p className="text-neutral-400 light:text-neutral-600">
                {t('Zip the save state with its .rap file.')}
              </p>
            ) : null}
          </div>
        </div>
      </div>

      <p className="sr-only" aria-live="polite">
        {announcement ? (
          <AttachmentUploadAnnouncementText announcement={announcement} rules={rules} />
        ) : null}
      </p>
    </div>
  );
};

interface AttachmentUploadAnnouncementTextProps {
  announcement: AttachmentUploadAnnouncement;
  rules: App.Platform.Data.AttachmentRules;
}

const AttachmentUploadAnnouncementText: FC<AttachmentUploadAnnouncementTextProps> = ({
  announcement,
  rules,
}) => {
  const { t } = useTranslation();

  if (announcement.type === 'uploading') {
    return <>{t('Uploading {{fileName}}.', { fileName: announcement.fileName })}</>;
  }

  if (announcement.type === 'added') {
    return <>{t('{{fileName}} was uploaded.', { fileName: announcement.fileName })}</>;
  }

  return (
    <>
      {t("Couldn't upload {{fileName}}.", { fileName: announcement.fileName })}{' '}
      <AttachmentUploadErrorMessage errorCode={announcement.errorCode} rules={rules} />
    </>
  );
};
