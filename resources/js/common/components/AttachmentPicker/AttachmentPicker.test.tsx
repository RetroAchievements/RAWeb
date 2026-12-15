import userEvent from '@testing-library/user-event';
import axios from 'axios';
import type { FC } from 'react';

import { fireEvent, render, screen, waitFor } from '@/test';

import { AttachmentPicker } from './AttachmentPicker';
import { useAttachmentUploadQueue } from './hooks/useAttachmentUploadQueue';

const TestAttachmentPicker: FC<Parameters<typeof useAttachmentUploadQueue>[0]> = (props) => {
  const queue = useAttachmentUploadQueue(props);

  return <AttachmentPicker queue={queue} rules={props.rules} />;
};

describe('Component: AttachmentPicker', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('given open slots, shows the drop zone without listing the size limit', () => {
    // ARRANGE
    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={vi.fn()}
        requestUpload={vi.fn()}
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
    expect(
      screen.getByRole('button', { name: /drop a save state from just before the problem/i }),
    ).toBeVisible();
    expect(screen.queryByText(/150 mb/i)).not.toBeInTheDocument();
    expect(screen.queryByText(/\brom\b|game file/i)).not.toBeInTheDocument();
  });

  it('given an RAIntegration emulator, asks for the save state zipped with its .rap file', () => {
    // ARRANGE
    const queue = {
      addFiles: vi.fn(),
      announcement: null,
      items: [],
      pickError: null,
      removeItem: vi.fn(),
      retryItem: vi.fn(),
    };

    render(
      <AttachmentPicker
        queue={queue}
        shouldAskForRapFile={true}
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
    expect(screen.getByText(/zip the save state with its \.rap file/i)).toBeVisible();
  });

  it('given an emulator without RAIntegration, does not ask for the .rap file', () => {
    // ARRANGE
    const queue = {
      addFiles: vi.fn(),
      announcement: null,
      items: [],
      pickError: null,
      removeItem: vi.fn(),
      retryItem: vi.fn(),
    };

    render(
      <AttachmentPicker
        queue={queue}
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
    expect(screen.queryByText(/\.rap file/i)).not.toBeInTheDocument();
  });

  it('given a file over the size limit, shows an error and does not start a request', async () => {
    // ARRANGE
    const requestUpload = vi.fn();
    const putSpy = vi.spyOn(axios, 'put');

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={vi.fn()}
        requestUpload={requestUpload}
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

    const largeFile = new File(['state'], 'Gran Turismo 4.state1');
    Object.defineProperty(largeFile, 'size', { value: 160 * 1024 * 1024 });

    // ACT
    await userEvent.upload(screen.getByLabelText(/choose save files/i), largeFile);

    // ASSERT
    expect(screen.getByText(/gran turismo 4\.state1/i)).toBeVisible();
    expect(screen.getByText(/each file can be up to 150 mb/i)).toBeVisible();
    expect(requestUpload).not.toHaveBeenCalled();
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given a disallowed file type, shows an error and does not start a request', async () => {
    // ARRANGE
    const requestUpload = vi.fn();
    const putSpy = vi.spyOn(axios, 'put');

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={vi.fn()}
        requestUpload={requestUpload}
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

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['disc'], 'Final Fantasy VII.iso'),
    );

    // ASSERT
    expect(screen.getByText(/this file type cannot be attached/i)).toBeVisible();
    expect(requestUpload).not.toHaveBeenCalled();
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given more files than remaining slots, shows an error and does not start a request', async () => {
    // ARRANGE
    const requestUpload = vi.fn();
    const putSpy = vi.spyOn(axios, 'put');

    render(
      <TestAttachmentPicker
        existingFileCount={3}
        register={vi.fn()}
        requestUpload={requestUpload}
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

    // ACT
    await userEvent.upload(screen.getByLabelText(/choose save files/i), [
      new File(['a'], 'Sonic.state1'),
      new File(['b'], 'Sonic.state2'),
      new File(['c'], 'Sonic.srm'),
    ]);

    // ASSERT
    expect(screen.getByText(/you can only attach up to 5 files/i)).toBeVisible();
    expect(screen.queryByText('Sonic.state1')).not.toBeInTheDocument();
    expect(requestUpload).not.toHaveBeenCalled();
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given a battery save, registers it as such', async () => {
    // ARRANGE
    const register = vi.fn().mockResolvedValue({});
    vi.spyOn(axios, 'put').mockResolvedValue({});

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={vi
          .fn()
          .mockResolvedValue({ uploadId: 103, uploadUrl: 'https://uploads.test/srm' })}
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

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['srm'], 'Pokemon Crystal.srm'),
    );

    // ASSERT
    await waitFor(() => {
      expect(register).toHaveBeenCalledWith({
        uploadId: 103,
        kind: 'battery_save',
      });
    });
  });

  it('given an upload finishes, removes the file and moves focus back to the prompt', async () => {
    // ARRANGE
    vi.spyOn(axios, 'put').mockResolvedValue({});

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={vi.fn().mockResolvedValue({})}
        requestUpload={vi
          .fn()
          .mockResolvedValue({ uploadId: 107, uploadUrl: 'https://uploads.test/state' })}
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

    // ACT
    fireEvent.drop(screen.getByRole('button', { name: /drop a save state/i }), {
      dataTransfer: { files: [new File(['state'], 'Mega Man 2.state')], types: ['Files'] },
    });

    // ASSERT
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /drop a save state/i })).toHaveFocus();
    });
    expect(screen.queryByText('Mega Man 2.state')).not.toBeInTheDocument();
  });

  it('given an archive, registers it as an archive', async () => {
    // ARRANGE
    const register = vi.fn().mockResolvedValue({});
    vi.spyOn(axios, 'put').mockResolvedValue({});

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={vi
          .fn()
          .mockResolvedValue({ uploadId: 104, uploadUrl: 'https://uploads.test/zip' })}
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

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['zip'], 'Memory Card Folder.zip'),
    );

    // ASSERT
    await waitFor(() => {
      expect(register).toHaveBeenCalledWith({
        uploadId: 104,
        kind: 'archive',
      });
    });
  });

  it('given the PUT fails, shows an error on that file and does not register the file', async () => {
    // ARRANGE
    const register = vi.fn();
    vi.spyOn(axios, 'put').mockRejectedValue(new Error('Network Error'));

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={vi
          .fn()
          .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' })}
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

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Sonic.state1'),
    );

    // ASSERT
    expect(await screen.findByRole('button', { name: /retry/i })).toBeVisible();
    expect(screen.getAllByText(/the upload failed/i).length).toBeGreaterThan(0);
    expect(screen.getByText(/couldn't upload sonic\.state1/i)).toBeInTheDocument();
    expect(register).not.toHaveBeenCalled();
  });

  it('given a retry while the presigned URL is still valid, reuses the existing URL', async () => {
    // ARRANGE
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });
    const register = vi.fn().mockResolvedValue({});
    const putSpy = vi
      .spyOn(axios, 'put')
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce({});

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={requestUpload}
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

    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Sonic.state1'),
    );

    // ACT
    await userEvent.click(await screen.findByRole('button', { name: /retry/i }));

    // ASSERT
    await waitFor(() => {
      expect(register).toHaveBeenCalledWith({
        uploadId: 101,
        kind: 'save_state',
      });
    });

    expect(requestUpload).toHaveBeenCalledTimes(1);
    expect(putSpy).toHaveBeenCalledTimes(2);
    expect(putSpy).toHaveBeenNthCalledWith(
      2,
      'https://uploads.test/state',
      expect.any(File),
      expect.anything(),
    );
  });

  it('given a retry after the presigned URL expires, requests a fresh URL', async () => {
    // ARRANGE
    const startedAt = new Date('2026-11-30T12:00:00Z').getTime();
    const nowSpy = vi.spyOn(Date, 'now').mockReturnValue(startedAt);

    const requestUpload = vi
      .fn()
      .mockResolvedValueOnce({ uploadId: 105, uploadUrl: 'https://uploads.test/first' })
      .mockResolvedValueOnce({
        uploadId: 106,
        uploadUrl: 'https://uploads.test/second',
      });
    const register = vi.fn().mockResolvedValue({});
    const putSpy = vi
      .spyOn(axios, 'put')
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce({});

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={requestUpload}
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

    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Sonic.state1'),
    );
    const retryButton = await screen.findByRole('button', { name: /retry/i });

    nowSpy.mockReturnValue(startedAt + 16 * 60 * 1000);

    // ACT
    await userEvent.click(retryButton);

    // ASSERT
    await waitFor(() => {
      expect(register).toHaveBeenCalledWith({
        uploadId: 106,
        kind: 'save_state',
      });
    });

    expect(requestUpload).toHaveBeenCalledTimes(2);
    expect(putSpy).toHaveBeenNthCalledWith(
      2,
      'https://uploads.test/second',
      expect.any(File),
      expect.anything(),
    );
  });

  it('given registration fails with a server error code, shows the matching message on that file', async () => {
    // ARRANGE
    vi.spyOn(axios, 'put').mockResolvedValue({});
    const register = vi.fn().mockRejectedValue(
      Object.assign(new Error('Unprocessable'), {
        isAxiosError: true,
        response: { status: 422, data: { error: 'upload_expired' } },
      }),
    );

    render(
      <TestAttachmentPicker
        existingFileCount={0}
        register={register}
        requestUpload={vi
          .fn()
          .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' })}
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

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Sonic.state1'),
    );

    // ASSERT
    expect(await screen.findByRole('button', { name: /retry/i })).toBeVisible();
    expect(screen.getAllByText(/the upload timed out/i).length).toBeGreaterThan(0);
  });

  it('given the user clicks the drop prompt, opens the file chooser', async () => {
    // ARRANGE
    const queue = {
      addFiles: vi.fn(),
      announcement: null,
      items: [],
      pickError: null,
      removeItem: vi.fn(),
      retryItem: vi.fn(),
    };

    render(
      <AttachmentPicker
        queue={queue}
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

    const clickSpy = vi.spyOn(screen.getByLabelText(/choose save files/i), 'click');

    // ACT
    await userEvent.click(
      screen.getByRole('button', { name: /drop a save state from just before the problem/i }),
    );

    // ASSERT
    expect(clickSpy).toHaveBeenCalledOnce();
  });

  it('given the file chooser reports no file list, passes an empty list to the queue', () => {
    // ARRANGE
    const queue = {
      addFiles: vi.fn(),
      announcement: null,
      items: [],
      pickError: null,
      removeItem: vi.fn(),
      retryItem: vi.fn(),
    };

    render(
      <AttachmentPicker
        queue={queue}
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

    // ACT
    fireEvent.change(screen.getByLabelText(/choose save files/i), { target: { files: null } });

    // ASSERT
    expect(queue.addFiles).toHaveBeenCalledWith([]);
  });
});
