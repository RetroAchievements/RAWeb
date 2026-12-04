<?php

declare(strict_types=1);

namespace App\Api\V2\Comments;

use App\Api\V2\BaseJsonApiResource;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Http\Request;
use LaravelJsonApi\Core\Document\Links;

/**
 * @property Comment $resource
 */
class CommentResource extends BaseJsonApiResource
{
    /**
     * Get the resource's attributes.
     *
     * @param Request|null $request
     */
    public function attributes($request): iterable
    {
        return [
            'authorAvatarUrl' => $this->authorAvatarUrl(),
            'authorDisplayName' => $this->resource->getAttribute('author_display_name') ?? $this->resource->userWithTrashed->display_name,
            'authorId' => $this->resource->getAttribute('author_ulid') ?? $this->resource->userWithTrashed->ulid,
            'body' => $this->resource->body,
            'permalink' => $this->resource->url,
            'submittedAt' => $this->resource->created_at,
        ];
    }

    /**
     * Get the resource's relationships.
     *
     * @param Request|null $request
     */
    public function relationships($request): iterable
    {
        return [
            'author' => $this->relation('author', 'userWithTrashed')->withoutLinks()->showDataIfLoaded(),
        ];
    }

    /**
     * @param Request|null $request
     */
    public function links($request): Links
    {
        return new Links();
    }

    private function authorAvatarUrl(): string
    {
        $authorUsername = $this->resource->getAttribute('author_username');

        if ($authorUsername) {
            return (new User(['username' => $authorUsername]))->avatar_url;
        }

        return $this->resource->userWithTrashed->avatar_url;
    }
}
