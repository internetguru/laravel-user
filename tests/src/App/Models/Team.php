<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Traits\HasInstanceMembers;

/**
 * Fixture instance: a unit of the application users hold a role in.
 *
 * @property string $name
 */
class Team extends Model
{
    use HasInstanceMembers;

    protected $fillable = ['name'];

    public function instanceUrl(): string
    {
        return url('/teams/' . $this->getKey());
    }
}
