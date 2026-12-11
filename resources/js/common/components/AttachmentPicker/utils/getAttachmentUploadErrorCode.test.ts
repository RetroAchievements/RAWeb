import { AxiosError, type AxiosResponse } from 'axios';

import { getAttachmentUploadErrorCode } from './getAttachmentUploadErrorCode';

function buildAxiosError(data: unknown): AxiosError {
  return new AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, {
    data,
    status: 422,
  } as AxiosResponse);
}

describe('Util: getAttachmentUploadErrorCode', () => {
  it('given a non-axios error, returns the fallback code', () => {
    // ACT
    const result = getAttachmentUploadErrorCode(new Error('Network down'), 'request_failed');

    // ASSERT
    expect(result).toEqual('request_failed');
  });

  it('given an axios error with a known server error code, returns that provided code', () => {
    // ACT
    const result = getAttachmentUploadErrorCode(
      buildAxiosError({ error: 'upload_expired' }),
      'request_failed',
    );

    // ASSERT
    expect(result).toEqual('upload_expired');
  });

  it('given an axios error saying the file is already attached, returns that provided code', () => {
    // ACT
    const result = getAttachmentUploadErrorCode(
      buildAxiosError({ error: 'file_already_attached' }),
      'request_failed',
    );

    // ASSERT
    expect(result).toEqual('file_already_attached');
  });

  it('given an axios error with an unknown server error code, returns the fallback code', () => {
    // ACT
    const result = getAttachmentUploadErrorCode(
      buildAxiosError({ error: 'something_else' }),
      'upload_failed',
    );

    // ASSERT
    expect(result).toEqual('upload_failed');
  });

  it('given an axios error without a response, returns the fallback code', () => {
    // ACT
    const result = getAttachmentUploadErrorCode(
      new AxiosError('Network Error', 'ERR_NETWORK'),
      'request_failed',
    );

    // ASSERT
    expect(result).toEqual('request_failed');
  });
});
