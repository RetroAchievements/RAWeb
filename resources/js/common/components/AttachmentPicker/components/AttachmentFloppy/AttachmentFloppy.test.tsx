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

  it('given the floppy finishes its reading animation, reports that the read ended', async () => {
    // ARRANGE
    const onReadEnd = vi.fn();

    // ACT
    render(<AttachmentFloppy onReadEnd={onReadEnd} state="reading" />);

    // ASSERT
    await waitFor(
      () => {
        expect(onReadEnd).toHaveBeenCalledOnce();
      },
      { timeout: 3000 },
    );
  });

  it('given the floppy finishes leaning toward a dragged file, does not report a read end', async () => {
    // ARRANGE
    const onReadEnd = vi.fn();

    // ACT
    const { container } = render(<AttachmentFloppy onReadEnd={onReadEnd} state="leaning" />);

    // ASSERT
    const disk = container.querySelector('svg > g') as SVGGElement;
    await waitFor(() => {
      expect(disk.style.transform).toContain('rotate(-8deg)');
    });
    expect(onReadEnd).not.toHaveBeenCalled();
  });

  it('given the user prefers reduced motion, does not rotate the floppy on drag', () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(true);
    const onReadEnd = vi.fn();

    // ACT
    const { container } = render(<AttachmentFloppy onReadEnd={onReadEnd} state="leaning" />);

    // ASSERT
    const disk = container.querySelector('svg > g') as SVGGElement;
    expect(disk.style.transform).not.toContain('rotate');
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
