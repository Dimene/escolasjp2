<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CadastroProcessadoNotification extends Notification
{
    public function __construct(
        public bool $sucesso,
        public string $mensagem,
        public array $detalhes = []
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'sucesso'   => $this->sucesso,
            'titulo'    => $this->sucesso ? 'Processamento concluído' : 'Falha no processamento',
            'mensagem'  => $this->mensagem,
            'detalhes'  => $this->detalhes,
            'tipo'      => 'processar_cadastro',
            'icone'     => $this->sucesso ? 'check-circle' : 'alert-circle',
            'cor'       => $this->sucesso ? 'success' : 'danger',
        ];
    }
}