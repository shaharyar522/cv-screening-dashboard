<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    /** Saved value, or the default from config/cv.php. Arrays are merged so new defaults still apply. */
    public static function read(string $key): mixed
    {
        $default = config("cv.defaults.$key");
        $row = static::find($key);
        if (! $row) {
            return $default;
        }

        return is_array($default) ? array_merge($default, (array) $row->value) : $row->value;
    }

    public static function write(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function limit(string $name): int
    {
        return (int) static::read('limits')[$name];
    }
}
