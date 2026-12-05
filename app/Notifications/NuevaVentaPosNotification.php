<?php

namespace App\Notifications;

use App\Traits\HasNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class NuevaVentaPosNotification extends Notification implements ShouldQueue
{
    use HasNotificationPreferences, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly mixed $venta) {}

    public function preferenceKey(): string
    {
        return 'nueva_venta_pos';
    }

    public function via(object $notifiable): array
    {
        return $this->filterChannelsByPreference($notifiable, ['database']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $total = '$'.number_format((float) $this->venta->total, 0, ',', '.');

        return [
            'title' => 'Nueva venta POS #'.$this->venta->numero,
            'titulo' => 'Nueva venta POS #'.$this->venta->numero,
            'message' => 'Se registró una venta por '.$total.' con '.ucfirst((string) $this->venta->metodo_pago).'.',
            'tipo' => 'nueva_venta_pos',
            'venta_id' => $this->venta->id,
            'numero' => $this->venta->numero,
            'total' => (float) $this->venta->total,
            'link' => '/mis-ventas/'.$this->venta->id,
        ];
    }
}
