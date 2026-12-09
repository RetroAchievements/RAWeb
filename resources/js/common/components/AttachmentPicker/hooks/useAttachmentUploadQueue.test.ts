import axios from 'axios';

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
});
