<?php

namespace InternetGuru\LaravelUser\Notifications;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use InternetGuru\LaravelCommon\Mail\MailMessage as IgMailMessage;
use InternetGuru\LaravelCommon\Notifications\BaseNotification;
use InternetGuru\LaravelUser\Support\Application;
use InternetGuru\LaravelUser\Support\Instances;

/** An e-mail about the members of an instance, or about roles in the whole application, which carries names and addresses rather than models. */
abstract class InstanceNotification extends BaseNotification
{
    /** About a role in the whole application rather than in an instance */
    public bool $application = false;

    public function __construct()
    {
        parent::__construct();
        // The reader is someone else than the person acting, whose address and time zone are not theirs to see
        $this->withoutRequester();
    }

    /** The name of the instance, or of the application without one. */
    protected function targetName(?Model $instance): string
    {
        $this->application = $instance === null;

        return $instance === null ? Application::name() : Instances::name($instance);
    }

    protected function roleLabel(string $value): string
    {
        $role = $this->application ? Application::role($value) : Instances::role($value);

        if ($role === null) {
            return $value;
        }

        return $this->application ? Application::roleLabel($role) : Instances::roleLabel($role);
    }

    abstract protected function subjectLine(): string;

    /** @return list<string> */
    abstract protected function lines(): array;

    abstract protected function actionText(): string;

    abstract protected function actionUrl(): string;

    public function toMail(object $notifiable): MailMessage
    {
        /** @var IgMailMessage $message */
        $message = parent::toMail($notifiable);

        return $message
            ->withoutRefNumber()
            ->subject($this->subjectLine())
            ->view(
                [
                    'html' => 'ig-user::emails.instance-html',
                    'text' => 'ig-user::emails.instance-plain',
                ],
                [
                    'lines' => $this->lines(),
                    'actionText' => $this->actionText(),
                    'actionUrl' => $this->actionUrl(),
                ]
            );
    }
}
