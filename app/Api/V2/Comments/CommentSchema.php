<?php

declare(strict_types=1);

namespace App\Api\V2\Comments;

use App\Models\Comment;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use LaravelJsonApi\Eloquent\Contracts\Paginator;
use LaravelJsonApi\Eloquent\Fields\DateTime;
use LaravelJsonApi\Eloquent\Fields\ID;
use LaravelJsonApi\Eloquent\Fields\Relations\BelongsTo;
use LaravelJsonApi\Eloquent\Fields\Str;
use LaravelJsonApi\Eloquent\Filters\WhereIdIn;
use LaravelJsonApi\Eloquent\Pagination\PagePagination;
use LaravelJsonApi\Eloquent\Schema;

class CommentSchema extends Schema
{
    /**
     * The model the schema corresponds to.
     */
    public static string $model = Comment::class;

    /**
     * Default pagination parameters when client doesn't provide any.
     * This prevents unbounded result sets.
     */
    protected ?array $defaultPagination = ['number' => 1];

    /**
     * Default sort order when client doesn't provide any.
     */
    protected $defaultSort = 'submittedAt';

    /**
     * Get the resource type.
     */
    public static function type(): string
    {
        return 'comments';
    }

    /**
     * Get the resource fields.
     */
    public function fields(): array
    {
        return [
            ID::make(),

            Str::make('body')->readOnly(),
            Str::make('authorAvatarUrl')->readOnly(),
            Str::make('authorDisplayName')->readOnly(),
            Str::make('authorId')->readOnly(),
            Str::make('permalink')->readOnly(),
            DateTime::make('submittedAt', 'created_at')->sortable()->readOnly(),

            BelongsTo::make('author', 'userWithTrashed')->type('users')->readOnly(),
        ];
    }

    /**
     * Which attributes can be null in a response.
     *
     * @return array<string, bool>
     */
    public function attributeNullability(): array
    {
        return [
            'body' => false,
            'authorAvatarUrl' => false,
            'authorDisplayName' => false,
            'authorId' => false,
            'permalink' => false,
            'submittedAt' => false,
        ];
    }

    /**
     * Get the resource filters.
     */
    public function filters(): array
    {
        return [
            WhereIdIn::make($this)->delimiter(','),
        ];
    }

    /**
     * Get the resource paginator.
     */
    public function pagination(): ?Paginator
    {
        return PagePagination::make()
            ->withDefaultPerPage(50);
    }

    /**
     * @param Relation<Comment, Model, mixed> $query
     * @return Relation<Comment, Model, mixed>
     */
    public function relatableQuery(?Request $request, Relation $query): Relation
    {
        // Ticket pages show replies from deleted accounts.
        $authorRelation = $query->getParent() instanceof Ticket ? 'userWithTrashed' : 'user';

        return $query
            ->notAutomated()
            ->whereHas($authorRelation)
            ->withAggregate("{$authorRelation} as author_display_name", 'display_name')
            ->withAggregate("{$authorRelation} as author_username", 'username')
            ->withAggregate("{$authorRelation} as author_ulid", 'ulid');
    }
}
