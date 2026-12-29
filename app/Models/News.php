<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    protected $fillable = [
        'club_id', 'title', 'body', 'video', 'has_video', 'tags', 'views'
    ];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    protected $casts = [
        'has_video' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function images()
    {
        return $this->hasMany(NewsImage::class);
    }

    protected static function booted()
    {
        static::saving(function (self $news) {
            if (is_null($news->club_id) && request()->has('club_id')) {
                $news->club_id = request()->input('club_id');
            }
            $hasUploadedVideo = request()->hasFile('video');
            $videoInput = request()->input('video');
            if ($hasUploadedVideo || !empty($videoInput)) {
                $news->has_video = true;
            } else {
                $news->has_video = !empty($news->video);
            }
        });
    }

    public function getTagsAttribute($value)
    {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return implode(', ', $decoded);
        }
        return $value;
    }

    public function setTagsAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['tags'] = json_encode($value, JSON_UNESCAPED_UNICODE);
        } elseif (is_string($value)) {
            $array = array_map('trim', explode(',', $value));
            $this->attributes['tags'] = json_encode($array, JSON_UNESCAPED_UNICODE);
        } else {
            $this->attributes['tags'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
    }
}
