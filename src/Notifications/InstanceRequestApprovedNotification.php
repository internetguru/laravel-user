<?php

namespace InternetGuru\LaravelUser\Notifications;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\Instances;

class InstanceRequestApprovedNotification extends InstanceNotification
{
    public string $instanceName;

    public string $instanceUrl;

    public string $roleValue;

    /** @param  Role  $role */
    public function __construct(?Model $instance, BackedEnum $role)
    {
        parent::__construct();
        $this->instanceName = $this->targetName($instance);
        $this->instanceUrl = $instance === null ? Application::url() : Instances::url($instance);
        $this->roleValue = (string) $role->value;
    }

    protected function subjectLine(): string
    {
        return __($this->application ? 'ig-user::instances.mail.approved.app.subject' : 'ig-user::instances.mail.approved.subject', ['instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        return [
            __($this->application ? 'ig-user::instances.mail.approved.app.intro' : 'ig-user::instances.mail.approved.intro', [
                'instance' => $this->instanceName,
                'role' => $this->roleLabel($this->roleValue),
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
