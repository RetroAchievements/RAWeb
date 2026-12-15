import { formatFileSize } from './formatFileSize';

describe('Util: formatFileSize', () => {
  it('given fewer than 1,024 bytes, formats using the full bytes unit', () => {
    // ACT
    const result = formatFileSize(512, 'en_US');

    // ASSERT
    expect(result).toEqual('512 bytes');
  });

  it('given 1,024 bytes or more, formats using abbreviated units', () => {
    // ACT
    const kilobytes = formatFileSize(32768, 'en_US');
    const megabytes = formatFileSize(157286400, 'en_US');

    // ASSERT
    expect(kilobytes).toEqual('32 KB');
    expect(megabytes).toEqual('150 MB');
  });

  it('given a locale with its own kilobyte symbol, does not mangle that symbol', () => {
    // ACT
    const result = formatFileSize(32768, 'fr_FR');

    // ASSERT
    expect(result).toEqual('32\u202Fko');
  });
});
