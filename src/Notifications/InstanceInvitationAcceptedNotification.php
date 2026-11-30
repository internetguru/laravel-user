<?php

namespace InternetGuru\LaravelUser\Notifications;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * Tells a manager of an instance that someone joined it through an invitation.
 */
class InstanceInvitationAcceptedNotification extends InstanceNotification
{
    public string $instanceName;

    public string $membersUrl;

    public string $userName;

    public string $userEmail;

    public string $roleValue;

    /**
     * @param  Role  $role
     */
    public function __construct(Model $instance, User $user, BackedEnum $role)
    {
        parent::__construct();
        $this->instanceName = Instances::name($instance);
        $this->membersUrl = Instances::membersUrl($instance);
        $this->userName = (string) $user->name;
        $this->userEmail = (string) $user->email;
        $this->roleValue = (string) $role->value;
    }

    protected function subjectLine(): string
    {
        return __('ig-user::instances.mail.accepted.subject', ['name' => $this->userName, 'instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        $role = Instances::role($this->roleValue);

        return [
            __('ig-user::instances.mail.accepted.intro', [
                'name' => $this->userName,
                'email' => $this->userEmail,
                'instance' => $this->instanceName,
                'role' => $role === null ? $this->roleValue : Instances::roleLabel($role),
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
