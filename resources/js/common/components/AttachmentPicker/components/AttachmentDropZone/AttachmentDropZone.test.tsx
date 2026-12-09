import userEvent from '@testing-library/user-event';
import type * as MotionReact from 'motion/react';
import { useAnimationControls, useReducedMotion } from 'motion/react';

import { createEvent, fireEvent, render, screen, waitFor } from '@/test';

import { AttachmentDropZone } from './AttachmentDropZone';

vi.mock('motion/react', async (importOriginal) => {
  const actual = await importOriginal<typeof MotionReact>();

  return {
    ...actual,
    useAnimationControls: vi.fn(actual.useAnimationControls),
    useReducedMotion: vi.fn(() => false),
  };
});

function getShakeStartSpy() {
  const controls = vi.mocked(useAnimationControls).mock.results[0].value;

  return vi.spyOn(controls, 'start');
}

function getDropZone(button: HTMLElement) {
  return button.parentElement as HTMLElement;
}

describe('Component: AttachmentDropZone', () => {
  beforeEach(() => {
    vi.mocked(useReducedMotion).mockReturnValue(false);
  });

  it('given the user clicks the empty zone, opens the file browser', async () => {
    // ARRANGE
    const onBrowse = vi.fn();

    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={onBrowse}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ACT
    await userEvent.click(
      screen.getByRole('button', { name: /drop a save state from just before the problem/i }),
    );

    // ASSERT
    expect(onBrowse).toHaveBeenCalledOnce();
  });

  it('given the user drops files on the empty zone, passes them along', () => {
    // ARRANGE
    const onDropFiles = vi.fn();

    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={onDropFiles}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const stateFile = new File(['state'], 'Chrono Trigger.state2');

    // ACT
    fireEvent.drop(screen.getByRole('button', { name: /drop a save state/i }), {
      dataTransfer: { files: [stateFile], types: ['Files'] },
    });

    // ASSERT
    expect(onDropFiles).toHaveBeenCalledWith([stateFile]);
  });

  it('given queued files, shows them in place of the prompt', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={false}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        <p>Chrono Trigger.state2</p>
      </AttachmentDropZone>,
    );

    // ASSERT
    expect(screen.getByText('Chrono Trigger.state2')).toBeVisible();
    expect(screen.queryByRole('button', { name: /drop a save state/i })).not.toBeInTheDocument();
  });

  it('given the user drops more files on a zone already holding one, passes them along', () => {
    // ARRANGE
    const onDropFiles = vi.fn();

    render(
      <AttachmentDropZone
        isEmpty={false}
        onBrowse={vi.fn()}
        onDropFiles={onDropFiles}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        <p>Chrono Trigger.state2</p>
      </AttachmentDropZone>,
    );

    const batterySave = new File(['srm'], 'Chrono Trigger.srm');

    // ACT
    fireEvent.drop(screen.getByText('Chrono Trigger.state2'), {
      dataTransfer: { files: [batterySave], types: ['Files'] },
    });

    // ASSERT
    expect(onDropFiles).toHaveBeenCalledWith([batterySave]);
  });

  it('given the user drags files over the zone, shows the dragging state and runs the leaning floppy animation', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const button = screen.getByRole('button', { name: /drop a save state/i });

    // ACT
    fireEvent.dragEnter(getDropZone(button), { dataTransfer: { types: ['Files'] } });

    // ASSERT
    expect(getDropZone(button)).toHaveAttribute('data-dragging', 'true');
    expect(button.querySelector('svg')).toHaveAttribute('data-state', 'leaning');
  });

  it('given the user drags text over the zone, does not show the dragging state', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const button = screen.getByRole('button', { name: /drop a save state/i });

    // ACT
    fireEvent.dragEnter(getDropZone(button), { dataTransfer: { types: ['text/plain'] } });

    // ASSERT
    expect(getDropZone(button)).toHaveAttribute('data-dragging', 'false');
    expect(button.querySelector('svg')).toHaveAttribute('data-state', 'idle');
  });

  it('given the user drags files over the zone, accepts them', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const dragOverEvent = createEvent.dragOver(
      getDropZone(screen.getByRole('button', { name: /drop a save state/i })),
      { dataTransfer: { types: ['Files'], dropEffect: 'none' } },
    );

    // ACT
    fireEvent(
      getDropZone(screen.getByRole('button', { name: /drop a save state/i })),
      dragOverEvent,
    );

    // ASSERT
    expect(dragOverEvent.defaultPrevented).toEqual(true);
    expect((dragOverEvent as DragEvent).dataTransfer?.dropEffect).toEqual('copy');
  });

  it('given the user drags text over the zone, leaves the browser default in place', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ACT
    const isNotCancelled = fireEvent.dragOver(
      getDropZone(screen.getByRole('button', { name: /drop a save state/i })),
      { dataTransfer: { types: ['text/plain'] } },
    );

    // ASSERT
    expect(isNotCancelled).toEqual(true);
  });

  it('given the prompt should fade in, starts it hidden and does the fade in animation', async () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={true}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ASSERT
    const button = screen.getByRole('button', { name: /drop a save state/i });
    expect(button).toHaveStyle({ opacity: '0' });
    await waitFor(() => {
      expect(button).toHaveStyle({ opacity: '1' });
    });
  });

  it('given the dragged files move from the zone onto a child, keeps the dragging state', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const button = screen.getByRole('button', { name: /drop a save state/i });
    const dropZone = getDropZone(button);

    fireEvent.dragEnter(dropZone, { dataTransfer: { types: ['Files'] } });

    // ACT
    fireEvent.dragEnter(button, { dataTransfer: { types: ['Files'] } });
    fireEvent.dragLeave(dropZone, { dataTransfer: { types: ['Files'] } });

    // ASSERT
    expect(dropZone).toHaveAttribute('data-dragging', 'true');
  });

  it('given the dragged files leave the zone entirely, clears the dragging state', () => {
    // ARRANGE
    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const button = screen.getByRole('button', { name: /drop a save state/i });
    const dropZone = getDropZone(button);

    fireEvent.dragEnter(dropZone, { dataTransfer: { types: ['Files'] } });
    fireEvent.dragEnter(button, { dataTransfer: { types: ['Files'] } });

    // ACT
    fireEvent.dragLeave(button, { dataTransfer: { types: ['Files'] } });
    fireEvent.dragLeave(dropZone, { dataTransfer: { types: ['Files'] } });

    // ASSERT
    expect(dropZone).toHaveAttribute('data-dragging', 'false');
    expect(button.querySelector('svg')).toHaveAttribute('data-state', 'idle');
  });

  it('given the user clicks the empty zone, plays the floppy read animation', async () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(true);

    render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const button = screen.getByRole('button', { name: /drop a save state/i });

    // ACT
    await userEvent.click(button);

    // ASSERT
    expect(button.querySelector('svg')).toHaveAttribute('data-state', 'reading');
    await waitFor(() => {
      expect(button.querySelector('svg')).toHaveAttribute('data-state', 'idle');
    });
  });

  it('given a file error, plays the shake animation over the drop zone', () => {
    // ARRANGE
    const { rerender } = render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const startSpy = getShakeStartSpy();

    // ACT
    rerender(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={{ code: 'file_too_large', fileName: 'Chrono Trigger.state2' }}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ASSERT
    expect(startSpy).toHaveBeenCalledWith(expect.objectContaining({ x: [0, -3, 3, -2, 2, 0] }));
  });

  it('given a file error that clears, does not shake the drop zone', () => {
    // ARRANGE
    const { rerender } = render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={{ code: 'file_too_large', fileName: 'Chrono Trigger.state2' }}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const startSpy = getShakeStartSpy();

    // ACT
    rerender(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ASSERT
    expect(startSpy).not.toHaveBeenCalled();
  });

  it('given the user prefers reduced motion, does not shake the drop zone on a file pick error', () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(true);

    const { rerender } = render(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={null}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    const startSpy = getShakeStartSpy();

    // ACT
    rerender(
      <AttachmentDropZone
        isEmpty={true}
        onBrowse={vi.fn()}
        onDropFiles={vi.fn()}
        pickError={{ code: 'file_empty', fileName: 'Chrono Trigger.state2' }}
        shouldPromptFadeIn={false}
      >
        {null}
      </AttachmentDropZone>,
    );

    // ASSERT
    expect(startSpy).not.toHaveBeenCalled();
  });
});
