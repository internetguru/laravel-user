<?php

namespace InternetGuru\LaravelUser\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\Instances;

class InstanceRequestNotification extends InstanceNotification
{
    public string $instanceName;

    public string $membersUrl;

    public string $userName;

    public string $userEmail;

    public function __construct(?Model $instance, User $user)
    {
        parent::__construct();
        $this->instanceName = $this->targetName($instance);
        $this->membersUrl = $instance === null ? Application::usersUrl() : Instances::membersUrl($instance);
        $this->userName = (string) $user->name;
        $this->userEmail = (string) $user->email;
    }

    protected function subjectLine(): string
    {
        return __($this->application ? 'ig-user::instances.mail.request.app.subject' : 'ig-user::instances.mail.request.subject', ['name' => $this->userName, 'instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        return [
            __($this->application ? 'ig-user::instances.mail.request.app.intro' : 'ig-user::instances.mail.request.intro', [
                'name' => $this->userName,
                'email' => $this->userEmail,
                'instance' => $this->instanceName,
            ]),
        ];
    }

    protected function actionText(): string
    {
        return __($this->application ? 'ig-user::instances.mail.users-action' : 'ig-user::instances.mail.members-action');
    }

    protected function actionUrl(): string
    {
        return $this->membersUrl;
    }
}
