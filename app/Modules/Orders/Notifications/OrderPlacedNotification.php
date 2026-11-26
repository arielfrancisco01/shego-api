<?php

declare(strict_types=1);

namespace App\Modules\Orders\Notifications;

use App\Modules\Orders\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OrderPlacedNotification extends Notification
{
    public function __construct(private readonly Order $order, private readonly string $deliveryCode) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = number_format($this->order->total_amount / 100, 2, ',', ' ').' '.($this->order->currency === 'AOA' ? 'Kz' : $this->order->currency);
        $url = rtrim((string) config('shego.frontend_url'), '/').'/orders/'.$this->order->number;

        return (new MailMessage)
            ->subject('Encomenda '.$this->order->number.' recebida')
            ->greeting('Obrigado pela sua encomenda!')
            ->line('Recebemos a encomenda '.$this->order->number.', no valor de '.$total.'.')
            ->line('O seu código de entrega (a sua "assinatura") é: '.$this->deliveryCode)
            ->line('Entregue este código ao entregador apenas quando receber os produtos. É assim que a entrega fica confirmada.')
            ->action('Ver a encomenda', $url);
    }
}
