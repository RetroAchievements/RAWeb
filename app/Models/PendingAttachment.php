<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Attachments\AttachmentStorage;
use App\Support\Database\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PendingAttachment extends BaseModel
{
    use Prunable;

    protected $table = 'attachment_pending_uploads';

    protected $fillable = [
        'user_id',
        'attachable_type',
        'attachable_id',
        'file_name',
        'size_bytes',
        'expires_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'expires_at' => 'datetime',
    ];

    /**
     * @return Builder<PendingAttachment>
     */
    public function prunable(): Builder
    {
        return $this->where('expires_at', '<', now()->subDay());
    }

    protected function pruning(): void
    {
        $storage = app(AttachmentStorage::class);
        $storage->delete($storage->pendingKey($this->id));
    }

    // == accessors

    // == mutators

    // == relations

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // == scopes
}
