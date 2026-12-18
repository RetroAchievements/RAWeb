<?php

declare(strict_types=1);

namespace App\Models;

use App\Platform\Enums\AttachmentKind;
use App\Support\Database\Eloquent\BaseModel;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Attachment extends BaseModel
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    protected $table = 'attachments';

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'user_id',
        'kind',
        'storage_key',
        'file_name',
        'size_bytes',
        'etag',
        'emulator_id',
        'emulator_version',
        'emulator_core',
    ];

    protected $casts = [
        'kind' => AttachmentKind::class,
        'size_bytes' => 'integer',
    ];

    protected static function newFactory(): AttachmentFactory
    {
        return AttachmentFactory::new();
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
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Emulator, $this>
     */
    public function emulator(): BelongsTo
    {
        return $this->belongsTo(Emulator::class, 'emulator_id', 'id');
    }

    // == scopes
}
