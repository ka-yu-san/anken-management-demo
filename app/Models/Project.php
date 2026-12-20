<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $fillable = ['title','client','user_id','due','progress','amount','memo'];

    protected static function booted(): void
    {
        static::saving(function (Project $project) {
            $project->completed_on = (int) $project->progress === 100
                ? ($project->completed_on ?? today()->toDateString()) : null;
        });
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeVisible($query, User $user)
    {
        return $user->is_admin ? $query : $query->where('user_id', $user->id);
    }

    public function stage(): string
    {
        return match ((int) $this->progress) {
            0 => '未着手', 100 => '完了', default => '進行中',
        };
    }

    public function alert(): ?string
    {
        if ($this->completed_on || $this->due > today()->addDays(3)->toDateString()) {
            return null;
        }
        return $this->due < today()->toDateString() ? '期限超過' : '納期まで3日以内';
    }
}
