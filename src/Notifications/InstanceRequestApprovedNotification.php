<?php

namespace InternetGuru\LaravelUser\Notifications;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * Tells the person who asked to join an instance that they are in.
 */
class InstanceRequestApprovedNotification extends InstanceNotification
{
    public string $instanceName;

    public string $instanceUrl;

    public string $roleValue;

    /**
     * @param  Role  $role
     */
    public function __construct(Model $instance, BackedEnum $role)
    {
        parent::__construct();
        $this->instanceName = Instances::name($instance);
        $this->instanceUrl = Instances::url($instance);
        $this->roleValue = (string) $role->value;
    }

    protected function subjectLine(): string
    {
        return __('ig-user::instances.mail.approved.subject', ['instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        $role = Instances::role($this->roleValue);

        return [
            __('ig-user::instances.mail.approved.intro', [
                'instance' => $this->instanceName,
                'role' => $role === null ? $this->roleValue : Instances::roleLabel($role),
            ]),
        ];
    }

    protected function actionText(): string
    {
        return __('ig-user::instances.mail.approved.action', ['instance' => $this->instanceName]);
    }

    protected function actionUrl(): string
    {
        return $this->instanceUrl;
    }
}
