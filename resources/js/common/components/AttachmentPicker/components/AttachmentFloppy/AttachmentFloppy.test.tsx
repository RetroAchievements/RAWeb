import type * as MotionReact from 'motion/react';
import { useReducedMotion } from 'motion/react';

import { render, waitFor } from '@/test';

import { AttachmentFloppy } from './AttachmentFloppy';

vi.mock('motion/react', async (importOriginal) => ({
  ...(await importOriginal<typeof MotionReact>()),
  useReducedMotion: vi.fn(() => false),
}));

describe('Component: AttachmentFloppy', () => {
  beforeEach(() => {
    vi.mocked(useReducedMotion).mockReturnValue(false);
  });

  it('given the finishes its reading animation, reports the read end', async () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(true);
    const onReadEnd = vi.fn();

    const { rerender } = render(<AttachmentFloppy onReadEnd={onReadEnd} state="leaning" />);

    // ACT
    rerender(<AttachmentFloppy onReadEnd={onReadEnd} state="reading" />);

    // ASSERT
    await waitFor(() => {
      expect(onReadEnd).toHaveBeenCalled();
    });
    expect(onReadEnd).toHaveBeenCalledOnce();
  });

  it('given the user prefers reduced motion, still reports that the read ended', async () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(true);
    const onReadEnd = vi.fn();

    // ACT
    render(<AttachmentFloppy onReadEnd={onReadEnd} state="reading" />);

    // ASSERT
    await waitFor(() => {
      expect(onReadEnd).toHaveBeenCalledOnce();
    });
  });
});
