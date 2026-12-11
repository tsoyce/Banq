<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** A373 · Письмо «Ставки в избранном»: что изменилось по избранным вкладам с прошлой проверки (RateChanges). */
class RateChangesDigest extends Notification
{
    /** @param  Collection<int, array>  $changes */
    public function __construct(public Collection $changes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $n = $this->changes->count();
        $mail = (new MailMessage)->subject($n === 1 ? 'Ставка по вкладу «'.$this->changes[0]['product']->name.'» изменилась' : 'Ставки в избранном: '.$n.' '.plural($n, 'изменение', 'изменения', 'изменений'))
            ->greeting('Здравствуйте, '.$notifiable->name.'!');

        foreach ($this->changes->take(20) as $c) {
            $mail->line(self::line($c));
        }
        if ($n > 20) {
            $mail->line('И ещё '.($n - 20).'.');
        }

        return $mail->action('Избранное', route('account.favorites'))
            ->line('Отключить письма — в кабинете, «Настройки → Уведомления».');
    }

    public static function line(array $c): string
    {
        $bank = $c['product']->bank?->displayName();
        $what = ($bank ? $bank.' · ' : '').$c['product']->name;
        $term = $c['term'] ? $c['term'].' мес.' : null;
        $from = $c['amount_from'] ? 'от '.number_format($c['amount_from'], 0, ',', ' ') : null;
        $sign = $c['new'] > $c['old'] ? '↑' : '↓';

        return $what.' ('.implode(', ', array_filter([$c['currency'], $term, $from])).'): '.rate_format($c['old']).' → '.rate_format($c['new']).' '.$sign;
    }
}
