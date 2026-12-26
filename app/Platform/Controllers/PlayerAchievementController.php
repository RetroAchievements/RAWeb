<?php

declare(strict_types=1);

namespace App\Platform\Controllers;

use App\Http\Controller;
use App\Models\Achievement;
use App\Models\User;
use App\Platform\Actions\ResetPlayerProgressAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerAchievementController extends Controller
{
    public function destroy(Request $request, Achievement $achievement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        (new ResetPlayerProgressAction())->execute($user, achievementID: $achievement->id);

        return response()->json(['message' => __('legacy.success.reset')]);
    }
}
