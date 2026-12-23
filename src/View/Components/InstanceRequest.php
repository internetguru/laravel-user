<?php

namespace InternetGuru\LaravelUser\View\Components;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use Illuminate\View\View;
use InternetGuru\LaravelUser\Models\UserInstanceRequest as JoinRequest;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\InstanceContext;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * The form to ask to join an instance; with `action` and no instance the application finds the instance from its own fields
 * in the slot, and with `application` it asks for a role in the whole application (`ig-user.role_requests`).
 */
class InstanceRequest extends Component
{
    public function __construct(public ?Model $instance = null, public ?string $action = null, public bool $application = false) {}

    public function shouldRender(): bool
    {
        if ($this->forApplication()) {
            return Application::requestsEnabled();
        }

        return Instances::enabled() && ($this->instance !== null || $this->action !== null);
    }

    public function render(): View
    {
        if ($this->forApplication()) {
            return view('ig-user::components.instance-request', [
                'state' => $this->applicationState(),
                'appName' => Application::name(),
                'instanceName' => null,
                'formAction' => route('users.requests.store'),
            ]);
        }

        return view('ig-user::components.instance-request', [
            'state' => $this->state(),
            'appName' => null,
            'instanceName' => $this->instance === null ? null : Instances::name($this->instance),
            'formAction' => $this->action ?? ($this->instance === null ? null : Instances::route('requests.store', $this->instance)),
        ]);
    }

    protected function forApplication(): bool
    {
        return $this->application;
    }

    /** @return 'guest'|'member'|'waiting'|'form' */
    protected function applicationState(): string
    {
        /** @var User|null $user */
        $user = auth()->user();

        return match (true) {
            $user === null => 'guest',
            Application::hasRole($user) => 'member',
            JoinRequest::query()->forApplication()->pending()->where('user_id', $user->getKey())->exists() => 'waiting',
            default => 'form',
        };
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
