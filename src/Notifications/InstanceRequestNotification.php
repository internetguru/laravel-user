<?php

namespace InternetGuru\LaravelUser\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * Tells a manager of an instance that someone asks to join it.
 */
class InstanceRequestNotification extends InstanceNotification
{
    public string $instanceName;

    public string $membersUrl;

    public string $userName;

    public string $userEmail;

    public function __construct(Model $instance, User $user)
    {
        parent::__construct();
        $this->instanceName = Instances::name($instance);
        $this->membersUrl = Instances::membersUrl($instance);
        $this->userName = (string) $user->name;
        $this->userEmail = (string) $user->email;
    }

    protected function subjectLine(): string
    {
        return __('ig-user::instances.mail.request.subject', ['name' => $this->userName, 'instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        return [
            __('ig-user::instances.mail.request.intro', [
                'name' => $this->userName,
                'email' => $this->userEmail,
                'instance' => $this->instanceName,
            ]),
        ];
    }

    protected function actionText(): string
    {
        return __('ig-user::instances.mail.members-action');
    }

    protected function actionUrl(): string
    {
        return $this->membersUrl;
    }
}
