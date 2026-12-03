<?php

namespace InternetGuru\LaravelUser\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * @property string $instance_type
 * @property int $instance_id
 */
trait BelongsToInstance
{
    private ?Model $resolvedInstance = null;

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForInstance(Builder $query, Model $instance): Builder
    {
        return $query
            ->where($this->qualifyColumn('instance_type'), Instances::alias($instance))
            ->where($this->qualifyColumn('instance_id'), $instance->getKey());
    }

    public function resolveInstance(): ?Model
    {
        return $this->resolvedInstance ??= Instances::findByKey($this->instance_type, $this->instance_id);
    }
}
