import { render, screen } from '@/test';

import { SubsetButtonChip } from './SubsetButtonChip';

describe('Component: SubsetButtonChip', () => {
  it('displays the translated subset text', () => {
    // ARRANGE
    render(<SubsetButtonChip />);

    // ASSERT
    expect(screen.getByText(/subset/i)).toBeVisible();
  });
});
