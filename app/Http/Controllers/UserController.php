<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\FindUserByIdentifierAction;
use App\Http\Controller;
use App\Models\User;
use App\Platform\Actions\RequestAccountDeletionAction;
use Exception;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    public function permalink(string $ulid): Redirector|Application|RedirectResponse
    {
        $user = (new FindUserByIdentifierAction())->execute($ulid);

        $this->authorize('view', $user);

        return redirect(route('user.show', $user));
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('updateAvatar', $user);

        try {
            $avatarUrl = UploadAvatar($user->username, $request->imageData);

            return response()->json([
                'success' => true,
                'avatarUrl' => $avatarUrl,
            ]);
        } catch (Exception $exception) {
            $error = $exception->getMessage();

            // Handle specific error messages
            if ($error == 'Invalid file type' || $error == 'File too large') {
                return response()->json(['message' => $error], 400);
            }

            if (preg_match('/(not a .* file)/i', $exception->getMessage(), $match)) {
                return response()->json(['message' => ucfirst($match[0])], 400);
            }

            // Log unexpected errors and return a 500 error
            Log::error($exception->getMessage());

            return response()->json(['message' => __('legacy.error.server')], 500);
        }
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('updateAvatar', $user);

        removeAvatar($user->username);

        return response()->json(['success' => true]);
    }

    public function requestAccountDeletion(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('update', $user);

        (new RequestAccountDeletionAction())->execute($user);

        return response()->json(['success' => true]);
    }

    public function cancelAccountDeletion(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var User $user */
        $this->authorize('update', $user);

        cancelDeleteRequest($user->username);

        return response()->json(['success' => true]);
    }
}
