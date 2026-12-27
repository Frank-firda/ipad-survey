<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class Workshop extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'text',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    /**
     * @return list<string>
     */
    public static function defaults(): array
    {
        return array_values(array_filter(
            array_map(
                fn ($name) => is_string($name) ? trim($name) : '',
                config('workshops.defaults', []),
            ),
            fn (string $name) => $name !== '',
        ));
    }

    public static function seedDefaults(): void
    {
        foreach (self::defaults() as $name) {
            self::findOrCreateByName($name);
        }
    }

    public static function findByName(string $text): ?self
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            return null;
        }

        return self::query()->where('text', $trimmed)->first();
    }

    public static function findByNameInsensitive(string $text): ?self
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            return null;
        }

        $exact = self::findByName($trimmed);

        if ($exact) {
            return $exact;
        }

        return self::query()
            ->whereRaw('lower(text) = ?', [mb_strtolower($trimmed)])
            ->first();
    }

    public static function findOrCreateByName(string $text): self
    {
        $trimmed = trim($text);
        $existing = self::findByName($trimmed);

        if ($existing) {
            return $existing;
        }

        $insensitive = self::findByNameInsensitive($trimmed);

        if ($insensitive) {
            throw ValidationException::withMessages([
                'workshops' => 'Er bestaat al een workshop met deze naam.',
            ]);
        }

        return self::query()->create([
            'text' => $trimmed,
            'archived_at' => null,
        ]);
    }

    public function workshopOptions(): HasMany
    {
        return $this->hasMany(WorkshopOption::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public static function archiveByName(string $text): self
    {
        return self::findOrCreateByName($text)->archive();
    }

    public static function restoreByName(string $text): ?self
    {
        $workshop = self::findByName($text);

        return $workshop?->restore();
    }

    public function archive(): self
    {
        if ($this->archived_at === null) {
            $this->forceFill(['archived_at' => now()])->save();
        }

        return $this->refresh();
    }

    public function restore(): self
    {
        if ($this->archived_at !== null) {
            $this->forceFill(['archived_at' => null])->save();
        }

        return $this->refresh();
    }

    public function renameTo(string $text): self
    {
        $trimmed = trim($text);

        if ($trimmed === '' || $trimmed === $this->text) {
            return $this;
        }

        $this->forceFill(['text' => $trimmed])->save();
        $this->workshopOptions()->update(['text' => $trimmed]);

        return $this->refresh();
    }

    /**
     * @return Collection<int, self>
     */
    public static function archived(): Collection
    {
        return self::query()
            ->whereNotNull('archived_at')
            ->orderByDesc('archived_at')
            ->orderBy('text')
            ->get();
    }

    /**
     * @return list<string>
     */
    public static function archivedNames(): array
    {
        return self::query()
            ->whereNotNull('archived_at')
            ->orderBy('text')
            ->pluck('text')
            ->all();
    }

    /**
     * @return Collection<int, self>
     */
    public static function activeCatalog(): Collection
    {
        return self::query()
            ->whereNull('archived_at')
            ->orderBy('text')
            ->get();
    }
}
