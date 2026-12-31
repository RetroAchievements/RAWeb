import { render, screen } from '@/test';

import { WantToPlayReason } from './WantToPlayReason';

describe('Component: WantToPlayReason', () => {
  it('displays the correct label', () => {
    // ARRANGE
    render(<WantToPlayReason />);

    // ASSERT
    expect(screen.getByText(/in your backlog/i)).toBeVisible();
  });
});
