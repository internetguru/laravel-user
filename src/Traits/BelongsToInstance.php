<?php

namespace InternetGuru\LaravelUser\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Support\Application;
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
        return $query->forTarget(Instances::alias($instance), $instance->getKey());
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForApplication(Builder $query): Builder
    {
        return $query->forTarget(Application::TYPE, Application::KEY);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForTarget(Builder $query, string $type, int|string $key): Builder
    {
        return $query
            ->where($this->qualifyColumn('instance_type'), $type)
            ->where($this->qualifyColumn('instance_id'), $key);
    }

    public function isForApplication(): bool
    {
        return $this->instance_type === Application::TYPE && (int) $this->instance_id === Application::KEY;
    }

    /** The instance, or null for the whole application and for an instance that is gone. */
    public function resolveInstance(): ?Model
    {
        if ($this->isForApplication()) {
            return null;
        }

        return $this->resolvedInstance ??= Instances::findByKey($this->instance_type, $this->instance_id);
    }
}
