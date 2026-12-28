
@php
    // ==========================================
    // AGRUPAR ALUNOS POR ESTADO
    // ==========================================

    $alunosPorEstado = [];

    foreach ($retornoAlunos as $aluno) {
        $estado = empty($aluno->TIPOSAIDAa)
            ? 'activo'
            : $aluno->TIPOSAIDAa;

        $alunosPorEstado[$estado][] = $aluno;
    }

    uksort($alunosPorEstado, function ($a, $b) {
        if ($a === 'activo') return -1;
        if ($b === 'activo') return 1;
        return strcmp($a, $b);
    });

    // Turmas do ano lectivo seleccionado
    $turmasDoAno = $turmas
        ->where('ano_lecttivo_id', $ano)
        ->sortBy('Descricao')
        ->unique('id')
        ->values();
@endphp

<div class="conteudo_tabela card" style="border-bottom:3px solid #007bff;">

    {{-- PESQUISA GLOBAL E IMPORTAÇÃO --}}

    <div class="row mb-3 p-3">

        <div class="col-md-8" id="pesquisa-lista-alunos">

            <div class="input-group">

                <input
                    type="text"
                    id="searchFarmacos"
                    class="form-control form-control-lg"
                    placeholder="Pesquisar nome, turma, sexo, classe ou estado..."
                >

                <div class="input-group-append">
                    <span class="input-group-text bg-white">
                        <i class="fa fa-search text-primary"></i>
                    </span>
                </div>

            </div>

        </div>

        @can('Editar-Aluno')
            @if($ano && $classe)

                <div class="col-md-4">

                    <div class="d-flex flex-column align-items-md-end">

                        <a
                            class="btn btn-outline-success mb-2"
                            href="{{ route('aluno.modeloImportacaoClassesAlunos', [$ano, $classe]) }}"
                        >
                            <i class="fa fa-file-excel-o"></i>
                            Baixar modelo Excel
                        </a>

                        <form
                            id="importar-classes-form"
                            action="{{ route('aluno.previsualizarImportacaoClassesAlunos', [$ano, $classe]) }}"
                            method="POST"
                            enctype="multipart/form-data"
                            class="w-100"
                        >
                            @csrf

                            <input
                                id="ficheiro-importacao-classes"
                                type="file"
                                name="ficheiro"
                                class="form-control-file mb-2"
                                accept=".xlsx,.xls,.csv"
                                required
                            >

                            <small id="importacao-classes-status"
                                   class="form-text text-muted">
                                A pré-visualização será apresentada automaticamente.
                            </small>

                        </form>

                    </div>

                </div>

            @endif
        @endcan

        <div class="col-12">

            <div
                id="importacao-classes-resultado"
                class="alert mt-2"
                role="status"
                style="display:none;"
            ></div>

            {{-- PRÉ-VISUALIZAÇÃO DA IMPORTAÇÃO --}}

            <div id="preview-importacao-classes" class="mt-3" style="display:none;">

                <div class="d-flex justify-content-between align-items-center mb-2">

                    <h5>Pré-visualização das alterações</h5>

                    <div class="btn-group">

                        <button
                            type="button"
                            id="voltar-lista-alunos"
                            class="btn btn-outline-secondary"
                        >
                            <i class="fa fa-arrow-left"></i>
                            Voltar
                        </button>

                        <button
                            type="button"
                            id="confirmar-importacao-classes"
                            class="btn btn-success"
                            data-url="{{ route('aluno.moverAlunosClasseLote') }}"
                            data-ano="{{ $ano }}"
                            data-csrf-token="{{ csrf_token() }}"
                            disabled
                        >
                            <i class="fa fa-check"></i>
                            Confirmar importação
                        </button>

                    </div>

                </div>

                <div class="table-responsive">

                    <table
                        id="preview-importacao-classes-tabela"
                        class="table table-sm table-striped"
                    >
                        <thead>
                            <tr>
                                <th>ID Matrícula</th>
                                <th>Nome</th>
                                <th>Turma actual</th>
                                <th>Nova turma</th>
                                <th>Classe actual</th>
                                <th>Nova classe</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody id="preview-importacao-classes-linhas"></tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

    {{-- ABAS DOS ESTADOS --}}

    <ul class="nav nav-tabs" id="estadoTabs" role="tablist">

        @foreach($alunosPorEstado as $estado => $alunos)

            @php
                $isAtivo = $estado === 'activo';
                $slug = Str::slug($estado);
                $tabId = "tab-{$slug}";
                $contentId = "content-{$slug}";
            @endphp

            <li class="nav-item">

                <a
                    class="nav-link {{ $isAtivo ? 'active' : '' }}"
                    id="{{ $tabId }}"
                    data-toggle="tab"
                    href="#{{ $contentId }}"
                    role="tab"
                    aria-controls="{{ $contentId }}"
                    aria-selected="{{ $isAtivo ? 'true' : 'false' }}"
                >
                    <i class="fa fa-{{ $isAtivo ? 'check-circle' : 'times-circle' }}"></i>

                    {{ ucfirst($estado) }}

                    <span class="badge badge-pill {{ $isAtivo ? 'badge-primary' : 'badge-secondary' }} badge-count">
                        {{ count($alunos) }}
                    </span>

                </a>

            </li>

        @endforeach

    </ul>

    {{-- CONTEÚDO DAS ABAS --}}

    <div class="tab-content mt-3" id="estadoTabsContent">

        @foreach($alunosPorEstado as $estado => $alunos)

            @php
                $isAtivo = $estado === 'activo';
                $slug = Str::slug($estado);
                $contentId = "content-{$slug}";
                $tableId = "table-{$slug}";
            @endphp

            <div
                class="tab-pane fade {{ $isAtivo ? 'show active' : '' }}"
                id="{{ $contentId }}"
                role="tabpanel"
                aria-labelledby="tab-{{ $slug }}"
            >

                <div class="table-responsive">

                    <table
                        id="{{ $tableId }}"
                        class="table table-striped tabelaEstado"
                        data-class-ids="{{ $classes->pluck('id')->implode(',') }}"
                        width="100%"
                    >

                        <thead>

                            <tr>

                                <th>#</th>
                                <th>Nome</th>
                                <th>Sexo</th>

                                {{-- FILTRO DE TURMAS --}}

                                <th style="min-width:180px;">

                                    <div class="d-flex flex-column">

                                        <span>Turma</span>

                                        <label
                                            class="sr-only"
                                            for="filtro-turma-{{ $slug }}"
                                        >
                                            Filtrar por turma
                                        </label>

                                        <select
                                            id="filtro-turma-{{ $slug }}"
                                            class="form-control form-control-sm filtro-turma"
                                        >

                                            <option value="">Todas as turmas</option>

                                            @foreach($turmasDoAno as $turma)

                                                <option value="{{ $turma->id }}">
                                                    {{ $turma->Descricao }}
                                                </option>

                                            @endforeach

                                        </select>

                                    </div>

                                </th>

                                <th>Data de inscrição</th>
                                <th>Estado</th>

                                <th style="min-width:180px;">

                                    Classe

                                    @can('Editar-Aluno')

                                        @if($ano)

                                            <div class="btn-group btn-group-sm d-flex mt-1">

                                                <button
                                                    type="button"
                                                    class="btn btn-outline-secondary mover-alunos-classe"
                                                    data-direction="previous"
                                                >
                                                    <i class="fa fa-arrow-left"></i>
                                                    Anterior
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn btn-outline-secondary mover-alunos-classe"
                                                    data-direction="next"
                                                >
                                                    Seguinte
                                                    <i class="fa fa-arrow-right"></i>
                                                </button>

                                            </div>

                                            <button
                                                type="button"
                                                class="btn btn-primary btn-sm btn-block mt-1 confirmar-movimento-classe"
                                                data-ano="{{ $ano }}"
                                                data-csrf-token="{{ csrf_token() }}"
                                                disabled
                                            >
                                                <i class="fa fa-check"></i>
                                                Confirmar e guardar
                                            </button>

                                            <small class="estado-movimento-classe"></small>

                                        @endif

                                    @endcan

                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            @foreach($alunos as $index => $aluno)

                                @php
                                    $tipopagamento = $aluno->tipopagamentoNome ?? '';
                                @endphp

                                @if(
                                    Gate::check("Visualizar-{$tipopagamento}")
                                    || Gate::check('Ver-Aluno')
                                    || Gate::check('Modificar-Estado')
                                    || Gate::check('Editar-Aluno')
                                )

                                    <tr data-aluno-classe-id="{{ $aluno->idAlunoclasse }}">

                                        <td>{{ $index + 1 }}</td>

                                        <td>{{ $aluno->nome ?? 'N/A' }}</td>

                                        <td>{{ $aluno->sexo ?? 'N/A' }}</td>

                                        {{-- TURMA --}}

                                        <td
                                            class="celula-turma"
                                            data-turma-id="{{ $aluno->turma_id ?? '' }}"
                                        >

                                            @can('Editar-Aluno')

                                                <label
                                                    class="sr-only"
                                                    for="turma-aluno-{{ $aluno->idAlunoclasse }}"
                                                >
                                                    Alterar turma de {{ $aluno->nome }}
                                                </label>

                                                <select
                                                    id="turma-aluno-{{ $aluno->idAlunoclasse }}"
                                                    name="turma_id"
                                                    class="form-control form-control-sm turma-aluno-select"
                                                    data-turma-anterior="{{ $aluno->turma_id ?? '' }}"
                                                >

                                                    <option value="">Sem turma</option>

                                                    @foreach($turmasDoAno as $turma)

                                                        @if(
                                                            (int)$turma->classe_id === (int)$aluno->Classe_id
                                                            ||
                                                            (int)$turma->id === (int)$aluno->turma_id
                                                        )

                                                            <option
                                                                value="{{ $turma->id }}"
                                                                data-search-label="{{ $turma->Descricao }}"
                                                                {{ (int)$turma->id === (int)$aluno->turma_id ? 'selected' : '' }}
                                                            >
                                                                {{ $turma->Descricao }}
                                                            </option>

                                                        @endif

                                                    @endforeach

                                                </select>

                                            @else

                                                {{ $aluno->turma ?? 'N/A' }}

                                            @endcan

                                        </td>

                                        <td>
                                            {{ Carbon\Carbon::parse($aluno->datainscricao ?? now())->format('d/m/Y') }}
                                        </td>

                                        <td>

                                            @if(empty($aluno->TIPOSAIDAa))

                                                <span class="badge badge-success">
                                                    Activo
                                                </span>

                                            @else

                                                <span class="badge badge-danger">
                                                    {{ $aluno->TIPOSAIDAa }}
                                                </span>

                                            @endif

                                        </td>

                                        {{-- CLASSE --}}

                                        <td>

                                            @can('Editar-Aluno')

                                                <div class="form-alterar-classe">

                                                    <label
                                                        class="sr-only"
                                                        for="classe-aluno-{{ $aluno->idAlunoclasse }}"
                                                    >
                                                        Alterar classe de {{ $aluno->nome }}
                                                    </label>

                                                    <select
                                                        id="classe-aluno-{{ $aluno->idAlunoclasse }}"
                                                        name="classe_id"
                                                        class="form-control form-control-sm classe-aluno-select"
                                                        data-valor-anterior="{{ $aluno->Classe_id }}"
                                                    >

                                                        @foreach($classes as $opcaoClasse)

                                                            <option
                                                                value="{{ $opcaoClasse->id }}"
                                                                {{ (int)$aluno->Classe_id === (int)$opcaoClasse->id ? 'selected' : '' }}
                                                            >
                                                                {{ $opcaoClasse->Descricao }}
                                                            </option>

                                                        @endforeach

                                                    </select>

                                                    <small class="estado-classe"></small>

                                                </div>

                                            @else

                                                {{ $aluno->classe ?? 'N/A' }}

                                            @endcan

                                        </td>

                                    </tr>

                                @endif

                            @endforeach

                        </tbody>

                    </table>

                </div>

            </div>

        @endforeach

    </div>

</div>


{{-- DATATABLES --}}

<link
    rel="stylesheet"
    href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css"
>

<script>

var tables = {};
var filtrosTurma = {};

var todasTurmas = @json($turmasDoAno->values());

var todasClasses = @json($classes->values());


/* ==========================================
   INICIALIZAÇÃO
========================================== */

$(document).ready(function () {

    inicializarTabelas();
    inicializarTabs();
    pesquisaGlobal();

});


/* ==========================================
   FILTRO PERSONALIZADO POR ID DE TURMA
========================================== */

$.fn.dataTable.ext.search.push(function (
    settings,
    data,
    dataIndex
) {

    let tableId = settings.nTable.id;

    if (!tableId || !tableId.startsWith('table-')) {
        return true;
    }

    let turmaSelecionada = filtrosTurma[tableId] || '';

    if (turmaSelecionada === '') {
        return true;
    }

    let api = new $.fn.dataTable.Api(settings);
    let linha = api.row(dataIndex).node();

    if (!linha) {
        return false;
    }

    let turmaId = String(
        $(linha).find('.turma-aluno-select').val()
        || $(linha).find('.celula-turma').attr('data-turma-id')
        || ''
    );

    return turmaId === String(turmaSelecionada);

});


/* ==========================================
   INICIALIZAR TABELAS
========================================== */

function inicializarTabelas() {

    $('.tabelaEstado').each(function () {

        let tabela = $(this);
        let tableId = tabela.attr('id');

        filtrosTurma[tableId] = '';

        let api = tabela.DataTable({

            responsive: true,
            dom: 'rtip',
            pageLength: 10,
            order: [],

            language: {

                url: '/Datatable/pt/Portuguese-Brasil.json',
                emptyTable: 'Nenhum aluno encontrado.',
                zeroRecords: 'Não existem alunos para este filtro.'

            }

        });

        tables[tableId.replace('table-', '')] = api;

        tabela.find('.filtro-turma')
            .off('change.filtroTurma')
            .on('change.filtroTurma', function () {

                filtrosTurma[tableId] = $(this).val() || '';

                api.draw();

            });

    });

}


/* ==========================================
   ABAS
========================================== */

function inicializarTabs() {

    $('#estadoTabs a').on('shown.bs.tab', function (e) {

        let target = $(e.target).attr('href');
        let estado = target.replace('#content-', '');

        if (tables[estado]) {

            setTimeout(function () {

                tables[estado].columns.adjust().responsive.recalc();

            }, 200);

        }

    });

}


/* ==========================================
   PESQUISA GLOBAL
========================================== */

function pesquisaGlobal() {

    $('#searchFarmacos').on('input', function () {

        let valor = $(this).val();

        $.each(tables, function (index, table) {

            table.search(valor).draw();

        });

    });

}


/* ==========================================
   ACTUALIZAR PESQUISA DA TURMA
========================================== */

function atualizarPesquisaTurma(linha) {

    let celula = $(linha).find('.celula-turma');
    let seletor = celula.find('.turma-aluno-select');

    if (seletor.length) {

        let opcao = seletor.find('option:selected');

        celula.attr('data-turma-id', seletor.val() || '');

        celula.attr(
            'data-search',
            seletor.val()
                ? (opcao.attr('data-search-label') || opcao.text())
                : 'N/A'
        );

    }

}


/* ==========================================
   ACTUALIZAR SELECT DE TURMAS
   PRESERVAR TURMA ACTUAL AO MUDAR DE CLASSE
========================================== */

function preencherSelectTurma(
    seletorTurma,
    classeId,
    turmaSelecionada
) {

    let linha = seletorTurma.closest('tr');

    // Preservar a turma que estava seleccionada
    let turmaAtualId = String(
        turmaSelecionada || seletorTurma.val() || ''
    );

    // Procurar a descrição da turma em todas as turmas do ano
    let turmaAtual = todasTurmas.find(function (turma) {

        return String(turma.id) === turmaAtualId;

    });

    let turmaAtualDescricao = turmaAtual
        ? turmaAtual.Descricao
        : 'Turma actual';

    // Turmas pertencentes à nova classe
    let opcoes = todasTurmas.filter(function (turma) {

        return String(turma.classe_id) === String(classeId);

    });

    // Limpar o select
    seletorTurma.empty();

    seletorTurma.append(
        $('<option>').val('').text('Sem turma')
    );

    // Adicionar turmas da nova classe
    opcoes.forEach(function (turma) {

        seletorTurma.append(

            $('<option>')
                .val(turma.id)
                .attr('data-search-label', turma.Descricao)
                .text(turma.Descricao)

        );

    });

    // Se a turma anterior não pertence à nova classe,
    // adicioná-la para não perder a selecção.
    let turmaExiste = opcoes.some(function (turma) {

        return String(turma.id) === turmaAtualId;

    });

    if (turmaAtualId !== '' && !turmaExiste) {

        seletorTurma.append(

            $('<option>')
                .val(turmaAtualId)
                .attr('data-search-label', turmaAtualDescricao)
                .text(turmaAtualDescricao)

        );

    }

    // Recuperar a turma seleccionada
    seletorTurma.val(turmaAtualId);

    atualizarPesquisaTurma(linha);

}


/* ==========================================
   ACTUALIZAR FILTRO DA TABELA
========================================== */

function atualizarFiltroTabela(tabela) {

    let api = tabela.DataTable();

    api.rows().invalidate('dom').draw(false);

}


/* ==========================================
   ACTUALIZAR MENSAGEM INDIVIDUAL
========================================== */

function verificarAlteracaoLinha(linha) {

    let linhaElement = $(linha);

    let classe = linhaElement.find('.classe-aluno-select');
    let turma = linhaElement.find('.turma-aluno-select');

    if (!classe.length || !turma.length) return;

    let pendente =
        String(classe.val()) !== String(classe.data('valor-anterior'))
        ||
        String(turma.val() || '') !==
        String(turma.data('turma-anterior') || '');

    let mensagem = linhaElement.find('.estado-classe');

    mensagem.removeClass('text-success text-danger text-warning');

    if (pendente) {

        mensagem.addClass('text-warning')
            .text('Alteração pendente de confirmação.');

    } else {

        mensagem.text('');

    }

}


/* ==========================================
   ALTERAÇÃO INDIVIDUAL DA CLASSE
========================================== */

$(document).off('change.classeAluno', '.classe-aluno-select')

.on('change.classeAluno', '.classe-aluno-select', function () {

    let seletor = $(this);
    let linha = seletor.closest('tr');

    let seletorTurma = linha.find('.turma-aluno-select');

    // Guardar a turma antes de alterar a classe
    let turmaActual = seletorTurma.val() || '';

    // Alterar a classe mantendo a turma actual
    preencherSelectTurma(
        seletorTurma,
        seletor.val(),
        turmaActual
    );

    verificarAlteracaoLinha(linha);

    atualizarFiltroTabela(seletor.closest('table'));

    atualizarResumoAlteracoes(seletor.closest('table'));

});


/* ==========================================
   ALTERAÇÃO INDIVIDUAL DA TURMA
========================================== */

$(document).off('change.turmaAluno', '.turma-aluno-select')

.on('change.turmaAluno', '.turma-aluno-select', function () {

    let seletor = $(this);
    let linha = seletor.closest('tr');

    atualizarPesquisaTurma(linha);

    verificarAlteracaoLinha(linha);

    atualizarFiltroTabela(seletor.closest('table'));

    atualizarResumoAlteracoes(seletor.closest('table'));

});


/* ==========================================
   OBTER TODAS AS LINHAS
========================================== */

function obterLinhasDaTabela(tabela) {

    if (!$.fn.dataTable.isDataTable(tabela[0])) {

        return tabela.find('tbody tr').toArray();

    }

    return tabela.DataTable()
        .rows({ page: 'all', search: 'none' })
        .nodes()
        .toArray();

}


/* ==========================================
   RESUMO DE ALTERAÇÕES
========================================== */

function atualizarResumoAlteracoes(tabela) {

    let linhas = obterLinhasDaTabela(tabela);

    let pendentes = linhas.filter(function (linha) {

        let classe = $(linha).find('.classe-aluno-select');
        let turma = $(linha).find('.turma-aluno-select');

        return classe.length && (

            String(classe.val()) !== String(classe.data('valor-anterior'))

            ||

            String(turma.val() || '') !==
            String(turma.data('turma-anterior') || '')

        );

    }).length;

    let cabecalho = tabela.find('thead th').last();

    let botao = cabecalho.find('.confirmar-movimento-classe');
    let estado = cabecalho.find('.estado-movimento-classe');

    botao.prop('disabled', pendentes === 0);

    estado.removeClass('text-success text-danger text-warning');

    if (pendentes > 0) {

        estado.addClass('text-warning')
            .text(pendentes + ' alteração(ões) pendente(s).');

    } else {

        estado.text('');

    }

    return pendentes;

}


/* ==========================================
   MOVER ALUNOS ENTRE CLASSES
========================================== */

$(document).off('click.moverClasse', '.mover-alunos-classe')

.on('click.moverClasse', '.mover-alunos-classe', function () {

    let botao = $(this);
    let tabela = botao.closest('table');

    let estado = botao.closest('th').find('.estado-movimento-classe');

    let direcao = botao.data('direction');

    let linhas = obterLinhasDaTabela(tabela);

    let idsClasses = String(tabela.data('class-ids') || '')
        .split(',')
        .map(Number)
        .filter(Boolean)
        .sort(function (a, b) {
            return a - b;
        });

    let incremento = direcao === 'next' ? 1 : -1;

    let semClasseAdjacente = 0;

    linhas.forEach(function (linha) {

        let linhaElement = $(linha);

        let seletor = linhaElement.find('.classe-aluno-select');

        if (!seletor.length) return;

        let indiceAtual = idsClasses.indexOf(Number(seletor.val()));

        let indiceDestino = indiceAtual + incremento;

        if (
            indiceAtual < 0
            ||
            indiceDestino < 0
            ||
            indiceDestino >= idsClasses.length
        ) {

            semClasseAdjacente++;

            return;

        }

        let seletorTurma = linhaElement.find('.turma-aluno-select');

        // Preservar turma antes de mudar a classe
        let turmaActual = seletorTurma.val() || '';

        seletor.val(idsClasses[indiceDestino]);

        preencherSelectTurma(
            seletorTurma,
            seletor.val(),
            turmaActual
        );

        verificarAlteracaoLinha(linhaElement);

    });

    atualizarFiltroTabela(tabela);

    let pendentes = atualizarResumoAlteracoes(tabela);

    estado.removeClass('text-success text-danger text-warning');

    if (semClasseAdjacente > 0) {

        estado.addClass('text-warning')
            .text(semClasseAdjacente + ' aluno(s) no limite das classes.');

    } else if (pendentes === 0) {

        estado.text('Não há alterações pendentes.');

    }

});


/* ==========================================
   CONFIRMAR ALTERAÇÕES EM LOTE
========================================== */

$(document).off('click.confirmarClasse', '.confirmar-movimento-classe')

.on('click.confirmarClasse', '.confirmar-movimento-classe', function () {

    let botao = $(this);

    let tabela = botao.closest('table');

    let estado = botao.closest('th').find('.estado-movimento-classe');

    let linhas = obterLinhasDaTabela(tabela);

    let alteracoes = [];

    linhas.forEach(function (linha) {

        let linhaElement = $(linha);

        let classe = linhaElement.find('.classe-aluno-select');
        let turma = linhaElement.find('.turma-aluno-select');

        if (!classe.length) return;

        if (
            String(classe.val()) !== String(classe.data('valor-anterior'))
            ||
            String(turma.val() || '') !==
            String(turma.data('turma-anterior') || '')
        ) {

            alteracoes.push({

                id: linhaElement.attr('data-aluno-classe-id'),
                classe_id: classe.val(),
                turma_id: turma.find('option:selected').text().trim() || null

            });

        }

    });

    if (!alteracoes.length) return;

    let botoesMover = botao.closest('th').find('.mover-alunos-classe');

    let seletores = $(linhas).find(
        '.classe-aluno-select, .turma-aluno-select'
    );

    botoesMover.prop('disabled', true);
    botao.prop('disabled', true);
    seletores.prop('disabled', true);

    estado.removeClass('text-success text-danger text-warning')
        .text('A guardar alterações...');

    $.ajax({

        url: '{{ route("aluno.moverAlunosClasseLote") }}',
        method: 'POST',
        dataType: 'json',

        headers: {
            'X-CSRF-TOKEN': botao.data('csrf-token')
        },

        data: {
            anolectivo_id: botao.data('ano'),
            alteracoes: alteracoes
        }

    }).done(function (resposta) {

        (resposta.updated || []).forEach(function (aluno) {

            let linha = $(linhas).filter(function () {

                return Number($(this).attr('data-aluno-classe-id'))
                    === Number(aluno.id);

            });

            let classe = linha.find('.classe-aluno-select');
            let turma = linha.find('.turma-aluno-select');

            classe.val(String(aluno.classe_id))
                .data('valor-anterior', String(aluno.classe_id));

            turma.data(
                'turma-anterior',
                aluno.turma_id ? String(aluno.turma_id) : ''
            );

            preencherSelectTurma(
                turma,
                aluno.classe_id,
                aluno.turma_id
            );

            atualizarPesquisaTurma(linha);

            linha.find('.estado-classe')
                .removeClass('text-warning text-danger')
                .text('');

        });

        atualizarFiltroTabela(tabela);

        atualizarResumoAlteracoes(tabela);

        estado.removeClass('text-danger text-warning')
            .addClass('text-success')
            .text(resposta.message || 'Alterações guardadas com sucesso.');

    }).fail(function (xhr) {

        let erro = xhr.responseJSON?.message
            || 'Não foi possível guardar as alterações.';

        estado.removeClass('text-success text-warning')
            .addClass('text-danger')
            .text(erro);

        atualizarResumoAlteracoes(tabela);

    }).always(function () {

        botoesMover.prop('disabled', false);
        seletores.prop('disabled', false);

    });

});


/* ==========================================
   RESULTADO DA IMPORTAÇÃO
========================================== */

function mostrarResultadoImportacaoClasses(mensagem, tipo) {

    $('#importacao-classes-resultado')
        .removeClass('alert-success alert-danger alert-info')
        .addClass('alert-' + tipo)
        .text(mensagem)
        .show();

}


/* ==========================================
   RESUMO DA IMPORTAÇÃO
========================================== */

function atualizarResumoImportacaoClasses() {

    let tabela = $('#preview-importacao-classes-tabela');

    let linhas = obterLinhasDaTabela(tabela);

    let alteracoes = [];

    linhas.forEach(function (linha) {

        let atual = $(linha);

        let classeId = atual.find('.preview-classe-select').val();

        let turmaId = atual.find('.preview-turma-select').val();

        let classeAtualId = atual.attr('data-classe-atual-id');

        let turmaAtualId = atual.attr('data-turma-atual-id') || '';

        let alterada =
            String(classeId) !== String(classeAtualId)
            ||
            String(turmaId || '') !== String(turmaAtualId);

        atual.find('.preview-acao')
            .text(alterada ? 'Alteração pendente' : 'Sem alteração');

        if (alterada) {

            alteracoes.push({

                id: atual.attr('data-aluno-classe-id'),
                classe_id: classeId,
                turma_id: turmaId || null

            });

        }

    });

    let botao = $('#confirmar-importacao-classes');

    botao.data('alteracoes', alteracoes);

    botao.prop('disabled', alteracoes.length === 0);

    mostrarResultadoImportacaoClasses(

        linhas.length + ' matrícula(s) analisada(s); '
        + alteracoes.length + ' alteração(ões) para confirmar.',

        'info'

    );

}


/* ==========================================
   IMPORTAR EXCEL
========================================== */

$(document).off('submit.importacaoClasses', '#importar-classes-form')

.on('submit.importacaoClasses', '#importar-classes-form', function (event) {

    event.preventDefault();

    let formulario = $(this);

    let ficheiro = formulario.find('#ficheiro-importacao-classes');

    let dados = new FormData(this);

    let botao = $('#confirmar-importacao-classes');

    ficheiro.prop('disabled', true);

    botao.prop('disabled', true);

    $('#importacao-classes-status')
        .text('A analisar o ficheiro...');

    $('#importacao-classes-resultado').hide();

    $.ajax({

        url: formulario.attr('action'),
        method: 'POST',
        data: dados,
        processData: false,
        contentType: false,
        dataType: 'json',

        headers: {
            'Accept': 'application/json'
        }

    }).done(function (resposta) {

        let tabela = $('#preview-importacao-classes-tabela');

        if ($.fn.dataTable.isDataTable(tabela[0])) {
            tabela.DataTable().destroy();
        }

        let corpo = tabela.find('tbody').empty();

        let opcoesClasse = $('.tabelaEstado .classe-aluno-select')
            .first()
            .find('option')
            .clone();

        (resposta.alunos || []).forEach(function (aluno) {

            let linha = $('<tr>')

                .attr('data-aluno-classe-id', aluno.id)
                .attr('data-classe-atual-id', aluno.classe_atual_id)
                .attr('data-turma-atual-id', aluno.turma_atual_id || '');

            linha.append($('<td>').text(aluno.id));

            linha.append($('<td>').text(aluno.nome));

            linha.append($('<td>').text(aluno.turma_atual || 'Sem turma'));

            let seletorTurma = $('<select>')
                .addClass('form-control form-control-sm preview-turma-select')
                .attr('aria-label', 'Nova turma para ' + aluno.nome);

            linha.append($('<td>').append(seletorTurma));

            linha.append($('<td>').text(aluno.classe_atual));

            let seletorClasse = $('<select>')
                .addClass('form-control form-control-sm preview-classe-select')
                .append(opcoesClasse.clone())
                .val(String(aluno.classe_id));

            linha.append($('<td>').append(seletorClasse));

            linha.append($('<td>').addClass('preview-acao'));

            corpo.append(linha);

            // Na importação, preservar turma indicada no ficheiro
            // ou a turma actual, caso não exista nova indicação.
            let turmaInicial = aluno.turma_id || aluno.turma_atual_id || '';

            preencherSelectTurma(
                seletorTurma,
                aluno.classe_id,
                turmaInicial
            );

        });

        botao.html('<i class="fa fa-check"></i> Confirmar importação');

        $('#preview-importacao-classes').show();

        $('#pesquisa-lista-alunos, #estadoTabs, #estadoTabsContent').hide();

        tabela.DataTable({

            responsive: true,
            dom: 'rtip',
            pageLength: 10,
            order: [],

            language: {
                url: '/Datatable/pt/Portuguese-Brasil.json'
            }

        });

        atualizarResumoImportacaoClasses();

        $('#importacao-classes-status')
            .text('Ficheiro analisado com sucesso.');

    }).fail(function (xhr) {

        let erro = xhr.responseJSON?.message
            || 'Não foi possível ler o ficheiro.';

        mostrarResultadoImportacaoClasses(erro, 'danger');

    }).always(function () {

        ficheiro.prop('disabled', false).val('');

    });

});


/* ==========================================
   SELECCIONAR EXCEL AUTOMATICAMENTE
========================================== */

$(document).off('change.importacaoClasses', '#ficheiro-importacao-classes')

.on('change.importacaoClasses', '#ficheiro-importacao-classes', function () {

    if (this.files && this.files.length) {
        $('#importar-classes-form').trigger('submit');
    }

});


/* ==========================================
   ALTERAR CLASSE NA PRÉ-VISUALIZAÇÃO
========================================== */

$(document).off('change.importacaoClasses', '.preview-classe-select')

.on('change.importacaoClasses', '.preview-classe-select', function () {

    let linha = $(this).closest('tr');

    let turma = linha.find('.preview-turma-select');

    // Preservar a turma seleccionada na pré-visualização
    let turmaActual = turma.val() || '';

    preencherSelectTurma(
        turma,
        $(this).val(),
        turmaActual
    );

    atualizarResumoImportacaoClasses();

});


/* ==========================================
   ALTERAR TURMA NA PRÉ-VISUALIZAÇÃO
========================================== */

$(document).off('change.importacaoClasses', '.preview-turma-select')

.on('change.importacaoClasses', '.preview-turma-select', function () {

    atualizarResumoImportacaoClasses();

});


/* ==========================================
   VOLTAR À LISTA
========================================== */

$(document).off('click.importacaoClasses', '#voltar-lista-alunos')

.on('click.importacaoClasses', '#voltar-lista-alunos', function () {

    $('#preview-importacao-classes').hide();

    $('#pesquisa-lista-alunos, #estadoTabs, #estadoTabsContent').show();

    Object.keys(tables).forEach(function (estado) {

        tables[estado].columns.adjust().responsive.recalc();

    });

});


/* ==========================================
   CONFIRMAR IMPORTAÇÃO
========================================== */

$(document).off('click.importacaoClasses', '#confirmar-importacao-classes')

.on('click.importacaoClasses', '#confirmar-importacao-classes', function () {

    let botao = $(this);

    let alteracoes = botao.data('alteracoes') || [];

    if (!alteracoes.length) return;

    botao.prop('disabled', true)
        .text('A guardar alterações...');

    $.ajax({

        url: botao.data('url'),
        method: 'POST',
        dataType: 'json',

        headers: {
            'X-CSRF-TOKEN': botao.data('csrf-token')
        },

        data: {

            anolectivo_id: botao.data('ano'),
            alteracoes: alteracoes

        }

    }).done(function (resposta) {

        (resposta.updated || []).forEach(function (aluno) {

            $('.tabelaEstado').each(function () {

                let tabela = $(this);

                let linhas = obterLinhasDaTabela(tabela);

                let linha = $(linhas).filter(function () {

                    return Number($(this).attr('data-aluno-classe-id'))
                        === Number(aluno.id);

                });

                if (!linha.length) return;

                let classe = linha.find('.classe-aluno-select');

                let turma = linha.find('.turma-aluno-select');

                classe.val(String(aluno.classe_id))
                    .data('valor-anterior', String(aluno.classe_id));

                turma.data(
                    'turma-anterior',
                    aluno.turma_id ? String(aluno.turma_id) : ''
                );

                preencherSelectTurma(
                    turma,
                    aluno.classe_id,
                    aluno.turma_id
                );

                atualizarPesquisaTurma(linha);

                linha.find('.estado-classe').text('');

                atualizarFiltroTabela(tabela);

            });

        });

        // Actualizar valores de referência da pré-visualização
        (resposta.updated || []).forEach(function (aluno) {

            let linha = $('#preview-importacao-classes-linhas tr').filter(function () {

                return Number($(this).attr('data-aluno-classe-id'))
                    === Number(aluno.id);

            });

            if (!linha.length) return;

            linha.attr('data-classe-atual-id', aluno.classe_id);

            linha.attr('data-turma-atual-id', aluno.turma_id || '');

            linha.find('td').eq(2).text(
                linha.find('.preview-turma-select option:selected').text()
            );

            linha.find('.preview-acao').text('Guardado com sucesso');

        });

        atualizarResumoImportacaoClasses();

        botao.data('alteracoes', []);

        botao.html('<i class="fa fa-check"></i> Importação guardada')
            .prop('disabled', true);

        mostrarResultadoImportacaoClasses(
            resposta.message || 'Importação guardada com sucesso.',
            'success'
        );

    }).fail(function (xhr) {

        let erro = xhr.responseJSON?.message
            || 'Não foi possível guardar a importação.';

        mostrarResultadoImportacaoClasses(erro, 'danger');

        botao.prop('disabled', false)
            .html('<i class="fa fa-check"></i> Confirmar importação');

    });

});

</script>


<style>

#searchFarmacos:focus {
    box-shadow: none;
    border-color: #007bff;
}

.nav-tabs .nav-link {
    font-weight: bold;
}

.nav-tabs .nav-link.active {
    background: #007bff;
    color: white !important;
}

.badge-count {
    margin-left: 8px;
}

.dataTables_filter {
    display: none !important;
}

.filtro-turma {
    width: 100%;
    min-width: 150px;
    height: 34px;
    border: 1px solid #ced4da;
    border-radius: 5px;
    background-color: white;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}

.filtro-turma:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 0.15rem rgba(0,123,255,.15);
}

.estado-classe {
    display: block;
    min-height: 1.25rem;
    font-size: 11px;
}

.estado-movimento-classe {
    display: block;
    margin-top: 5px;
    font-size: 11px;
}

</style>
