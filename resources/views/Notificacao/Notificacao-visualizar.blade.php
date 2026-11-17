@extends('layouts.admin-Lti')

@section('title', 'Visualizar Notificação')

@php
    $dadosNotificacao = $notificacao->data ?? [];
    $detalhesNotificacao = $dadosNotificacao['detalhes'] ?? [];
    $tipoCadastro = ($dadosNotificacao['tipo'] ?? null) === 'processar_cadastro';
    $podeResponder = !empty($dadosNotificacao['link'])
        && array_key_exists('estado', $dadosNotificacao)
        && array_key_exists('dados', $dadosNotificacao);
    $dadosResposta = $podeResponder
        ? (is_array($dadosNotificacao['dados'])
            ? $dadosNotificacao['dados']
            : (json_decode((string) $dadosNotificacao['dados'], true) ?: []))
        : [];
@endphp

@push('style')
    <style>
        .notification-page {
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
            min-height: calc(100vh - 8.5rem);
            padding: 1.5rem;
        }

        .notification-page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .notification-page-heading h1 {
            margin: 0;
            color: #1f2937;
            font-size: clamp(1.35rem, 2vw, 1.8rem);
            font-weight: 700;
        }

        .notification-page-heading p {
            margin: 0.35rem 0 0;
            color: #5b6472;
        }

        .notification-sheet {
            display: flex;
            flex: 1;
            flex-direction: column;
            width: 100%;
            min-height: 28rem;
            overflow: hidden;
            border: 1px solid #dfe4ec;
            border-radius: 0.5rem;
            background: #fff;
            box-shadow: 0 0.5rem 1.5rem rgba(31, 41, 55, 0.08);
        }

        .notification-sheet-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1.5rem;
            padding: 1.5rem 1.75rem;
            border-bottom: 1px solid #e8ebf0;
            background: #f7f8fb;
        }

        .notification-sheet-title {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            min-width: 0;
        }

        .notification-sheet-icon {
            display: grid;
            flex: 0 0 2.75rem;
            width: 2.75rem;
            height: 2.75rem;
            place-items: center;
            border-radius: 50%;
            background: #e8edff;
            color: #4057b2;
            font-size: 1.15rem;
        }

        .notification-sheet-header h2 {
            margin: 0;
            color: #202938;
            font-size: clamp(1.15rem, 1.8vw, 1.5rem);
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .notification-sheet-header p {
            margin: 0.4rem 0 0;
            color: #596273;
            overflow-wrap: anywhere;
        }

        .notification-sheet-body {
            flex: 1;
            padding: clamp(1.25rem, 3vw, 2rem) clamp(1.25rem, 4vw, 3rem);
        }

        .notification-fields {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1.5rem;
            margin: 0;
        }

        .notification-fields div {
            min-width: 0;
        }

        .notification-fields dt {
            margin-bottom: 0.4rem;
            color: #586273;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .notification-fields dd {
            margin: 0;
            color: #202938;
            font-size: 1rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .notification-message {
            max-width: 72ch;
            margin: 0;
            color: #303a49;
            font-size: 1.05rem;
            line-height: 1.7;
            overflow-wrap: anywhere;
            white-space: pre-line;
        }

        .notification-sheet-footer {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 1rem 1.75rem;
            border-top: 1px solid #e8ebf0;
            background: #fafbfc;
        }

        .notification-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
        }

        @media (max-width: 767.98px) {
            .notification-page {
                min-height: calc(100vh - 7rem);
                gap: 1rem;
                padding: 1rem;
            }

            .notification-page-heading,
            .notification-sheet-header {
                align-items: stretch;
                flex-direction: column;
            }

            .notification-page-heading {
                flex-direction: row;
                align-items: center;
            }

            .notification-sheet-header {
                gap: 1rem;
                padding: 1.25rem;
            }

            .notification-sheet-body {
                padding: 1.25rem;
            }

            .notification-fields {
                grid-template-columns: 1fr;
                gap: 1.1rem;
            }

            .notification-sheet-footer {
                align-items: stretch;
                flex-direction: column;
                padding: 1rem 1.25rem;
            }
        }
    </style>
@endpush

@section('content')
    <section class="content notification-page">
        <header class="notification-page-heading">
            <div>
                <h1>Detalhes da notificação</h1>
                <p>Consulte a mensagem e o estado desta notificação.</p>
            </div>
            <a href="{{ route('BDNotificao.index') }}" class="btn btn-outline-secondary">
                <i class="fa fa-arrow-left mr-1" aria-hidden="true"></i> Voltar às notificações
            </a>
        </header>

        <article class="notification-sheet">
            <header class="notification-sheet-header">
                <div class="notification-sheet-title">
                    <span class="notification-sheet-icon" aria-hidden="true">
                        <i class="fa fa-bell"></i>
                    </span>
                    <div>
                        <h2>{{ $dadosNotificacao['titulo'] ?? 'Notificação' }}</h2>
                        @unless($tipoCadastro)
                            <p>{{ $dadosNotificacao['mensagem'] ?? 'Sem mensagem disponível.' }}</p>
                        @endunless
                    </div>
                </div>
                <span class="badge {{ $notificacao->read_at ? 'badge-success' : 'badge-warning' }} align-self-start">
                    {{ $notificacao->read_at ? 'Lida' : 'Não lida' }}
                </span>
            </header>

            <div class="notification-sheet-body">
                @if($tipoCadastro)
                    <dl class="notification-fields">
                        <div>
                            <dt>Ficheiro</dt>
                            <dd>{{ $detalhesNotificacao['ficheiro'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt>Data do carregamento</dt>
                            <dd>{{ $detalhesNotificacao['data_carregamento'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt>Referências processadas</dt>
                            <dd>{{ $detalhesNotificacao['referencias_processadas'] ?? '—' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="notification-message">
                        {{ $dadosNotificacao['mensagem'] ?? 'Sem mensagem disponível.' }}
                    </p>
                @endif
            </div>

            <footer class="notification-sheet-footer">
                <div class="text-muted">
                    <i class="fa fa-clock-o mr-1" aria-hidden="true"></i>
                    Recebida em {{ $notificacao->created_at->format('d/m/Y H:i') }}
                </div>

                <div class="notification-actions">
                    @if(!$notificacao->read_at)
                        <a href="{{ route('BDNotificao.edit', $notificacao->id) }}" class="btn btn-success">
                            <i class="fa fa-check mr-1" aria-hidden="true"></i> Marcar como lida
                        </a>
                    @endif

                    @if($podeResponder)
                        <button type="button" class="btn btn-info" id="btnResponder-{{ $notificacao->id }}">
                            <i class="fa fa-reply mr-1" aria-hidden="true"></i> Responder
                        </button>
                    @endif

                    <form action="{{ route('BDNotificao.destroy', $notificacao->id) }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger">
                            <i class="fa fa-trash mr-1" aria-hidden="true"></i> Apagar
                        </button>
                    </form>
                </div>
            </footer>
        </article>
    </section>

    @if($podeResponder)
        <form id="notificacao-{{ $notificacao->id }}"
              action="{{ $dadosNotificacao['link'] }}"
              method="POST"
              class="d-none">
            @csrf
            <input type="hidden" name="notificacaoId" value="{{ $notificacao->id }}">
            <input type="hidden" name="estado" value="{{ $dadosNotificacao['estado'] }}">

            @foreach($dadosResposta as $key => $value)
                @if(is_array($value))
                    @foreach($value as $value2)
                        <input type="hidden" name="{{ $key }}[]" value="{{ $value2 }}">
                    @endforeach
                @elseif($key !== '_token')
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
        </form>

        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
            $(function () {
                $('#btnResponder-{{ $notificacao->id }}').on('click', function (event) {
                    event.preventDefault();

                    const form = $('#notificacao-{{ $notificacao->id }}');
                    $.ajax({
                        url: form.attr('action'),
                        type: 'POST',
                        data: form.serialize(),
                        success: function () {
                            Swal.fire({
                                title: 'Sucesso!',
                                text: 'Resposta enviada com sucesso!',
                                icon: 'success',
                                confirmButtonText: 'OK'
                            }).then(function () {
                                location.reload();
                            });
                        },
                        error: function () {
                            Swal.fire({
                                title: 'Erro!',
                                text: 'Não foi possível enviar a resposta.',
                                icon: 'error',
                                confirmButtonText: 'Tentar novamente'
                            });
                        }
                    });
                });
            });
        </script>
    @endif
@endsection
