import { render, screen } from '@/test';
import { createAchievement, createGame } from '@/test/factories';

import { AchievementGamePanel } from './AchievementGamePanel';

describe('Component: AchievementGamePanel', () => {
  it('displays the game title', () => {
    // ARRANGE
    const achievement = createAchievement({
      game: createGame({ title: 'Super Mario World' }),
    });

    render(<AchievementGamePanel />, {
      pageProps: { achievement },
    });

    // ASSERT
    expect(screen.getByText(/super mario world/i)).toBeVisible();
  });
});
