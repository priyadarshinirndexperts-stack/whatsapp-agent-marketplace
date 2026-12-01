<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

#[Fillable(['key', 'value', 'is_encrypted'])]
#[Hidden(['value'])]
class PlatformSetting extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    /**
     * Retrieve a decoded platform setting value by key.
     */
    public static function getValue(string $key, ?string $default = null): ?string
    {
        if (! Schema::hasTable('platform_settings')) {
            return $default;
        }

        $record = self::query()->where('key', $key)->first();

        if (! $record instanceof self || $record->value === null || $record->value === '') {
            return $default;
        }

        if ($record->is_encrypted) {
            try {
                return Crypt::decryptString($record->value);
            } catch (Throwable) {
                return $default;
            }
        }

        return $record->value;
    }

    /**
     * Store or clear a platform setting value by key.
     */
    public static function setValue(string $key, ?string $value, bool $encrypt = false): void
    {
        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            self::query()->where('key', $key)->delete();

            return;
        }

        self::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $encrypt ? Crypt::encryptString($trimmed) : $trimmed,
                'is_encrypted' => $encrypt,
            ]
        );
    }
}
