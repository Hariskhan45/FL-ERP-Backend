<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
    ];

    protected $casts = [
        'value' => 'string', // Default cast, will be overridden by the logic below
    ];

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if ($key === 'value') {
            return $this->castValue($value);
        }

        return $value;
    }

    public function setAttribute($key, $value)
    {
        if ($key === 'value') {
            $value = $this->prepareForStorage($value);
        }

        return parent::setAttribute($key, $value);
    }

    protected function castValue($value)
    {
        return match ($this->type) {
            'integer' => (int)$value,
            'boolean' => (bool)$value,
            'json', 'array' => json_decode($value, true),
            'float' => (float)$value,
            default => $value,
        };
    }

    protected function prepareForStorage($value)
    {
        return match ($this->type) {
            'array', 'json' => json_encode($value),
            default => $value,
        };
    }
}
