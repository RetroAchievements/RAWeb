import type { FC } from 'react';
import { useTranslation } from 'react-i18next';

import { formatFileSize } from '@/common/utils/formatFileSize';

import type { AttachmentUploadErrorCode } from '../../models';

interface AttachmentUploadErrorMessageProps {
  errorCode: AttachmentUploadErrorCode;
  rules: App.Platform.Data.AttachmentRules;
}

export const AttachmentUploadErrorMessage: FC<AttachmentUploadErrorMessageProps> = ({
  errorCode,
  rules,
}) => {
  const { i18n, t } = useTranslation();

  const messages: Record<AttachmentUploadErrorCode, string> = {
    file_already_attached: t('This file is already attached.'),
    file_empty: t('This file is empty.'),
    file_limit_reached: t('You can only attach up to {{val, number}} files.', {
      count: rules.maxFiles,
      val: rules.maxFiles,
    }),
    file_too_large: t('Each file can be up to {{size}}.', {
      size: formatFileSize(rules.maxFileSizeBytes, i18n.language),
    }),
    file_type_not_allowed: t('This file type cannot be attached.'),
    request_failed: t('Something went wrong. Try again.'),
    upload_expired: t('The upload timed out. Try again.'),
    upload_failed: t('The upload failed. Try again.'),
    upload_missing: t("The uploaded file couldn't be found. Try again."),
  };

  return <>{messages[errorCode]}</>;
};
