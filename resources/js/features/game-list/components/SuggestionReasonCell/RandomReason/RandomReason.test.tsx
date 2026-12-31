import { render, screen } from '@/test';

import { RandomReason } from './RandomReason';

describe('Component: RandomReason', () => {
  it('displays the correct label', () => {
    // ARRANGE
    render(<RandomReason />);

    // ASSERT
    expect(screen.getByText(/randomly selected/i)).toBeVisible();
  });
});
