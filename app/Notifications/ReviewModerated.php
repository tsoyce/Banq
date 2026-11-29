<?php

namespace App\Notifications;

use App\Models\Review;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A28 · Письмо автору: отзыв опубликован / отклонён / банк ответил. Отправляется, если включено в настройках кабинета.
 * A90 · Предмет — любой (банк, вклад, карта, пакет, платёжная система).
 */
class ReviewModerated extends Notification
{
    public function __construct(public Review $review, public string $event) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->review->targetTitle();
        $url = ($this->review->targetUrl() ?? route('reviews.index')).'#review-'.$this->review->id;
        $mail = (new MailMessage)->greeting('Здравствуйте, '.$notifiable->name.'!');

        return match ($this->event) {
            'approved' => $mail->subject('Ваш отзыв о «'.$name.'» опубликован')
                ->line('Отзыв «'.$this->review->title.'» прошёл модерацию и учитывается в народном рейтинге.')
                ->action('Открыть отзыв', $url),
            'rejected' => $mail->subject('Отзыв о «'.$name.'» не опубликован')
                ->line('Причина: '.$this->review->reject_reason)
                ->line('Исправьте отзыв на странице «'.$name.'» — он снова уйдёт на модерацию.')
                ->action('Мои отзывы', route('account.reviews')),
            default => $mail->subject('Ответ на ваш отзыв о «'.$name.'»')
                ->line(($this->review->reply_author ?: 'Представитель банка').': '.str($this->review->reply)->limit(400))
                ->action('Прочитать ответ', $url),
        };
    }
}
