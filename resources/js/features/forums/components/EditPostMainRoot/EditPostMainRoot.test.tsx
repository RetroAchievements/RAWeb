import * as UseShortcodeBodyPreviewModule from '@/common/hooks/useShortcodeBodyPreview';
import { render, screen, waitFor } from '@/test';
import {
  createForum,
  createForumCategory,
  createForumTopic,
  createForumTopicComment,
} from '@/test/factories';

import { EditPostMainRoot } from './EditPostMainRoot';

// Prevent the autosize textarea from flooding the console with errors.
window.scrollTo = vi.fn();

describe('Component: EditPostMainRoot', () => {
  it('renders without crashing', async () => {
    // ARRANGE
    const category = createForumCategory();
    const forum = createForum({ category });
    const forumTopic = createForumTopic({ forum });
    const forumTopicComment = createForumTopicComment({ forumTopic });

    const { container } = render<App.Data.EditForumTopicCommentPageProps>(<EditPostMainRoot />, {
      pageProps: {
        forumTopicComment,
      },
    });

    // ASSERT
    expect(container).toBeTruthy();
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /submit/i })).toBeEnabled();
    });
  });

  it('displays breadcrumbs', async () => {
    // ARRANGE
    const category = createForumCategory();
    const forum = createForum({ category });
    const forumTopic = createForumTopic({ forum });
    const forumTopicComment = createForumTopicComment({ forumTopic });

    render<App.Data.EditForumTopicCommentPageProps>(<EditPostMainRoot />, {
      pageProps: {
        forumTopicComment,
      },
    });

    // ASSERT
    expect(screen.getByRole('navigation', { name: /breadcrumb/i })).toBeVisible();
    expect(screen.getByRole('link', { name: /forum index/i })).toBeVisible();
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /submit/i })).toBeEnabled();
    });
  });

  it('does not render the preview card when preview content is not present', async () => {
    // ARRANGE
    const category = createForumCategory();
    const forum = createForum({ category });
    const forumTopic = createForumTopic({ forum });
    const forumTopicComment = createForumTopicComment({ forumTopic });

    render<App.Data.EditForumTopicCommentPageProps>(<EditPostMainRoot />, {
      pageProps: {
        forumTopicComment,
      },
    });

    // ASSERT
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /submit/i })).toBeEnabled();
    });
    expect(screen.queryByTestId('preview-content')).not.toBeInTheDocument();
  });

  it('given preview content exists, displays it', async () => {
    // ARRANGE
    const category = createForumCategory();
    const forum = createForum({ category });
    const forumTopic = createForumTopic({ forum });
    const forumTopicComment = createForumTopicComment({ forumTopic });

    const mockPreviewContent = 'Test preview content.';

    vi.spyOn(UseShortcodeBodyPreviewModule, 'useShortcodeBodyPreview').mockReturnValue({
      initiatePreview: vi.fn(),
      previewContent: mockPreviewContent,
    } as any);

    render<App.Data.EditForumTopicCommentPageProps>(<EditPostMainRoot />, {
      pageProps: {
        forumTopicComment,
      },
    });

    // ASSERT
    expect(screen.getByTestId('preview-content')).toBeVisible();
    expect(screen.getByText(mockPreviewContent)).toBeVisible();
    await waitFor(() => {
      expect(screen.getByRole('button', { name: /submit/i })).toBeEnabled();
    });
  });
});
