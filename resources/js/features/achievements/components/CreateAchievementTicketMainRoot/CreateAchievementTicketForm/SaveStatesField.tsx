import { type FC, useId } from 'react';
import { useTranslation } from 'react-i18next';

import { AttachmentPicker } from '@/common/components/AttachmentPicker';
import type { AttachmentUploadQueue } from '@/common/components/AttachmentPicker/models';

interface SaveStatesFieldProps {
  queue: AttachmentUploadQueue;
  rules: App.Platform.Data.AttachmentRules;
  shouldAskForRapFile: boolean;
}

export const SaveStatesField: FC<SaveStatesFieldProps> = ({
  queue,
  rules,
  shouldAskForRapFile,
}) => {
  const { t } = useTranslation();

  const labelId = useId();
  const descriptionId = useId();

  return (
    <div
      role="group"
      aria-labelledby={labelId}
      aria-describedby={descriptionId}
      className="flex w-full flex-col gap-1 sm:flex-row sm:items-center"
    >
      <p id={labelId} className="font-medium text-menu-link sm:mt-2 sm:min-w-36 sm:self-start">
        {t('Save States')}
      </p>

      <div className="flex w-full flex-col gap-1">
        <AttachmentPicker queue={queue} rules={rules} shouldAskForRapFile={shouldAskForRapFile} />

        <p id={descriptionId} className="text-neutral-400 light:text-neutral-600">
          {t('Optional. This helps a developer debug the issue faster.')}
        </p>
      </div>
    </div>
  );
};
