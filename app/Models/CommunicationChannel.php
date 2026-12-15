<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommunicationChannel extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $casts = ['secret' => 'encrypted', 'enabled' => 'boolean', 'checked_at' => 'datetime'];

    public function metaSenderMatchesCredentials(): bool
    {
        $settings = json_decode($this->secret ?? '{}', true);
        $phoneId = $settings['phone_number_id'] ?? null;

        return (is_string($phoneId) || is_int($phoneId))
            && ctype_digit((string) $phoneId) && $this->sender === (string) $phoneId;
    }
}
