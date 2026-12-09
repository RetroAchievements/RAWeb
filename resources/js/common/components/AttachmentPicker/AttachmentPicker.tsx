import { type FC, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { cn } from '@/common/utils/cn';

import { AttachmentDropZone } from './components/AttachmentDropZone';
import { AttachmentUploadErrorMessage } from './components/AttachmentUploadErrorMessage';
import { AttachmentUploadList } from './components/AttachmentUploadList';
import type { AttachmentUploadAnnouncement, AttachmentUploadQueue } from './models';

interface AttachmentPickerProps {
  /** Returned by `useAttachmentUploadQueue` */
  queue: AttachmentUploadQueue;
  rules: App.Platform.Data.AttachmentRules;

  shouldAskForRapFile?: boolean;
}

export const AttachmentPicker: FC<AttachmentPickerProps> = ({
  queue,
  rules,
  shouldAskForRapFile = false,
}) => {
  const { t } = useTranslation();

  const containerRef = useRef<HTMLDivElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const uploadListRef = useRef<HTMLDivElement>(null);

  const { addFiles, announcement, items, pickError, removeItem, retryItem } = queue;

  const hasStatusMessage = !!pickError || shouldAskForRapFile;

  // The picker unmounts when its section collapses.
  const [mountedItemIds] = useState<ReadonlySet<string>>(
    () => new Set(items.map((item) => item.id)),
  );

  const [mountedAnnouncement] = useState(() => announcement);

  // A pick, removal, or finished upload can unmount the focused control and drop focus to the page.
  // While files are listed, focus the list itself, because its buttons come and go as uploads progress.
  // Once the list empties, focus the prompt.
  const previousItemCountRef = useRef(items.length);
  useEffect(() => {
    if (previousItemCountRef.current === items.length) {
      return;
    }

    previousItemCountRef.current = items.length;

    if (document.activeElement !== document.body) {
      return;
    }

    if (items.length) {
      uploadListRef.current?.focus();

      return;
    }

    containerRef.current?.querySelector<HTMLButtonElement>('button')?.focus();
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
        onBrowse={() => fileInputRef.current?.click()}
        onDropFiles={addFiles}
        pickError={pickError}
        shouldPromptFadeIn={announcement?.type === 'added' && announcement !== mountedAnnouncement}
      >
        <div
          ref={uploadListRef}
          tabIndex={-1}
          className="flex flex-col justify-center outline-hidden"
        >
          <AttachmentUploadList
            items={items}
            mountedItemIds={mountedItemIds}
            onRemove={removeItem}
            onRetry={retryItem}
            rules={rules}
          />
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
