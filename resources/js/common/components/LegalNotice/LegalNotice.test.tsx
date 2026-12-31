import { render, screen } from '@/test';

import { LegalNotice } from './LegalNotice';

describe('Component: LegalNotice', () => {
  it('displays a necessary legal blurb', () => {
    // ARRANGE
    render(<LegalNotice />);

    // ASSERT
    expect(
      screen.getByText(
        /there are no copyright-protected roms available for download on retroachievements.org/i,
      ),
    ).toBeVisible();
  });
});
