<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Workshop extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    public const PRESETS = [
        'Workshop Software Development',
        'Workshop Media & Design',
        'Workshop Techniek',
        'Workshop Zorg & Welzijn',
        'Workshop Ondernemen',
    ];

    protected $fillable = [
        'text',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    public static function normalize(string $text): string
    {
        return mb_strtolower(trim($text));
    }

    public static function ensureCatalog(): void
    {
        foreach (self::PRESETS as $preset) {
            self::remember($preset);
        }

        WorkshopOption::query()->orderBy('id')->pluck('text')->each(function ($text): void {
            if (is_string($text) && trim($text) !== '') {
                self::remember($text);
            }
        });
    }

    public static function remember(string $text): self
    {
        $trimmed = trim($text);
        $existing = self::findByName($trimmed);

        if ($existing) {
            return $existing;
        }

        return self::query()->create([
            'text' => $trimmed,
            'archived_at' => null,
        ]);
    }

    public static function findByName(string $text): ?self
    {
        $key = self::normalize($text);

        if ($key === '') {
            return null;
        }

        return self::query()->get()->first(
            fn (self $workshop) => self::normalize($workshop->text) === $key,
        );
    }

    public static function isArchived(string $text): bool
    {
        $workshop = self::findByName($text);

        if ($workshop?->archived_at) {
            return true;
        }

        $key = self::normalize($text);

        return WorkshopOption::query()->get()->contains(
            fn (WorkshopOption $option) => self::normalize($option->text) === $key && $option->archived_at !== null,
        );
    }

    /**
     * @return list<string>
     */
    public static function archivedNames(): array
    {
        self::ensureCatalog();

        return self::query()
            ->whereNotNull('archived_at')
            ->orderBy('text')
            ->pluck('text')
            ->all();
    }

    /**
     * @return Collection<int, self>
     */
    public static function archived(): Collection
    {
        self::ensureCatalog();

        return self::query()
            ->whereNotNull('archived_at')
            ->orderByDesc('archived_at')
            ->orderBy('text')
            ->get();
    }

    public static function archiveByName(string $text): self
    {
        $workshop = self::remember($text);
        $archivedAt = now();

        $workshop->update(['archived_at' => $archivedAt]);
        self::syncOptionArchiveState($workshop->text, $archivedAt);

        return $workshop->fresh();
    }

    public static function restoreByName(string $text): ?self
    {
        $workshop = self::findByName($text);

        if (! $workshop) {
            return null;
        }

        $workshop->update(['archived_at' => null]);
        self::syncOptionArchiveState($workshop->text, null);

        return $workshop->fresh();
    }

    private static function syncOptionArchiveState(string $text, mixed $archivedAt): void
    {
        $key = self::normalize($text);

        WorkshopOption::query()->get()->each(function (WorkshopOption $option) use ($key, $archivedAt): void {
            if (self::normalize($option->text) !== $key) {
                return;
            }

            $option->update(['archived_at' => $archivedAt]);
        });
    }
}
