<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $fillable = ['title','client','user_id','due','progress','amount','memo'];

    protected static function booted(): void
    {
        static::saving(fn (Project $project) => $project->syncCompletionDate());
    }

    private function syncCompletionDate(): void
    {
        $this->completed_on = (int) $this->progress === 100
            ? ($this->completed_on ?? today()->toDateString()) : null;
    }

    public function saveIfCurrent(User $actor, int $expectedVersion, array $attributes): bool
    {
        $this->fill($attributes);
        // A conditional bulk update does not fire the Eloquent saving event.
        $this->syncCompletionDate();

        return self::visible($actor)
            ->whereKey($this->getKey())
            ->where('lock_version', $expectedVersion)
            ->increment('lock_version', 1, $this->getDirty()) === 1;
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
