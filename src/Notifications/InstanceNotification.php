<?php

namespace InternetGuru\LaravelUser\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use InternetGuru\LaravelCommon\Mail\MailMessage as IgMailMessage;
use InternetGuru\LaravelCommon\Notifications\BaseNotification;

/**
 * An e-mail about the members of an instance: a subject, a few lines and one link.
 *
 * The instance is carried as its name and addresses rather than as a model, so the queued mail
 * says what was true when it was raised and needs nothing from the database.
 */
abstract class InstanceNotification extends BaseNotification
{
    abstract protected function subjectLine(): string;

    /**
     * @return list<string>
     */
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
