import userEvent from '@testing-library/user-event';

import { fireEvent, render, screen } from '@/test';

import { AttachmentDropZone } from './AttachmentDropZone';

describe('Component: AttachmentDropZone', () => {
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
});
