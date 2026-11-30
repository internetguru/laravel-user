<?php

namespace InternetGuru\LaravelUser\Notifications;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Support\Instances;

/**
 * The invitation link, sent to the invited address. Encrypted in the queue: the link holds the
 * secret, of which the database otherwise keeps only the hash.
 */
class InstanceInvitationNotification extends InstanceNotification implements ShouldBeEncrypted
{
    public string $instanceName;

    public string $roleValue;

    public string $expires;

    /**
     * @param  Role  $role
     */
    public function __construct(Model $instance, BackedEnum $role, public string $inviterName, public string $invitationUrl, DateTimeInterface $expiresAt)
    {
        parent::__construct();
        $this->instanceName = Instances::name($instance);
        $this->roleValue = (string) $role->value;
        $this->expires = Carbon::instance($expiresAt)->toIso8601String();
    }

    protected function subjectLine(): string
    {
        return __('ig-user::instances.mail.invitation.subject', ['instance' => $this->instanceName]);
    }

    protected function lines(): array
    {
        $role = Instances::role($this->roleValue);

        return [
            __('ig-user::instances.mail.invitation.intro', [
                'inviter' => $this->inviterName,
                'instance' => $this->instanceName,
                'role' => $role === null ? $this->roleValue : Instances::roleLabel($role),
            ]),
            __('ig-user::instances.mail.invitation.expires', [
                'date' => Carbon::parse($this->expires)->toDisplayTimezone()->dateForHumans(),
            ]),
        ];
    }

    protected function actionText(): string
    {
        return __('ig-user::instances.mail.invitation.action');
    }

    protected function actionUrl(): string
    {
        return $this->invitationUrl;
    }
}
