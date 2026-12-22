<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportMessage extends Model
{
    use BelongsToTenant, HasFactory;

    public const SENDER_TENANT = 'tenant';

    public const SENDER_AI = 'ai';

    public const SENDER_PLATFORM = 'platform';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'support_conversation_id',
        'sender_type',
        'sender_user_id',
        'sender_name',
        'sender_email',
        'sender_role_label',
        'body',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'support_conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class);
    }

    public function isFromTenant(): bool
    {
        return $this->sender_type === self::SENDER_TENANT;
    }

    public function isFromAi(): bool
    {
        return $this->sender_type === self::SENDER_AI;
    }

    public function isFromPlatform(): bool
    {
        return $this->sender_type === self::SENDER_PLATFORM;
    }
}
