const FILE_SIZE_UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte'] as const;

/**
 * Formats a byte count using base-1024 units (matching how upload size limits are calculated).
 *
 * @example formatFileSize(32768, 'en_US') -> "32 kB"
 * @example formatFileSize(157286400, 'en_US') -> "150 MB"
 */
export function formatFileSize(bytes: number, locale: string): string {
  let value = bytes;
  let unitIndex = 0;

  while (value >= 1024 && unitIndex < FILE_SIZE_UNITS.length - 1) {
    value /= 1024;
    unitIndex += 1;
  }

  return new Intl.NumberFormat(locale.replace('_', '-'), {
    style: 'unit',
    unit: FILE_SIZE_UNITS[unitIndex],
    // Use the long unit for bytes because the short form renders as singular ("512 byte") in some locales.
    unitDisplay: unitIndex === 0 ? 'long' : 'short',
    maximumFractionDigits: unitIndex === 0 ? 0 : 1,
  }).format(value);
}
