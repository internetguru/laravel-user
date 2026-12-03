<?php

namespace InternetGuru\LaravelUser\View\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Models\UserInstanceRequest as JoinRequest;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\Instances;

/** The form to ask to join an instance; with `action` and no instance the application finds the instance from its own fields in the slot. */
class InstanceRequest extends Component
{
    public function __construct(public ?Model $instance = null, public ?string $action = null) {}

    public function shouldRender(): bool
    {
        return Instances::enabled() && ($this->instance !== null || $this->action !== null);
    }

    public function render(): View
    {
        return view('ig-user::components.instance-request', [
            'state' => $this->state(),
            'instanceName' => $this->instance === null ? null : Instances::name($this->instance),
            'formAction' => $this->action ?? ($this->instance === null ? null : Instances::route('requests.store', $this->instance)),
        ]);
    }

    /** @return 'guest'|'member'|'waiting'|'form' */
    protected function state(): string
    {
        $user = auth()->user();

        return match (true) {
            $user === null => 'guest',
            $this->instance === null => 'form',
            app(InstanceContext::class)->role($user, $this->instance) !== null => 'member',
            JoinRequest::query()->forInstance($this->instance)->pending()->where('user_id', $user->getAuthIdentifier())->exists() => 'waiting',
            default => 'form',
        };
    }
}
