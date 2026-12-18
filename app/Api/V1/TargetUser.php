<?php

declare(strict_types=1);

namespace App\Api\V1;

use App\Actions\FindUserByIdentifierAction;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The user named by the `u` query parameter of a legacy web API request.
 * The banned-user check and the API script both need this user.
 * We force the lookup to run only once per request so later calls can reuse
 * the result.
 */
class TargetUser
{
    public static function fromRequest(Request $request): ?User
    {
        return once(function () use ($request): ?User {
            $identifier = $request->query('u');
            if (!is_string($identifier) || $identifier === '') {
                return null;
            }

            return (new FindUserByIdentifierAction())->execute($identifier);
        });
    }
}
