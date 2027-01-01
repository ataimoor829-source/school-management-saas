<?php

namespace App\Models;

use App\Enums\MessageType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Not tenant-scoped through BelongsToSchool: rows with school_id = NULL are
 * platform defaults visible to every school; a school may override them.
 */
class MessageTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => MessageType::class, 'is_active' => 'boolean'];
    }

    /** The school's own template if it has one, else the platform default. */
    public static function resolve(MessageType $type, string $locale): ?self
    {
        $schoolId = app(TenantContext::class)->id();

        return static::query()
            ->where('type', $type)
            ->where('locale', $locale)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('school_id')->when($schoolId, fn ($q) => $q->orWhere('school_id', $schoolId)))
            ->orderByRaw('school_id IS NULL')   // school override first
            ->first();
    }

    /** Replace {placeholders} with values. */
    public function render(array $values): string
    {
        return strtr($this->body, collect($values)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}
