import userEvent from '@testing-library/user-event';

import { render, screen } from '@/test';

import { AttachmentUploadList } from './AttachmentUploadList';

describe('Component: AttachmentUploadList', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render(
      <AttachmentUploadList
        items={[]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={vi.fn()}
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
    expect(container).toBeTruthy();
  });

  it('given an uploading item, shows its progress and lets the user cancel it', async () => {
    // ARRANGE
    const onRemove = vi.fn();

    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['state'], 'Sonic.state1'),
            kind: 'save_state',
            status: 'uploading',
            progressPercent: 37,
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={onRemove}
        onRetry={vi.fn()}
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

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /remove sonic\.state1/i }));

    // ASSERT
    expect(
      screen.getByRole('progressbar', { name: /upload progress for sonic\.state1/i }),
    ).toHaveAttribute('aria-valuenow', '37');
    expect(onRemove).toHaveBeenCalledWith('item-1');
  });

  it('given a queued battery save, labels it as a battery save', () => {
    // ARRANGE
    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['srm'], 'Pokemon Crystal.srm'),
            kind: 'battery_save',
            status: 'queued',
            progressPercent: 0,
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={vi.fn()}
        rules={{
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$', '\\.srm$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        }}
      />,
    );

    // ASSERT
    expect(screen.getByText(/battery save/i)).toBeInTheDocument();
  });

  it('given a queued archive, labels it as an archive', () => {
    // ARRANGE
    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['zip'], 'Advance Wars.zip'),
            kind: 'archive',
            status: 'queued',
            progressPercent: 0,
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={vi.fn()}
        rules={{
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$', '\\.srm$', '\\.zip$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        }}
      />,
    );

    // ASSERT
    expect(screen.getByText(/^archive/i)).toBeInTheDocument();
  });

  it('given the user clicks remove on a queued item, calls onRemove with its id', async () => {
    // ARRANGE
    const onRemove = vi.fn();

    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['state'], 'Sonic.state1'),
            kind: 'save_state',
            status: 'queued',
            progressPercent: 0,
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={onRemove}
        onRetry={vi.fn()}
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

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /remove sonic\.state1/i }));

    // ASSERT
    expect(onRemove).toHaveBeenCalledWith('item-1');
  });

  it('given a failed item, shows its error and retries it on click', async () => {
    // ARRANGE
    const onRetry = vi.fn();

    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['state'], 'Sonic.state1'),
            kind: 'save_state',
            status: 'failed',
            progressPercent: 0,
            errorCode: 'upload_failed',
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={onRetry}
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

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /retry/i }));

    // ASSERT
    expect(screen.getByText(/the upload failed/i)).toBeInTheDocument();
    expect(onRetry).toHaveBeenCalledWith('item-1');
  });

  it('given the server rejected an item as already attached, shows the error', () => {
    // ARRANGE
    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['state'], 'Sonic.state1'),
            kind: 'save_state',
            status: 'failed',
            progressPercent: 0,
            errorCode: 'file_already_attached',
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={vi.fn()}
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
    expect(screen.getByText(/this file is already attached/i)).toBeVisible();
    expect(screen.queryByRole('button', { name: /retry/i })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /remove sonic\.state1/i })).toBeVisible();
  });

  it('given an item the server is saving, does not offer to remove it', () => {
    // ARRANGE
    render(
      <AttachmentUploadList
        items={[
          {
            id: 'item-1',
            file: new File(['state'], 'Sonic.state1'),
            kind: 'save_state',
            status: 'registering',
            progressPercent: 100,
          },
        ]}
        mountedItemIds={new Set()}
        onRemove={vi.fn()}
        onRetry={vi.fn()}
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
    expect(screen.queryByRole('button', { name: /remove sonic\.state1/i })).not.toBeInTheDocument();
    expect(
      screen.getByRole('progressbar', { name: /upload progress for sonic\.state1/i }),
    ).toHaveAttribute('aria-valuenow', '100');
  });
});
