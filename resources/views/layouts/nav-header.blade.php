<nav class="main-header navbar navbar-expand {{ session('dadoslayout')->nav_header }} navbar-light border-bottom fixed-top">
    <div class="container-fluid">

        <!-- Left navbar links -->
        <ul class="navbar-nav">
            <li class="nav-item">
                <a class="nav-link" data-widget="pushmenu" href="#"><i class="fa fa-bars"></i></a>
            </li>
            <li class="nav-item d-none d-sm-inline-block">
                <a href="/" class="nav-link">Home</a>
            </li>
            <li class="nav-item d-none d-sm-inline-block">
                <a href="#" class="nav-link">Sobre nós</a>
            </li>
            <li class="nav-item d-none d-sm-inline-block FazerBackup">
                <a href="#" class="nav-link">Backup</a>
            </li>
        </ul>

        <!-- Right navbar links -->
        <ul class="navbar-nav ml-auto">

            @guest
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                </li>
            @endguest

            @auth
                @php
                    $notificacoesNaoLidas = auth()->user()->unreadNotifications;
                    $notificacoesLidas = auth()->user()->readNotifications;
                @endphp

                <!-- Notificações -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle position-relative" href="#" role="button"
                       data-toggle="dropdown" aria-expanded="false" aria-label="Notificações">
                        <i class="fa fa-bell"></i>
                        <span id="notification-count"
                              class="badge badge-danger rounded-pill position-absolute"
                              style="top:0; right:0; {{ $notificacoesNaoLidas->isEmpty() ? 'display:none;' : '' }}">
                            {{ $notificacoesNaoLidas->count() }}
                        </span>
                    </a>

                    <div class="dropdown-menu dropdown-menu-right">
                        <span class="dropdown-header">🔔 Não lidas</span>
                        <div id="unread-notifications-list">
                            @forelse ($notificacoesNaoLidas as $n)
                                <a class="dropdown-item" data-notification-id="{{ $n->id }}"
                                   href="{{ Route("BDNotificao.show",$n->id) }}">
                                    @if(($n->data['tipo'] ?? null) === 'processar_cadastro')
                                        <span>Ficheiro: {{ $n->data['detalhes']['ficheiro'] ?? '—' }}</span>
                                        <span class="d-block text-muted text-sm">
                                            Data do carregamento: {{ $n->data['detalhes']['data_carregamento'] ?? '—' }}
                                        </span>
                                    @else
                                        {{ $n->data['titulo'] ?? 'Despesa pendente para aprovação' }}
                                    @endif
                                </a>
                            @empty
                                <span class="dropdown-item text-muted" id="no-unread-notifications">
                                    Sem novas notificações
                                </span>
                            @endforelse
                        </div>

                        @if($notificacoesLidas->count())
                            <div class="dropdown-divider"></div>
                            <span class="dropdown-header">📬 Lidas</span>
                            @foreach ($notificacoesLidas as $n)
                                <div class="dropdown-item d-flex justify-content-between align-items-center lida">
                                    <span>{{ $n->data['titulo'] ?? 'Despesa lida' }}</span>
                                    <form method="POST" action="#">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link text-danger" title="Apagar notificação">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </li>

                <!-- Usuário -->
                <li class="nav-item d-flex align-items-center">
                    <i class="fa fa-user-circle-o mr-2"></i> {{ auth()->user()->name }}
                </li>

                <!-- Logout -->
                <li class="nav-item">
                    <a class="nav-link text-danger" href="{{ route('logout') }}"
                       onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        <i class="fa fa-power-off"></i> Sair
                    </a>
                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </li>

                <!-- Control Sidebar -->
                <li class="nav-item">
                    <a class="nav-link" data-widget="control-sidebar" data-slide="true" href="#">
                        <i class="fa fa-th-large"></i>
                    </a>
                </li>
            @endauth

        </ul>
    </div>
</nav>

<div id="process-notification-toast" class="process-notification-toast" role="status" aria-live="polite" hidden></div>

{{-- Bootstrap 4 --> --}}
   <script src="{{ asset('Admin-LTE/plugins/jquery/jquery.min.js') }}"></script>
     <script src="{{ asset('Admin-LTE/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>

    // Abrir
$('.nav-item.dropdown > .nav-link').dropdown('show');

// Fechar
$('.nav-item.dropdown > .nav-link').dropdown('hide');

@auth
(function () {
    var seenNotificationIds = new Set(@json($notificacoesNaoLidas->pluck('id')->values()));
    var notificationUrl = @json(route('notificacoes.nao-lidas'));
    var notificationShowUrl = @json(route('BDNotificao.show', ['BDNotificao' => '__notification_id__']));
    var notificationCount = document.getElementById('notification-count');
    var notificationList = document.getElementById('unread-notifications-list');
    var toast = document.getElementById('process-notification-toast');
    var polling = false;
    var toastTimer;

    function showProcessNotification(notification) {
        var details = notification.data && notification.data.detalhes
            ? notification.data.detalhes
            : {};
        var filename = details.ficheiro || '—';
        var date = details.data_carregamento || '—';

        toast.textContent = 'Ficheiro: ' + filename + ' | Data do carregamento: ' + date;
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 10000);

        var emptyMessage = document.getElementById('no-unread-notifications');
        if (emptyMessage) {
            emptyMessage.remove();
        }

        var link = document.createElement('a');
        link.className = 'dropdown-item';
        link.dataset.notificationId = notification.id;
        link.href = notificationShowUrl.replace('__notification_id__', encodeURIComponent(notification.id));
        link.textContent = 'Ficheiro: ' + filename + ' | Data do carregamento: ' + date;
        notificationList.prepend(link);
    }

    async function refreshNotifications() {
        if (polling) {
            return;
        }

        polling = true;
        try {
            var response = await fetch(notificationUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!response.ok) {
                throw new Error('Não foi possível consultar as notificações.');
            }

            var notifications = await response.json();
            if (!Array.isArray(notifications)) {
                throw new Error('Resposta inválida ao consultar as notificações.');
            }

            notificationCount.textContent = notifications.length;
            notificationCount.style.display = notifications.length ? '' : 'none';

            notifications.forEach(function (notification) {
                if (seenNotificationIds.has(notification.id)) {
                    return;
                }

                seenNotificationIds.add(notification.id);
                if (notification.data && notification.data.tipo === 'processar_cadastro') {
                    showProcessNotification(notification);
                }
            });
        } catch (error) {
            console.error(error);
        } finally {
            polling = false;
        }
    }

    window.setInterval(refreshNotifications, 5000);
})();
@endauth
</script>



<style>
    .process-notification-toast {
        position: fixed;
        right: 1.25rem;
        bottom: 1.25rem;
        z-index: 2000;
        max-width: min(28rem, calc(100vw - 2.5rem));
        padding: 1rem 1.25rem;
        border-left: 4px solid #28a745;
        border-radius: 0.35rem;
        background: #fff;
        color: #212529;
        box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.2);
    }


    /* Força cor visível nas notificações */
.dropdown-menu .dropdown-item {
    color: #212529 !important;   /* preto padrão Bootstrap */
}

.dropdown-menu .dropdown-item:hover {
    background-color: #f8f9fa;   /* cinza claro no hover */
    color: #000 !important;
}
    </style>
