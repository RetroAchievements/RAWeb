import type { FC } from 'react';
import { useWatch } from 'react-hook-form';
import { useTranslation } from 'react-i18next';

import {
  BaseAlert,
  BaseAlertDescription,
  BaseAlertTitle,
} from '@/common/components/+vendor/BaseAlert';
import { BaseButton } from '@/common/components/+vendor/BaseButton';
import { BaseForm } from '@/common/components/+vendor/BaseForm';
import { usePageProps } from '@/common/hooks/usePageProps';
import { shouldTicketTypeOfferManualUnlock } from '@/features/achievements/utils/shouldTicketTypeOfferManualUnlock';

import { DescriptionField } from './DescriptionField';
import { EmulatorCoreField } from './EmulatorCoreField';
import { EmulatorSelectField } from './EmulatorSelectField';
import { EmulatorVersionField } from './EmulatorVersionField';
import { GameHashSelectField } from './GameHashSelectField';
import { getSessionMode } from './getSessionMode';
import { IssueSelectField } from './IssueSelectField';
import { PlayerSessionField } from './PlayerSessionField';
import { SessionModeToggleGroup } from './SessionModeToggleGroup';
import { TicketSubmittedPanel } from './TicketSubmittedPanel';
import { useCreateAchievementTicketForm } from './useCreateAchievementTicketForm';
import { useGetSessionFormValues } from './useGetSessionFormValues';

export const CreateAchievementTicketForm: FC = () => {
  const {
    auth,
    emulators,
    gameHashes,
    sessions,
    ziggy: { query },
  } = usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();
  const { t } = useTranslation();

  const { getSessionFormValues } = useGetSessionFormValues();

  const defaultSession = sessions.find((s) => s.isUnlockSession) ?? sessions[0];

  const { form, mutation, onSubmit } = useCreateAchievementTicketForm({
    ...getSessionFormValues(defaultSession),
    issue: getDefaultIssueValueFromTypeParameter(
      query.type as App.Community.Enums.TicketType | undefined,
    ),
    description: '',
  });

  const issue = useWatch({ name: 'issue', control: form.control });
  const description = useWatch({ name: 'description', control: form.control });
  const playerSessionId = useWatch({ name: 'playerSessionId', control: form.control });

  const pickedSession = sessions.find((s) => s.id === playerSessionId);
  const shouldShowEmulatorFields = emulators.length > 0 && !pickedSession?.emulator;
  const shouldShowEmulatorVersionField =
    shouldShowEmulatorFields || (emulators.length > 0 && !pickedSession?.emulatorVersion);
  const shouldShowModeField = !getSessionMode(pickedSession);
  const shouldShowGameHashField = gameHashes.length > 0 && !pickedSession?.gameHashId;

  if (mutation.isSuccess && shouldTicketTypeOfferManualUnlock(mutation.variables.payload.issue)) {
    return <TicketSubmittedPanel ticketId={mutation.data.data.ticketId} />;
  }

  return (
    <BaseForm {...form}>
      {auth?.user.locale && !auth.user.locale.startsWith('en_') ? (
        <div className="mb-5">
          <BaseAlert variant="destructive">
            <BaseAlertTitle className="font-bold">{t('Important')}</BaseAlertTitle>
            <BaseAlertDescription>
              {t(
                'Please write your ticket description in English. This helps ensure it can be resolved as quickly as possible.',
              )}
            </BaseAlertDescription>
          </BaseAlert>
        </div>
      ) : null}

      <form onSubmit={form.handleSubmit(onSubmit)}>
        <div className="flex flex-col gap-7 md:gap-4">
          <p className="text-neutral-300 light:text-neutral-700">
            {t(
              'A ticket tells the developer about the bug. It does not add the achievement to your profile.',
            )}
          </p>

          <IssueSelectField />

          {sessions.length ? <PlayerSessionField /> : null}

          {shouldShowEmulatorFields ? <EmulatorSelectField /> : null}
          {shouldShowEmulatorVersionField ? <EmulatorVersionField /> : null}
          {shouldShowEmulatorFields ? <EmulatorCoreField /> : null}

          {shouldShowModeField ? <SessionModeToggleGroup /> : null}

          {shouldShowGameHashField ? <GameHashSelectField /> : null}
          
          <DescriptionField />
        </div>

        <div className="mt-4 flex w-full justify-end">
          <BaseButton
            type="submit"
            disabled={
              !description || issue === 'NetworkIssue' || mutation.isPending || mutation.isSuccess
            }
          >
            {t('Submit')}
          </BaseButton>
        </div>
      </form>
    </BaseForm>
  );
};

function getDefaultIssueValueFromTypeParameter(
  type: App.Community.Enums.TicketType | undefined,
): 'TriggeredAtWrongTime' | 'DidNotTrigger' | undefined {
  switch (type) {
    case 'triggered_at_wrong_time':
      return 'TriggeredAtWrongTime';

    case 'did_not_trigger':
      return 'DidNotTrigger';

    default:
      return undefined;
  }
}
