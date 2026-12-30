<?php

declare(strict_types=1);

use App\Models\User;

if (!function_exists('__res')) {
    function __res(string $resource = 'resource', int $amount = 2): array|string
    {
        return trans('resource.title', ['resource' => trans_choice("resource.$resource.title", $amount)]);
    }
}

if (!function_exists('resource_class')) {
    function resource_class(string $modelType): mixed
    {
        return Illuminate\Database\Eloquent\Relations\Relation::$morphMap[$modelType] ?? null;
    }
}

if (!function_exists('user')) {
    function user_avatar(User $user, string $display = 'name', string $iconSize = 'sm'): string
    {
        return view('components.user.avatar', ['user' => $user, 'display' => $display, 'iconSize' => $iconSize])
            ->render();
    }
}
