import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { route } from 'ziggy-js';

import { createAuthenticatedUser } from '@/common/models';
import { render, screen, waitFor } from '@/test';

import { ChangeEmailAddressSectionCard } from './ChangeEmailAddressSectionCard';

describe('Component: ChangeEmailAddressSectionCard', () => {
  it('renders without crashing', () => {
    // ARRANGE
    const { container } = render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ASSERT
    expect(container).toBeTruthy();
  });

  it("displays the user's current email address on the screen", () => {
    // ARRANGE
    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ASSERT
    expect(screen.getByLabelText(/current email address/i)).toHaveTextContent('foo@bar.com');
    expect(screen.getByPlaceholderText('Enter your new email address')).toBeVisible();
    expect(screen.getByPlaceholderText('Confirm your new email address')).toBeVisible();
  });

  it('given the user attempts to submit without a matching email and confirm email, does not submit', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    const putSpy = vi.spyOn(axios, 'put');

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'bar@baz.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'aaaaa@bbbbb.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given the user attempts to submit without a valid email, does not submit', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    const putSpy = vi.spyOn(axios, 'put');

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'asdfasdfasdf');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'asdfasdfasdf');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given the user does not confirm the submit, does not submit the data to the server', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => false);
    const putSpy = vi.spyOn(axios, 'put').mockResolvedValueOnce({ success: true });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(putSpy).not.toHaveBeenCalled();
  });

  it('given the user attempts to submit with valid form input, submits the data to the server', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    const putSpy = vi.spyOn(axios, 'put').mockResolvedValueOnce({ success: true });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(putSpy).toHaveBeenCalledWith(route('api.settings.email.update'), {
      newEmail: 'valid@email.com',
      // this is sent to the server out of convenience, but the API layer doesn't actually use it
      confirmEmail: 'valid@email.com',
    });
  });

  it('given the user has roles attached, shows them a different confirmation message on submit', async () => {
    // ARRANGE
    const confirmSpy = vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    vi.spyOn(axios, 'put').mockResolvedValueOnce({ success: true });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        auth: { user: createAuthenticatedUser({ roles: ['developer'] }) },
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(confirmSpy).toHaveBeenCalledWith(
      'Changing your email address will revoke your privileges and you will need to have them restored by staff. Are you sure you want to do this?',
    );
  });

  it('given the user only has the supporter role, does not warn them about losing privileges', async () => {
    // ARRANGE
    const confirmSpy = vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    vi.spyOn(axios, 'put').mockResolvedValueOnce({ success: true });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        auth: { user: createAuthenticatedUser({ roles: ['supporter'] }) },
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(confirmSpy).toHaveBeenCalledWith('Are you sure you want to change your email address?');
  });

  it('given the user has the supporter role as well as some other role, still warns them about losing privileges', async () => {
    // ARRANGE
    const confirmSpy = vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    vi.spyOn(axios, 'put').mockResolvedValueOnce({ success: true });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        auth: { user: createAuthenticatedUser({ roles: ['supporter', 'developer'] }) },
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');

    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    expect(confirmSpy).toHaveBeenCalledWith(
      'Changing your email address will revoke your privileges and you will need to have them restored by staff. Are you sure you want to do this?',
    );
  });

  it('given the API returns a disposable email error, shows the appropriate error message', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    vi.spyOn(axios, 'put').mockRejectedValueOnce({
      response: {
        data: {
          message: 'provider is not allowed', // !! disposable email error
        },
      },
    });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'test@disposable.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'test@disposable.com');
    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/this email provider is not allowed/i)).toBeVisible();
    });
  });

  it('given the API returns an unexpected error, shows a generic error message', async () => {
    // ARRANGE
    vi.spyOn(window, 'confirm').mockImplementationOnce(() => true);
    vi.spyOn(axios, 'put').mockRejectedValueOnce({
      response: {
        data: {
          message: 'boom', // !!
        },
      },
    });

    render(<ChangeEmailAddressSectionCard />, {
      pageProps: {
        userSettings: { email: 'foo@bar.com' },
      },
    });

    // ACT
    await userEvent.type(screen.getByLabelText('New Email Address'), 'valid@email.com');
    await userEvent.type(screen.getByLabelText('Confirm New Email Address'), 'valid@email.com');
    await userEvent.click(screen.getByRole('button', { name: /update/i }));

    // ASSERT
    await waitFor(() => {
      expect(screen.getByText(/something went wrong/i)).toBeVisible();
    });
  });
});
