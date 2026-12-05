<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** A message sent through the site's contact form. Replying answers the sender. */
class ContactMessage extends Notification
{
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly string $body,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Contato pelo site: '.Str::limit($this->name, 40))
            ->replyTo($this->email, $this->name)
            ->greeting('Nova mensagem pelo formulário de contato')
            ->line("**De:** {$this->escape($this->name)} ({$this->escape($this->email)})");

        // One line per paragraph. The template escapes HTML; this escapes
        // markdown, so the visitor's text shows as typed.
        foreach (preg_split('/\R{2,}/', trim($this->body)) ?: [] as $paragraph) {
            $mail->line($this->escape($paragraph));
        }

        return $mail->line('Responda este e-mail para falar direto com quem escreveu.');
    }

    private function escape(string $text): string
    {
        return addcslashes($text, '\\`*_[]#');
    }
}
