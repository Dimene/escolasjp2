@extends('layouts.admin-Lti')

@section('title', 'WhatsApp')

@section('content')
    <section class="content">
        <div class="content-wrapper">
            <div class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1 class="m-0">Enviar mensagem por WhatsApp</h1>
                        </div>
                        <div class="col-sm-6">
                            <ol class="breadcrumb float-sm-right">
                                <li class="breadcrumb-item"><a href="#">Configurações</a></li>
                                <li class="breadcrumb-item active">WhatsApp</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container-fluid">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <form method="POST" action="{{ route('whatsapp.send') }}">
                            @csrf

                            <div class="form-group">
                                <label for="numero">Número com código do país</label>
                                <input
                                    id="numero"
                                    type="text"
                                    name="numero"
                                    class="form-control"
                                    placeholder="Ex.: 258846123456"
                                    value="{{ old('numero') }}"
                                    required
                                >
                                <small class="form-text text-muted">Use o número com código do país, sem espaços ou símbolos.</small>
                            </div>

                            <div class="form-group">
                                <label for="mensagem">Mensagem</label>
                                <textarea
                                    id="mensagem"
                                    name="mensagem"
                                    class="form-control"
                                    rows="5"
                                    placeholder="Escreva a mensagem..."
                                    required
                                >{{ old('mensagem') }}</textarea>
                            </div>

                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-success">
                                    <i class="fab fa-whatsapp"></i> Abrir WhatsApp
                                </button>
                                <a href="{{ route('sms.dadosshow') }}" class="btn btn-secondary">Voltar para SMS</a>
                            </div>
                        </form>

                        @if ($errors->any())
                            <div class="alert alert-danger mt-3 mb-0">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
