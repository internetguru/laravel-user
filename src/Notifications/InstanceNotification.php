<?php

namespace InternetGuru\LaravelUser\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use InternetGuru\LaravelCommon\Mail\MailMessage as IgMailMessage;
use InternetGuru\LaravelCommon\Notifications\BaseNotification;

/** An e-mail about the members of an instance, which carries names and addresses rather than models. */
abstract class InstanceNotification extends BaseNotification
{
    public function __construct()
    {
        parent::__construct();
        // The reader is someone else than the person acting, whose address and time zone are not theirs to see
        $this->withoutRequester();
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
