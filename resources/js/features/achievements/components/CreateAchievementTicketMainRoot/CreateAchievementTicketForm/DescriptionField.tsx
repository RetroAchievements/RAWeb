import { type FC, useId } from 'react';
import { useFormContext, useWatch } from 'react-hook-form';
import { Trans, useTranslation } from 'react-i18next';
import TextareaAutosize from 'react-textarea-autosize';

import {
  BaseFormControl,
  BaseFormDescription,
  BaseFormField,
  BaseFormItem,
  BaseFormLabel,
  BaseFormMessage,
} from '@/common/components/+vendor/BaseForm';
import { baseTextareaClassNames } from '@/common/components/+vendor/BaseTextarea';
import { usePageProps } from '@/common/hooks/usePageProps';
import { cn } from '@/common/utils/cn';

import type { CreateAchievementTicketFormValues } from './useCreateAchievementTicketForm';

export const DescriptionField: FC = () => {
  const { achievement } = usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();
  const { t } = useTranslation();

  const form = useFormContext<CreateAchievementTicketFormValues>();
  const [issue, description] = useWatch({
    name: ['issue', 'description'],
    control: form.control,
  });

  const shouldShowNetworkWarning = /(manual(ly)?\s+unlock|internet|network)/i.test(description);

  const labelId = useId();
  const questionId = useId();

  const issueQuestions: Partial<Record<CreateAchievementTicketFormValues['issue'], string>> = {
    DidNotTrigger: t('What did you do to meet this requirement?'),
    TriggeredAtWrongTime: t('What were you doing when it unlocked?'),
  };

  return (
    <BaseFormField
      control={form.control}
      name="description"
      render={({ field }) => (
        <BaseFormItem className="flex w-full flex-col gap-1 sm:flex-row sm:items-center">
          <BaseFormLabel id={labelId} className="text-menu-link sm:mt-1 sm:min-w-36 sm:self-start">
            {t('Details')}
          </BaseFormLabel>

          <div className="flex w-full flex-col gap-1">
            <div id={questionId} className="mb-1 leading-5">
              <p className="text-neutral-300 light:text-neutral-950">
                {issueQuestions[issue] ?? t('What happened?')}
              </p>

              {issue === 'DidNotTrigger' ? (
                <p className="quotedtext wrap-anywhere text-neutral-400 light:text-neutral-600">
                  {achievement.description}
                </p>
              ) : null}
            </div>

            <BaseFormControl>
              <TextareaAutosize
                aria-labelledby={`${labelId} ${questionId}`}
                minRows={5}
                rows={5}
                maxLength={2000}
                className={cn(baseTextareaClassNames, 'w-full')}
                {...field}
              />
            </BaseFormControl>

            <BaseFormDescription className="text-neutral-400 light:text-neutral-600">
              {t('Say what you did, where you were in the game, and what you saw.')}
            </BaseFormDescription>

            <BaseFormMessage>
              {shouldShowNetworkWarning ? (
                <Trans
                  i18nKey="Please do not open tickets for network issues. See <1>here</1> for instructions on how to request a manual unlock."
                  components={{
                    1: (
                      // eslint-disable-next-line jsx-a11y/anchor-has-content -- this is passed in by the consumer
                      <a href="https://docs.retroachievements.org/general/faq.html#how-do-i-request-a-manual-unlock" />
                    ),
                  }}
                />
              ) : null}
            </BaseFormMessage>
          </div>
        </BaseFormItem>
      )}
    />
  );
};
