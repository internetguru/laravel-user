<?php

namespace InternetGuru\LaravelUser\Notifications;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\Instances;

class InstanceInvitationAcceptedNotification extends InstanceNotification
{
    public string $instanceName;

    public string $membersUrl;

    public string $userName;

    public string $userEmail;

    public string $roleValue;

    /** @param  Role  $role */
    public function __construct(?Model $instance, User $user, BackedEnum $role)
    {
        parent::__construct();
        $this->instanceName = $this->targetName($instance);
        $this->membersUrl = $instance === null ? Application::usersUrl() : Instances::membersUrl($instance);
        $this->userName = (string) $user->name;
        $this->userEmail = (string) $user->email;
        $this->roleValue = (string) $role->value;
    }

    protected function subjectLine(): string
    {
        return __($this->application ? 'ig-user::instances.mail.accepted.app.subject' : 'ig-user::instances.mail.accepted.subject', ['name' => $this->userName, 'instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        return [
            __($this->application ? 'ig-user::instances.mail.accepted.app.intro' : 'ig-user::instances.mail.accepted.intro', [
                'name' => $this->userName,
                'email' => $this->userEmail,
                'instance' => $this->instanceName,
                'role' => $this->roleLabel($this->roleValue),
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
