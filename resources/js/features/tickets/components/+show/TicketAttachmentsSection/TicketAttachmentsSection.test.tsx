import { router } from '@inertiajs/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import type * as MotionReact from 'motion/react';
import { useReducedMotion } from 'motion/react';
import { route } from 'ziggy-js';

import type { AppGlobalProps } from '@/common/models';
import { createAuthenticatedUser } from '@/common/models';
import { render, screen, waitFor } from '@/test';
import {
  createAttachment,
  createAttachmentRules,
  createEmulator,
  createTicketListEntry,
  createUser,
} from '@/test/factories';

import { TicketAttachmentsSection } from './TicketAttachmentsSection';

vi.mock('motion/react', async (importOriginal) => ({
  ...(await importOriginal<typeof MotionReact>()),
  useReducedMotion: vi.fn(() => true),
}));

describe('Component: TicketAttachmentsSection', () => {
  beforeEach(() => {
    vi.mocked(useReducedMotion).mockReturnValue(true);
  });

  it('given an empty attachment list, renders nothing', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [],
      },
    });

    // ASSERT
    expect(screen.queryByRole('button', { name: /save states/i })).not.toBeInTheDocument();
  });

  it('given the user expands the section, lists each file with its kind, uploader, and date', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'battery_save',
            fileName: 'Pokemon Crystal.srm',
            uploader: createUser({ displayName: 'Scott' }),
            createdAt: '2026-11-20T08:30:00Z',
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByRole('link', { name: /pokemon crystal\.srm/i })).toBeVisible();
    expect(screen.getByText(/battery save/i)).toBeVisible();
    expect(screen.getByText('Scott')).toBeVisible();
    expect(screen.getByText('Nov 20, 2026')).toBeVisible();
  });

  it('shows file size', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'battery_save',
            fileName: 'Zelda.srm',
            sizeBytes: 32768,
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByText('32 KB')).toBeVisible();
  });

  it('given a file, links it to the download route', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [createAttachment({ id: 501, fileName: 'Sonic 2.state3' })],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(route).toHaveBeenCalledWith('attachment.download', { attachment: 501 });
    expect(screen.getByRole('link', { name: /sonic 2\.state3/i })).toHaveAttribute('href');
  });

  it('given a save state, displays the emulator it was last played on', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'save_state',
            fileName: 'Sonic 2.state3',
            emulator: createEmulator({ name: 'RetroArch' }),
            emulatorVersion: '1.19.1',
            emulatorCore: 'genesis_plus_gx',
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByText('Last played on RetroArch 1.19.1 (genesis_plus_gx)')).toBeVisible();
  });

  it('given a battery save, does not show emulator details', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'battery_save',
            fileName: 'Pokemon Crystal.srm',
            emulator: createEmulator({ name: 'RetroArch' }),
            emulatorVersion: '1.19.1',
            emulatorCore: 'gambatte',
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByRole('link', { name: /pokemon crystal\.srm/i })).toBeVisible();
    expect(screen.queryByText(/retroarch/i)).not.toBeInTheDocument();
  });

  it('given an archive, labels it as an archive and shows the emulator it came from', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'archive',
            fileName: 'Advance Wars.zip',
            emulator: createEmulator({ name: 'RAVBA' }),
            emulatorVersion: '1.1.0',
            emulatorCore: null,
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByText('Archive')).toBeVisible();
    expect(screen.getByText(/ravba 1\.1\.0/i)).toBeVisible();
  });

  it('given a save state without emulator metadata, indicates the emulator is unknown', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [
          createAttachment({
            kind: 'save_state',
            fileName: 'community.state',
            emulator: undefined,
            emulatorVersion: undefined,
            emulatorCore: undefined,
          }),
        ],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByText('Unknown emulator')).toBeVisible();
  });

  it('given the viewer cannot add files, does not show a file picker', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: { createTicketAttachments: false },
        attachmentRules: createAttachmentRules(),
        attachments: [createAttachment({ fileName: 'Sonic 2.state3' })],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByRole('link', { name: /sonic 2\.state3/i })).toBeVisible();
    expect(screen.queryByRole('button', { name: /drop a save state/i })).not.toBeInTheDocument();
  });

  it('given the reporter can upload to a ticket with no attachments, renders the section with no count and the picker', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        isViewerReporter: true,
        can: { createTicketAttachments: true },
        attachmentRules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$', '\\.srm$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        attachments: [],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /^save states$/i }));

    // ASSERT
    expect(screen.getByRole('button', { name: /drop a save state/i })).toBeVisible();
    expect(screen.queryByRole('listitem')).not.toBeInTheDocument();
  });

  it('given a non-reporter on a ticket that already has files, still lets them upload one file', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post').mockReturnValue(new Promise(() => {}));

    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        isViewerReporter: false,
        can: { createTicketAttachments: true },
        attachmentRules: createAttachmentRules({ maxFiles: 1 }),
        attachments: [
          createAttachment({ id: 1, uploader: createUser({ displayName: 'Reporter' }) }),
          createAttachment({ id: 2, uploader: createUser({ displayName: 'Reporter' }) }),
        ],
      },
    });

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ACT
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Helper.state'),
    );

    // ASSERT
    expect(screen.getByText('Helper.state')).toBeVisible();
    expect(screen.queryByText(/you can only attach/i)).not.toBeInTheDocument();
  });

  it('given the reporter uploads a save state, registers it, reloads the page, and clears it from the upload queue', async () => {
    // ARRANGE
    const postSpy = vi
      .spyOn(axios, 'post')
      .mockResolvedValueOnce({
        data: { uploadId: 101, uploadUrl: 'https://uploads.test/state' },
      })
      .mockResolvedValueOnce({ data: { success: true } });
    const putSpy = vi.spyOn(axios, 'put').mockResolvedValue({});
    vi.mocked(router.reload).mockImplementationOnce((options) => {
      options?.onFinish?.({} as never);
    });

    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry({ id: 7311 }),
        isViewerReporter: true,
        can: { createTicketAttachments: true },
        attachmentRules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$', '\\.srm$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        attachments: [],
      },
    });

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    const stateFile = new File(['state'], 'Sonic 2.state3');

    // ACT
    await userEvent.upload(screen.getByLabelText(/choose save files/i), stateFile);

    // ASSERT
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /drop a save state/i })).toBeVisible();
    });
    expect(router.reload).toHaveBeenCalledWith({ onFinish: expect.any(Function) });
    expect(screen.queryByText('Sonic 2.state3')).not.toBeInTheDocument();

    expect(postSpy).toHaveBeenNthCalledWith(
      1,
      ['api.ticket.attachment-upload.store', { ticket: 7311 }],
      { fileName: 'Sonic 2.state3', sizeBytes: 5 },
    );
    expect(putSpy).toHaveBeenCalledWith(
      'https://uploads.test/state',
      stateFile,
      expect.objectContaining({ headers: { 'Content-Type': 'application/octet-stream' } }),
    );
    expect(postSpy).toHaveBeenNthCalledWith(2, ['api.ticket.attachment.store', { ticket: 7311 }], {
      uploadId: 101,
      kind: 'save_state',
    });
    expect(postSpy).toHaveBeenCalledTimes(2);
  });

  it('given attachments on the ticket, displays the attachment count in the section header', () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [createAttachment({ id: 1 }), createAttachment({ id: 2 })],
      },
    });

    // ASSERT
    expect(screen.getByRole('button', { name: /save states \(2\)/i })).toBeVisible();
  });

  it('given the section is collapsed and reopened, preserves in-progress uploads', async () => {
    // ARRANGE
    vi.spyOn(axios, 'post').mockReturnValue(new Promise<never>(() => {}));

    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: { createTicketAttachments: true },
        attachmentRules: {
          maxFileSizeBytes: 157286400,
          maxFiles: 5,
          uploadUrlLifetimeMinutes: 15,
          fileNamePatterns: ['\\.state\\d*$', '\\.srm$'],
          batterySaveFileNamePatterns: ['\\.srm$'],
          archiveFileNamePatterns: ['\\.zip$'],
        },
        attachments: [],
      },
    });

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));
    await userEvent.upload(
      screen.getByLabelText(/choose save files/i),
      new File(['state'], 'Sonic 2.state3'),
    );

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));
    await waitFor(() => {
      expect(screen.queryByLabelText(/choose save files/i)).not.toBeInTheDocument();
    });
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByRole('button', { name: /remove sonic 2\.state3/i })).toBeVisible();
  });

  it('given the viewer deletes a file, makes the delete API call, reloads the attachments, and removes the file from the list', async () => {
    // ARRANGE
    const deleteSpy = vi.spyOn(axios, 'delete').mockResolvedValueOnce({ data: { success: true } });

    const pageProps: Partial<App.Platform.Data.TicketShowPageProps> = {
      ticket: createTicketListEntry({ id: 7311 }),
      can: {},
      attachmentRules: createAttachmentRules(),
      attachments: [createAttachment({ id: 908, fileName: 'wrong.state', canDelete: true })],
    };

    const { rerender } = render<App.Platform.Data.TicketShowPageProps>(
      <TicketAttachmentsSection />,
      { pageProps },
    );

    vi.mocked(router.reload).mockImplementationOnce((options) => {
      pageProps.attachments = [];
      rerender(<TicketAttachmentsSection />);
      options?.onFinish?.({} as never);
    });

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /delete wrong\.state/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.queryByRole('link', { name: /wrong\.state/i })).not.toBeInTheDocument();
    });
    expect(router.reload).toHaveBeenCalledWith({
      only: ['attachments', 'can'],
      onFinish: expect.any(Function),
    });
    expect(deleteSpy).toHaveBeenCalledWith([
      'api.ticket.attachment.destroy',
      { ticket: 7311, attachment: 908 },
    ]);
  });

  it('given the viewer cannot delete a file, does not show a delete button', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        ticket: createTicketListEntry(),
        can: {},
        attachmentRules: createAttachmentRules(),
        attachments: [createAttachment({ fileName: 'theirs.state', canDelete: false })],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByRole('link', { name: /theirs\.state/i })).toBeVisible();
    expect(screen.queryByRole('button', { name: /delete/i })).not.toBeInTheDocument();
  });

  it('given a reload takes away the users permission to upload, hides the file picker', async () => {
    // ARRANGE
    const pageProps: Partial<App.Platform.Data.TicketShowPageProps> = {
      ticket: createTicketListEntry(),
      isViewerReporter: true,
      can: { createTicketAttachments: true },
      attachmentRules: createAttachmentRules({ maxFiles: 5 }),
      attachments: [createAttachment({ id: 1, fileName: 'Sonic 2.state3' })],
    };

    const { rerender } = render<App.Platform.Data.TicketShowPageProps>(
      <TicketAttachmentsSection />,
      { pageProps },
    );

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));
    expect(screen.getByLabelText(/choose save files/i)).toBeInTheDocument();

    // ACT
    pageProps.can = { createTicketAttachments: false };
    rerender(<TicketAttachmentsSection />);

    // ASSERT
    await waitFor(() => {
      expect(screen.queryByLabelText(/choose save files/i)).not.toBeInTheDocument();
    });
    expect(screen.getByRole('link', { name: /sonic 2\.state3/i })).toBeVisible();
  });

  it('given a reload hides the picker because the ticket reached its file limit, says the ticket is full', async () => {
    // ARRANGE
    const pageProps: Partial<App.Platform.Data.TicketShowPageProps & AppGlobalProps> = {
      auth: { user: createAuthenticatedUser({ displayName: 'Scott' }) },
      ticket: createTicketListEntry({ state: 'open' }),
      isViewerReporter: true,
      can: { createTicketAttachments: true },
      attachmentRules: createAttachmentRules({ maxFiles: 2 }),
      attachments: [createAttachment({ id: 1, uploader: createUser({ displayName: 'Scott' }) })],
    };

    const { rerender } = render<App.Platform.Data.TicketShowPageProps>(
      <TicketAttachmentsSection />,
      { pageProps },
    );

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ACT
    pageProps.can = { createTicketAttachments: false };
    pageProps.attachments = [
      createAttachment({ id: 1, uploader: createUser({ displayName: 'Scott' }) }),
      createAttachment({ id: 2, uploader: createUser({ displayName: 'Scott' }) }),
    ];
    rerender(<TicketAttachmentsSection />);

    // ASSERT
    await waitFor(() => {
      expect(screen.queryByLabelText(/choose save files/i)).not.toBeInTheDocument();
    });
    expect(screen.getByText(/this ticket has the maximum of 2 files/i)).toBeVisible();
  });

  it('given a non-reporter who has already added a file, says only the reporter can add more files', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        auth: { user: createAuthenticatedUser({ displayName: 'Scott' }) },
        ticket: createTicketListEntry({ state: 'open' }),
        isViewerReporter: false,
        can: { createTicketAttachments: false },
        attachmentRules: createAttachmentRules({ maxFiles: 1 }),
        attachments: [createAttachment({ id: 1, uploader: createUser({ displayName: 'Scott' }) })],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.getByText(/only the reporter can add more files/i)).toBeVisible();
    expect(screen.queryByText(/maximum of/i)).not.toBeInTheDocument();
    expect(screen.queryByLabelText(/choose save files/i)).not.toBeInTheDocument();
  });

  it('given a closed ticket which is at its file limit, does not explain the missing picker', async () => {
    // ARRANGE
    render<App.Platform.Data.TicketShowPageProps>(<TicketAttachmentsSection />, {
      pageProps: {
        auth: { user: createAuthenticatedUser({ displayName: 'Scott' }) },
        ticket: createTicketListEntry({ state: 'closed' }),
        isViewerReporter: true,
        can: { createTicketAttachments: false },
        attachmentRules: createAttachmentRules({ maxFiles: 1 }),
        attachments: [createAttachment({ id: 1, uploader: createUser({ displayName: 'Scott' }) })],
      },
    });

    // ACT
    await userEvent.click(screen.getByRole('button', { name: /save states/i }));

    // ASSERT
    expect(screen.queryByText(/maximum of/i)).not.toBeInTheDocument();
    expect(screen.queryByText(/only the reporter/i)).not.toBeInTheDocument();
  });

  it('given a reload removes the only attached file and restores the users permission to upload, empties the list and shows the file picker again', async () => {
    // ARRANGE
    const pageProps: Partial<App.Platform.Data.TicketShowPageProps> = {
      ticket: createTicketListEntry(),
      isViewerReporter: true,
      can: { createTicketAttachments: false },
      attachmentRules: createAttachmentRules({ maxFiles: 1 }),
      attachments: [createAttachment({ id: 1, fileName: 'Sonic 2.state3' })],
    };

    const { rerender } = render<App.Platform.Data.TicketShowPageProps>(
      <TicketAttachmentsSection />,
      { pageProps },
    );

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));
    expect(screen.queryByLabelText(/choose save files/i)).not.toBeInTheDocument();

    // ACT
    pageProps.attachments = [];
    pageProps.can = { createTicketAttachments: true };
    rerender(<TicketAttachmentsSection />);

    // ASSERT
    expect(await screen.findByLabelText(/choose save files/i)).toBeInTheDocument();
    await waitFor(() => {
      expect(screen.queryByRole('link', { name: /sonic 2\.state3/i })).not.toBeInTheDocument();
    });
  });

  it('given the user allows motion, lists the files with the picker and removes them when a reload takes them away', async () => {
    // ARRANGE
    vi.mocked(useReducedMotion).mockReturnValue(false);

    const pageProps: Partial<App.Platform.Data.TicketShowPageProps> = {
      ticket: createTicketListEntry(),
      isViewerReporter: true,
      can: { createTicketAttachments: true },
      attachmentRules: createAttachmentRules({ maxFiles: 5 }),
      attachments: [
        createAttachment({ id: 1, kind: 'save_state', fileName: 'Sonic 2.state3' }),
        createAttachment({ id: 2, kind: 'battery_save', fileName: 'Sonic 2.srm' }),
      ],
    };

    const { rerender } = render<App.Platform.Data.TicketShowPageProps>(
      <TicketAttachmentsSection />,
      { pageProps },
    );

    await userEvent.click(screen.getByRole('button', { name: /save states/i }));
    expect(screen.getByRole('link', { name: /sonic 2\.state3/i })).toBeVisible();
    expect(screen.getByRole('link', { name: /sonic 2\.srm/i })).toBeVisible();
    expect(screen.getByLabelText(/choose save files/i)).toBeInTheDocument();

    // ACT
    pageProps.attachments = [];
    rerender(<TicketAttachmentsSection />);

    // ASSERT
    await waitFor(() => {
      expect(screen.queryByRole('link', { name: /sonic 2\.state3/i })).not.toBeInTheDocument();
    });
    expect(screen.queryByRole('link', { name: /sonic 2\.srm/i })).not.toBeInTheDocument();
    expect(screen.getByLabelText(/choose save files/i)).toBeInTheDocument();
  });
});
