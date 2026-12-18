import { render, screen } from '@/test';

import { AttachmentUploadErrorMessage } from './AttachmentUploadErrorMessage';

describe('Component: AttachmentUploadErrorMessage', () => {
  it('given file_limit_reached, displays the max file count from rules', () => {
    // ARRANGE
    render(
      <AttachmentUploadErrorMessage
        errorCode="file_limit_reached"
        rules={{
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        }}
      />,
    );

    // ASSERT
    expect(screen.getByText(/you can only attach up to 5 files/i)).toBeVisible();
  });

  it('given file_limit_reached with a single file allowed, uses the singular wording', () => {
    // ARRANGE
    render(
      <AttachmentUploadErrorMessage
        errorCode="file_limit_reached"
        rules={{
          maxFileSizeBytes: 157286400,
          maxFiles: 1,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        }}
      />,
    );

    // ASSERT
    expect(screen.getByText('You can only attach 1 file.')).toBeVisible();
  });

  it('given file_too_large, displays the max file size from rules', () => {
    // ARRANGE
    render(
      <AttachmentUploadErrorMessage
        errorCode="file_too_large"
        rules={{
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        }}
      />,
    );

    // ASSERT
    expect(screen.getByText(/each file can be up to 150 mb/i)).toBeVisible();
  });
});
