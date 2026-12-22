import type { TFunction } from 'i18next';

export function getAttachmentKindLabel(
  kind: App.Platform.Enums.AttachmentKind,
  t: TFunction,
): string {
  const labels: Record<App.Platform.Enums.AttachmentKind, string> = {
    archive: t('Archive'),
    battery_save: t('Battery save'),
    save_state: t('Save state'),
  };

  return labels[kind];
}
