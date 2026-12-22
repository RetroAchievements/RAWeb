import axios, { AxiosError, type AxiosResponse } from 'axios';

import { act, renderHook, waitFor } from '@/test';

import { useAttachmentUploadQueue } from './useAttachmentUploadQueue';

describe('Hook: useAttachmentUploadQueue', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('given an item is removed, frees its slot toward the file limit', () => {
    // ARRANGE
    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 4,
        register: vi.fn(),
        requestUpload: vi.fn(() => new Promise<never>(() => {})),
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    act(() => result.current.addFiles([new File(['b'], 'Sonic.state2')]));
    expect(result.current.pickError).toEqual({ code: 'file_limit_reached' });

    // ACT
    act(() => result.current.removeItem(result.current.items[0].id));
    act(() => result.current.addFiles([new File(['b'], 'Sonic.state2')]));

    // ASSERT
    expect(result.current.pickError).toBeNull();
    expect(result.current.items.map((item) => item.file.name)).toEqual(['Sonic.state2']);
  });

  it('given uploads are paused, keeps added files queued until uploads are enabled', async () => {
    // ARRANGE
    const requestUpload = vi.fn(() => new Promise<never>(() => {}));
    const { result, rerender } = renderHook(
      ({ shouldStartUploads }) =>
        useAttachmentUploadQueue({
          existingFileCount: 0,
          register: vi.fn(),
          requestUpload,
          rules: {
            maxFileSizeBytes: 157286400,
            maxFiles: 5,
            uploadUrlLifetimeMinutes: 15,
            fileNamePatterns: ['\\.state\\d*$'],
            batterySaveFileNamePatterns: ['\\.srm$'],
            archiveFileNamePatterns: ['\\.zip$'],
          },
          shouldStartUploads,
        }),
      { initialProps: { shouldStartUploads: false } },
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    expect(result.current.items[0].status).toEqual('queued');
    expect(requestUpload).not.toHaveBeenCalled();

    // ACT
    rerender({ shouldStartUploads: true });

    // ASSERT
    await waitFor(() => {
      expect(requestUpload).toHaveBeenCalledOnce();
    });
    expect(result.current.items[0].status).toEqual('uploading');
  });

  it('given a file that is already in the queue, rejects it with file_already_attached', () => {
    // ARRANGE
    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload: vi.fn(),
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        shouldStartUploads: false,
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1', { lastModified: 1000 })]));
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1', { lastModified: 1000 })]));

    // ASSERT
    expect(result.current.pickError).toEqual({
      code: 'file_already_attached',
      fileName: 'Sonic.state1',
    });
    expect(result.current.items).toHaveLength(1);
  });

  it('given a duplicate was rejected and the queued file is then removed, clears error', () => {
    // ARRANGE
    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload: vi.fn(),
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        shouldStartUploads: false,
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1', { lastModified: 1000 })]));
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1', { lastModified: 1000 })]));
    expect(result.current.pickError?.code).toEqual('file_already_attached');

    // ACT
    act(() => result.current.removeItem(result.current.items[0].id));

    // ASSERT
    expect(result.current.pickError).toBeNull();
    expect(result.current.items).toHaveLength(0);
  });

  it('given a newer file with the same name/size as a queued file, accepts both', () => {
    // ARRANGE
    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload: vi.fn(),
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        shouldStartUploads: false,
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1', { lastModified: 1000 })]));
    act(() => result.current.addFiles([new File(['b'], 'Sonic.state1', { lastModified: 2000 })]));

    // ASSERT
    expect(result.current.pickError).toBeNull();
    expect(result.current.items).toHaveLength(2);
  });

  it('given an empty file, rejects it with file_empty', () => {
    // ARRANGE
    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload: vi.fn(),
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File([], 'Sonic.state1')]));

    // ASSERT
    expect(result.current.pickError).toEqual({ code: 'file_empty', fileName: 'Sonic.state1' });
    expect(result.current.items).toEqual([]);
  });

  it('given the hook unmounts mid-upload, skips requesting upload URLs for remaining items', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put').mockImplementation((_url, _file, config) => {
      const { promise, reject } = Promise.withResolvers<never>();
      if (config?.signal?.aborted) {
        reject(new Error('aborted'));
      }
      config?.signal?.addEventListener?.('abort', () => reject(new Error('aborted')));

      return promise;
    });
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });

    const { result, unmount } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() =>
      result.current.addFiles([
        new File(['a'], 'Sonic.state1'),
        new File(['b'], 'Sonic.state2'),
        new File(['c'], 'Sonic.state3'),
      ]),
    );
    await waitFor(() => {
      expect(putSpy).toHaveBeenCalledTimes(1);
    });
    const firstPut = putSpy.mock.results[0].value as Promise<never>;

    // ACT
    unmount();
    await expect(firstPut).rejects.toThrow('aborted');
    await act(async () => {});

    // ASSERT
    expect(requestUpload).toHaveBeenCalledTimes(1);
  });

  it('given files are added, uploads them in order', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put').mockResolvedValue({});
    const requestUpload = vi
      .fn()
      .mockResolvedValueOnce({ uploadId: 101, uploadUrl: 'https://uploads.test/state1' })
      .mockResolvedValueOnce({ uploadId: 102, uploadUrl: 'https://uploads.test/state2' });
    const register = vi.fn().mockResolvedValue({});

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    // ACT
    act(() =>
      result.current.addFiles([new File(['a'], 'Sonic.state1'), new File(['b'], 'Sonic.state2')]),
    );

    // ASSERT
    await waitFor(() => {
      expect(result.current.items).toEqual([]);
    });
    expect(putSpy.mock.calls.map(([url]) => url)).toEqual([
      'https://uploads.test/state1',
      'https://uploads.test/state2',
    ]);
    expect(register.mock.calls.map(([payload]) => payload.uploadId)).toEqual([101, 102]);
  });

  it('given a file is added while another is already uploading, uploads it after the current in-flight file', async () => {
    // ARRANGE
    const { promise: firstPut, resolve: finishFirstPut } = Promise.withResolvers<object>();
    const putSpy = vi.spyOn(axios, 'put').mockReturnValueOnce(firstPut).mockResolvedValueOnce({});
    const requestUpload = vi
      .fn()
      .mockResolvedValueOnce({ uploadId: 101, uploadUrl: 'https://uploads.test/state1' })
      .mockResolvedValueOnce({ uploadId: 102, uploadUrl: 'https://uploads.test/state2' });
    const register = vi.fn().mockResolvedValue({});

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(putSpy).toHaveBeenCalledTimes(1);
    });

    // ACT
    act(() => result.current.addFiles([new File(['b'], 'Sonic.state2')]));

    // ASSERT
    expect(result.current.items.map((item) => item.status)).toEqual(['uploading', 'queued']);
    expect(requestUpload).toHaveBeenCalledTimes(1);

    await act(async () => finishFirstPut({}));
    await waitFor(() => {
      expect(result.current.items).toEqual([]);
    });
    expect(register.mock.calls.map(([payload]) => payload.uploadId)).toEqual([101, 102]);
  });

  it('given an uploading file is removed mid-flight, cancels its transfer and does not register the file in our DB', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put').mockImplementation((_url, _file, config) => {
      const { promise, reject } = Promise.withResolvers<never>();
      config?.signal?.addEventListener?.('abort', () => reject(new Error('aborted')));

      return promise;
    });
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });
    const register = vi.fn();

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(putSpy).toHaveBeenCalledTimes(1);
    });
    const signal = putSpy.mock.calls[0][2]?.signal as AbortSignal;

    // ACT
    act(() => result.current.removeItem(result.current.items[0].id));

    // ASSERT
    expect(signal.aborted).toEqual(true);
    expect(result.current.items).toEqual([]);
    expect(register).not.toHaveBeenCalled();
  });

  it('given the upload URL request fails, marks the item as failed and announces the failure', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put');
    const requestUpload = vi.fn().mockRejectedValue(new Error('Network down'));

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));

    // ASSERT
    await waitFor(() => {
      expect(result.current.items[0].status).toEqual('failed');
    });
    expect(result.current.items[0].errorCode).toEqual('request_failed');
    expect(result.current.announcement).toEqual({
      type: 'failed',
      fileName: 'Sonic.state1',
      errorCode: 'request_failed',
    });
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given a file is removed while its upload URL request is pending and the request then fails, does not announce a failure', async () => {
    // ARRANGE
    const { promise: uploadTarget, reject: failUploadTarget } = Promise.withResolvers<never>();
    const requestUpload = vi.fn().mockReturnValue(uploadTarget);

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(requestUpload).toHaveBeenCalledTimes(1);
    });
    act(() => result.current.removeItem(result.current.items[0].id));

    // ACT
    await act(async () => {
      failUploadTarget(new Error('Network down'));
      await uploadTarget.catch(() => {});
    });

    // ASSERT
    expect(result.current.items).toEqual([]);
    expect(result.current.announcement).toBeNull();
  });

  it('given a file is removed while its upload URL request is pending and the request then succeeds, does not upload the file', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put');
    const { promise: uploadTarget, resolve: finishUploadTarget } = Promise.withResolvers<{
      uploadId: number;
      uploadUrl: string;
    }>();
    const requestUpload = vi.fn().mockReturnValue(uploadTarget);
    const register = vi.fn();

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(requestUpload).toHaveBeenCalledTimes(1);
    });
    act(() => result.current.removeItem(result.current.items[0].id));

    // ACT
    await act(async () => {
      finishUploadTarget({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });
      await uploadTarget;
    });

    // ASSERT
    expect(putSpy).not.toHaveBeenCalled();
    expect(register).not.toHaveBeenCalled();
    expect(result.current.items).toEqual([]);
  });

  it('given the transfer reports progress, updates the item progress percent', async () => {
    // ARRANGE
    vi.spyOn(axios, 'put').mockImplementation((_url, _file, config) => {
      config?.onUploadProgress?.({ loaded: 3 } as Parameters<
        NonNullable<typeof config.onUploadProgress>
      >[0]);

      return new Promise<never>(() => {});
    });
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File(['abcd'], 'Sonic.state1')]));

    // ASSERT
    await waitFor(() => {
      expect(result.current.items[0].progressPercent).toEqual(75);
    });
    expect(result.current.items[0].status).toEqual('uploading');
  });

  it('given an unknown item id is removed, leaves the queue unchanged', async () => {
    // ARRANGE
    const requestUpload = vi.fn(() => new Promise<never>(() => {}));

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(requestUpload).toHaveBeenCalledTimes(1);
    });

    // ACT
    act(() => result.current.removeItem('not-a-real-id'));

    // ASSERT
    expect(result.current.items.map((item) => item.file.name)).toEqual(['Sonic.state1']);
    expect(result.current.items[0].status).toEqual('uploading');
  });

  it('given an item that has not failed, ignores a retry request', async () => {
    // ARRANGE
    const requestUpload = vi.fn(() => new Promise<never>(() => {}));

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register: vi.fn(),
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(requestUpload).toHaveBeenCalledTimes(1);
    });

    // ACT
    act(() => result.current.retryItem(result.current.items[0].id));

    // ASSERT
    expect(result.current.items[0].status).toEqual('uploading');
    expect(requestUpload).toHaveBeenCalledTimes(1);
  });

  it('given a failed transfer is retried, reuses the still-valid upload URL and registers the file', async () => {
    // ARRANGE
    const putSpy = vi
      .spyOn(axios, 'put')
      .mockRejectedValueOnce(new Error('Connection reset'))
      .mockResolvedValueOnce({});
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });
    const register = vi.fn().mockResolvedValue({});

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));
    await waitFor(() => {
      expect(result.current.items[0].errorCode).toEqual('upload_failed');
    });

    // ACT
    act(() => result.current.retryItem(result.current.items[0].id));

    // ASSERT
    await waitFor(() => {
      expect(result.current.items).toEqual([]);
    });
    expect(requestUpload).toHaveBeenCalledTimes(1);
    expect(putSpy).toHaveBeenCalledTimes(2);
    expect(register).toHaveBeenCalledWith({ uploadId: 101, kind: expect.any(String) });
  });

  it('given registering the upload fails with a known server code, marks the item as failed with that provided code', async () => {
    // ARRANGE
    vi.spyOn(axios, 'put').mockResolvedValue({});
    const requestUpload = vi
      .fn()
      .mockResolvedValue({ uploadId: 101, uploadUrl: 'https://uploads.test/state' });
    const register = vi.fn().mockRejectedValue(
      new AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, {
        data: { error: 'upload_missing' },
        status: 422,
      } as AxiosResponse),
    );

    const { result } = renderHook(() =>
      useAttachmentUploadQueue({
        existingFileCount: 0,
        register,
        requestUpload,
        rules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
      }),
    );

    // ACT
    act(() => result.current.addFiles([new File(['a'], 'Sonic.state1')]));

    // ASSERT
    await waitFor(() => {
      expect(result.current.items[0].status).toEqual('failed');
    });
    expect(result.current.items[0].errorCode).toEqual('upload_missing');
    expect(result.current.announcement).toEqual({
      type: 'failed',
      fileName: 'Sonic.state1',
      errorCode: 'upload_missing',
    });
  });
});
