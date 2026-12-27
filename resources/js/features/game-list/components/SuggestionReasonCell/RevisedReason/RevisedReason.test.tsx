import { render, screen } from '@/test';

import { RevisedReason } from './RevisedReason';

describe('Component: RevisedReason', () => {
  it('displays the correct label', () => {
    // ARRANGE
    render(<RevisedReason />);

    // ASSERT
    expect(screen.getByText(/revised/i)).toBeVisible();
  });
});
