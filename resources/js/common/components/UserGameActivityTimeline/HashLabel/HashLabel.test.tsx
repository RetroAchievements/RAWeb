import userEvent from '@testing-library/user-event';

import { render, screen, waitFor } from '@/test';
import { createGameHash, createPlayerGameActivitySession } from '@/test/factories';

import { HashLabel } from './HashLabel';

describe('Component: HashLabel', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render(<HashLabel session={createPlayerGameActivitySession()} />);

    // ASSERT
    expect(container).toBeTruthy();
  });

  it('given the session has no game hash, shows the unknown hash message', () => {
    // ARRANGE
    render(<HashLabel session={createPlayerGameActivitySession({ gameHash: null })} />);

    // ASSERT
    expect(screen.getByText(/unknown hash/i)).toBeVisible();
  });

  it('given the session hash has no name, shows only the hash md5', () => {
    // ARRANGE
    render(
      <HashLabel
        session={createPlayerGameActivitySession({
          gameHash: createGameHash({ name: null, md5: '123412341234' }),
        })}
      />,
    );

    // ASSERT
    expect(screen.getByText('123412341234')).toBeVisible();
  });

  it('given the session hash has a name, shows it with an md5 tooltip', async () => {
    // ARRANGE
    render(
      <HashLabel
        session={createPlayerGameActivitySession({
          gameHash: createGameHash({ name: 'Final Fantasy III (USA)', md5: '123412341234' }),
        })}
      />,
    );

    // ACT
    await userEvent.hover(screen.getByText(/final fantasy iii/i));

    // ASSERT
    await waitFor(() => {
      expect(screen.getAllByText('123412341234')[0]).toBeVisible();
    });
  });

  it('given the session hash is from a multi-disc game, shows an indicator', () => {
    // ARRANGE
    render(
      <HashLabel
        session={createPlayerGameActivitySession({
          gameHash: createGameHash({
            name: 'Final Fantasy VII (USA) (Disc 1)',
            md5: '123412341234',
            isMultiDisc: true,
          }),
        })}
      />,
    );

    // ASSERT
    expect(screen.getByText(/this is a game with multiple discs/i)).toBeVisible();
  });
});
