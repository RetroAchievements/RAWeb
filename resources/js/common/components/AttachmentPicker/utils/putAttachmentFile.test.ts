import axios from 'axios';

import { putAttachmentFile } from './putAttachmentFile';

describe('Util: putAttachmentFile', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('given a file, uploads it as an octet stream and reports progress', async () => {
    // ARRANGE
    const putSpy = vi.spyOn(axios, 'put').mockImplementation(async (_url, _data, config) => {
      config?.onUploadProgress?.({ loaded: 3 } as Parameters<
        NonNullable<typeof config.onUploadProgress>
      >[0]);

      return {};
    });
    const onProgress = vi.fn();
    const abortController = new AbortController();
    const file = new File(['state'], 'Sonic.state1');

    // ACT
    await putAttachmentFile('https://uploads.test/state', file, {
      onProgress,
      signal: abortController.signal,
    });

    // ASSERT
    expect(putSpy).toHaveBeenCalledWith(
      'https://uploads.test/state',
      file,
      expect.objectContaining({
        headers: { 'Content-Type': 'application/octet-stream' },
        signal: abortController.signal,
      }),
    );
    expect(onProgress).toHaveBeenCalledWith(3);
  });
});
