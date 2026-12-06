<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MensajeConversacion extends Model
{
    use HasFactory;

    protected $table = 'mensajes_conversacion';

    public const ATTACHMENT_RULE = 'nullable|file|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv|max:10240';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (Auth::check() && ! $model->owner_id) {
                $model->owner_id = Auth::user()->getOwnerId();
            }
        });
    }

    protected $fillable = [
        'owner_id',
        'conversacion_id',
        'sender_id',
        'receiver_id',
        'contenido',
        'file_path',
        'file_name',
        'leido',
    ];

    protected function casts(): array
    {
        return [
            'leido' => 'boolean',
        ];
    }

    public static function originalAttachmentName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        return Str::limit(trim(preg_replace('/[[:cntrl:]]/', '', $name)), 255, '');
    }

    public function attachmentName(): ?string
    {
        return $this->file_path ? ($this->file_name ?: basename($this->file_path)) : null;
    }

    public function attachmentUrl(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        return url(URL::temporarySignedRoute(
            'api.marketplace.order-messages.attachment',
            now()->addMinutes(10),
            ['message' => $this->id],
            absolute: false,
        ));
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(Conversacion::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
