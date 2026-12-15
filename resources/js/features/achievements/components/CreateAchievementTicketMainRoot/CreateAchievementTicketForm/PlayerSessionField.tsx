import { type FC, useId } from 'react';
import { useFormContext, useWatch } from 'react-hook-form';
import { useTranslation } from 'react-i18next';

import {
  BaseFormControl,
  BaseFormField,
  BaseFormItem,
  BaseFormLabel,
  BaseFormMessage,
} from '@/common/components/+vendor/BaseForm';
import { BaseLabel } from '@/common/components/+vendor/BaseLabel';
import { BaseRadioGroup, BaseRadioGroupItem } from '@/common/components/+vendor/BaseRadioGroup';
import { usePageProps } from '@/common/hooks/usePageProps';
import { useServerRenderTime } from '@/common/hooks/useServerRenderTime';
import { cn } from '@/common/utils/cn';
import { useDiffForHumans } from '@/common/utils/l10n/useDiffForHumans';

import { getSessionMode } from './getSessionMode';
import type { CreateAchievementTicketFormValues } from './useCreateAchievementTicketForm';
import { useGetSessionFormValues } from './useGetSessionFormValues';

const noSessionValue = 'none';

const optionClassName = cn(
  'flex min-w-0 cursor-pointer items-start gap-3 rounded-md border border-transparent px-3 py-2 leading-snug font-normal',
  'text-neutral-300 light:text-neutral-800',
  'hover:bg-neutral-800 has-data-[state=checked]:border-neutral-700 has-data-[state=checked]:bg-neutral-800',
  'light:hover:bg-neutral-100 light:has-data-[state=checked]:border-neutral-300 light:has-data-[state=checked]:bg-neutral-100',
);

export const PlayerSessionField: FC = () => {
  const { emulators, sessions } =
    usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();
  const { t } = useTranslation();

  const form = useFormContext<CreateAchievementTicketFormValues>();
  const playerSessionId = useWatch({ name: 'playerSessionId', control: form.control });

  const { getSessionFormValues } = useGetSessionFormValues();

  const pickedEmulator = emulators.find(
    (e) => e.name === sessions.find((s) => s.id === playerSessionId)?.emulator,
  );

  const controlIdPrefix = useId();

  const handleValueChange = (value: string) => {
    const session = sessions.find((s) => String(s.id) === value);
    if (!session) {
      form.setValue('playerSessionId', null);

      return;
    }

    const values = getSessionFormValues(session);
    form.setValue('playerSessionId', values.playerSessionId);
    form.setValue('emulator', values.emulator);
    form.setValue('emulatorVersion', values.emulatorVersion);
    form.setValue('core', values.core);
    form.setValue('hash', values.hash);

    if (values.mode) {
      form.setValue('mode', values.mode);
    }
  };

  return (
    <BaseFormField
      control={form.control}
      name="playerSessionId"
      render={({ field }) => (
        <BaseFormItem className="flex w-full flex-col gap-1 sm:flex-row sm:items-center">
          <BaseFormLabel className="w-36 text-menu-link sm:mt-2 sm:min-w-36 sm:self-start">
            {t('Your Setup')}
          </BaseFormLabel>

          <div className="flex w-full flex-col gap-1">
            <BaseFormControl>
              <BaseRadioGroup
                value={field.value ? String(field.value) : noSessionValue}
                onValueChange={handleValueChange}
                className="gap-1 sm:-mx-3"
              >
                {sessions.map((session) => (
                  <BaseLabel
                    key={session.id}
                    htmlFor={`${controlIdPrefix}-${session.id}`}
                    className={optionClassName}
                  >
                    <BaseRadioGroupItem
                      id={`${controlIdPrefix}-${session.id}`}
                      value={String(session.id)}
                      className="mt-0.5"
                    />

                    <PlayerSessionOptionLabel session={session} />
                  </BaseLabel>
                ))}

                <BaseLabel
                  htmlFor={`${controlIdPrefix}-${noSessionValue}`}
                  className={optionClassName}
                >
                  <BaseRadioGroupItem
                    id={`${controlIdPrefix}-${noSessionValue}`}
                    value={noSessionValue}
                    className="mt-0.5"
                  />
                  {t("None of these. I'll enter the details myself.")}
                </BaseLabel>
              </BaseRadioGroup>
            </BaseFormControl>

            {pickedEmulator?.canDebugTriggers === false ? (
              <BaseFormMessage>
                {t(
                  'Developers may not be able to easily debug issues with this emulator. Please be extremely detailed in your description, and provide a link to a save game or video if possible.',
                )}
              </BaseFormMessage>
            ) : null}
          </div>
        </BaseFormItem>
      )}
    />
  );
};

interface PlayerSessionOptionLabelProps {
  session: App.Platform.Data.TicketCreationSession;
}

const PlayerSessionOptionLabel: FC<PlayerSessionOptionLabelProps> = ({ session }) => {
  const { gameHashes } = usePageProps<App.Platform.Data.CreateAchievementTicketPageProps>();
  const { t } = useTranslation();
  const { diffForHumans } = useDiffForHumans();
  const { renderedAt } = useServerRenderTime();

  const mode = getSessionMode(session);
  const gameHash = gameHashes.find((h) => h.id === session.gameHashId);

  const emulatorLabel = [session.emulator ?? t('Unrecognized emulator'), session.emulatorVersion]
    .filter(Boolean)
    .join(' ');
  const setupParts = [
    emulatorLabel,
    session.emulatorCore,
    gameHash ? (gameHash.name ?? gameHash.md5) : null,
  ].filter(Boolean);

  const playedParts = [
    mode === 'hardcore' ? t('Hardcore') : null,
    mode === 'casual' ? t('Casual') : null,
    session.lastPlayedAt
      ? t('Last played {{timeAgo}}', {
          timeAgo: diffForHumans(session.lastPlayedAt, { from: renderedAt }),
        })
      : null,
  ].filter(Boolean);

  return (
    <span className="flex min-w-0 flex-col gap-0.5">
      <span className="flex flex-wrap items-center gap-x-2 text-neutral-200 light:text-neutral-900">
        {setupParts.join(' · ')}

        {session.isUnlockSession ? (
          <span className="rounded bg-neutral-700 px-1.5 text-2xs text-neutral-200 light:bg-neutral-200 light:text-neutral-800">
            {t('Unlocked here')}
          </span>
        ) : null}
      </span>

      {playedParts.length ? (
        <span
          className="text-xs text-neutral-400 light:text-neutral-700"
          suppressHydrationWarning={true}
        >
          {playedParts.join(' · ')}
        </span>
      ) : null}
    </span>
  );
};
