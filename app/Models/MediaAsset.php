<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class MediaAsset extends Model
{
    protected $fillable = [
        'name',
        'alt',
        'disk',
        'path',
        'mime',
        'size',
        'width',
        'height',
    ];

    protected static function booted(): void
    {
        static::deleted(function (MediaAsset $asset) {
            Storage::disk($asset->disk)->delete($asset->path);
        });
    }

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPickerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'alt' => $this->alt,
            'url' => $this->url(),
            'width' => $this->width,
            'height' => $this->height,
            'size' => $this->size,
        ];
    }
}
