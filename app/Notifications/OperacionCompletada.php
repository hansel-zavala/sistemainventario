<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class OperacionCompletada extends Notification
{
    public function __construct(private readonly string $titulo, private readonly string $mensaje) {}

    public static function registrar(User $usuario, string $titulo, string $mensaje): void
    {
        // Un fallo del historial no debe invalidar una operación ya completada.
        rescue(fn () => $usuario->notify(new self($titulo, $mensaje)));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && $notifiable->recibeNotificacion('operaciones') ? ['database'] : [];
    }

    /** @return array{title: string, message: string} */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->titulo, 'message' => $this->mensaje];
    }
}
