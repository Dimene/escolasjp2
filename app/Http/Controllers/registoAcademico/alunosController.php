<?php

namespace App\Http\Controllers\registoAcademico;

use App\Exports\ModeloImportacaoPagamentos;
use App\Exports\ModeloImportacaoClassesAlunosExport;
use App\Helpers\ReferenciaBCIHelper;
use App\Helpers\ReferenciaBIMHelper;
use App\Http\Controllers\Controller;
use App\Imports\alunosImport;
use App\Models\Admin\observadorSys;
use App\Models\Admin\tipossaida;
use App\Models\Admin\tranferencias_disistencias;
use App\Models\detalhestabelavalores;
use App\Models\metodo_pagamento;
use App\Models\modelmpesapay;
use App\Models\referenciasbancaria;
use App\Models\registoAcademico\Aluno;
use App\Models\registoAcademico\alunoClasse;
use App\Models\registoAcademico\anolectivo;
use App\Models\registoAcademico\classe;
use App\Models\registoAcademico\contacto;
use App\Models\registoAcademico\distrito;
use App\Models\registoAcademico\Doenca;
use App\Models\registoAcademico\encaregado;
use App\Models\registoAcademico\endereco;
use App\Models\registoAcademico\grauparentesco;
use App\Models\registoAcademico\mensalidade;
use App\Models\registoAcademico\meses;
use App\Models\registoAcademico\outros_pagamentos;
use App\Models\registoAcademico\pais;
use App\Models\registoAcademico\profissao;
use App\Models\registoAcademico\provincia;
use App\Models\registoAcademico\religiao;
use App\Models\registoAcademico\tipos_pagamentos;
use App\Models\registoAcademico\turma;
use App\Models\registoAcademico\turma_aluno;
use App\Services\MpesaService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Auth\Access\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PDF;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Spipu\Html2Pdf\Html2Pdf;

class alunosController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    protected $religiao;

    protected $profissao;

    protected $doencas;

    protected $classes;

    protected $grauparentesco;

    protected $alunosInscritos;

    protected $alunosInscritosTodoas;

    protected $MpesaService;
    protected $ano;
    protected $tipopagamento;
    protected const COLUNAS_FIXAS = 7;


    public function __construct(religiao $religiao, profissao $profissao,
        Doenca $doencas, classe $classe,
        grauparentesco $grauparentesco, Aluno $alunosInscritos, MpesaService $MpesaService)
    {
        $this->religiao = $religiao;
        $this->profissao = $profissao;
        $this->doencas = $doencas;
        $this->classes = $classe;
        $this->grauparentesco = $grauparentesco;
        $this->alunosInscritos = $alunosInscritos;
        $this->MpesaService = $MpesaService;
        $dados = collect();

    }

    public function saidaTran(Request $request)
    {

        $tipoSaisa = tipossaida::where('id', $request["Tiposaida"])->first();


 

        if ($request->TiposaidaSelect == 100) {

            tranferencias_disistencias::where('aluno_classe_id', $request->idAluno)->forceDelete();
            alunoClasse::where('id', $request->idAluno)->update(['Estado' => $tipoSaisa->Descricao]);

            outros_pagamentos::where('aluno_classe_id', $request->idAluno)->restore();
        } else {


        // dd($tipoSaisa,$request["TiposaidaSelect"]);
            tranferencias_disistencias::updateOrCreate(
                ['aluno_classe_id' => $request->idAluno],

                ['aluno_classe_id' => $request->idAluno,
                 'tipo_id' => $tipoSaisa->id, 
                 'mes_id' => $request->mes_id]

            );
            alunoClasse::where('id', $request->idAluno)->update(
                ['Estado' => $tipoSaisa->Descricao]);

            outros_pagamentos::where('aluno_classe_id', $request->idAluno)->where('Estado', '!=', 'Pago')->delete();
        }




        return redirect()->route('aluno.index');
    }

    public function index()
    {
       $extrno ="Visualizar-".trim(DB::table("tipos_pagamentos")->where("id",1)->first()?->Descricao);
         $interno ="Visualizar-".trim(DB::table("tipos_pagamentos")->where("id",2)->first()?->Descricao);

        //  dd($extrno, $interno);
         if (auth()->user()->can($extrno)||
         auth()->user()->can($interno)
         ||auth()->user()->can('Ver-Aluno')
         ||auth()->user()->can('Modificar-Estado')
         ||auth()->user()->can('Editar-Aluno')
         ) {


            // $anofrequenca = alunoClasse::distinct()->get('anolectivo_id');
            // // dd($anofrequenca);
            // $alunosInscritos = $this->alunosInscritos;

            $claases = classe::all();
            $anos = anolectivo::all();

            return view('registoAcademico.Alunos-inscrito-select', compact('claases', 'anos'));

        } else {
            return redirect('/home');
        }
    }


   

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {

        if (auth()->user()->can('Efetuar-MATRICULA EXTERNOS')) {
            $religiao = $this->religiao->all();
            $profissao = $this->profissao->all();
            $doencasCronicas = $this->doencas->all();
            $classes = $this->classes->all();
            $grauparentesco = $this->grauparentesco->all();
            $anolelctivo = anolectivo::with('modalidadeDivisao')->orderByDesc('id')->get();
            $metodo = DB::table('metodo_pagamento')->get();

            $tabelavaloresano = DB::table('tabelavaloresano')->get();
            $mesesNomes = DB::table('meses')->pluck('Descricao', 'id');
            $modalidadesAnoLectivo = $anolelctivo->mapWithKeys(function ($ano) {
                return [
                    $ano->id => [
                        'modalidade' => (int) $ano->modalidade,
                        'divisoes' => $ano->modalidadeDivisao->map(function ($divisao) {
                            return [
                                'numero' => $divisao->divisao,
                                'inicio' => $divisao->Inicio,
                                'fim' => $divisao->Fim,
                            ];
                        })->values(),
                    ],
                ];
            });

            return view('registoAcademico.aluno-matricula',
                compact('religiao', 'profissao', 'doencasCronicas', 'classes', 'grauparentesco', 'anolelctivo', 'metodo', 'tabelavaloresano', 'mesesNomes', 'modalidadesAnoLectivo'));
        } else {
            $mensagem = 'nao possue a permissao de Realizar Matricula';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(request $request)
    {
        $resul = '';

        //  dd($request->input('tipospagamento', []),$request->all(0));

        $tiposPagamento = $request->input('tipospagamento', []);
        if (! is_array($tiposPagamento)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'tipospagamento' => 'A lista de tipos de pagamento é inválida.',
            ]);
        }

        $parcelasPreModal = $request->input('parcelasPreModal', []);
        if (! is_array($parcelasPreModal)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'parcelasPreModal' => 'A lista de parcelas selecionadas antes do modal é inválida.',
            ]);
        }

        foreach ($parcelasPreModal as $parcela) {
            if (! is_array($parcela)
                || ! isset($parcela['tipo'], $parcela['mes'])
                || ! is_numeric($parcela['tipo'])
                || ! is_numeric($parcela['mes'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'parcelasPreModal' => 'Cada parcela selecionada antes do modal deve incluir o tipo e o mês.',
                ]);
            }
        }

        foreach ($tiposPagamento as $pagamento) {
            if (is_array($pagamento)) {
                if (! isset($pagamento['tipo'], $pagamento['mes'])
                    || ! is_numeric($pagamento['tipo'])
                    || ! is_numeric($pagamento['mes'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'tipospagamento' => 'Cada tipo de pagamento deve incluir o identificador da parcela e do mês.',
                    ]);
                }
            } elseif (! is_numeric($pagamento)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'tipospagamento' => 'O identificador do tipo de pagamento é inválido.',
                ]);
            }
        }
        $talaoNumero = $this->talao($request->tipopagamento, $request->ano_lectivo);

        $multa = $request->input('multaAct', 0);
        if ($multa == 'undefined') {
            $multa = 0;
        }

        // dd($request->all());

        // dd($multa);
        $Referenciadepagamento = null;

        if (auth()->user()->can('Efetuar-MATRICULA EXTERNOS')) {

            if ($request->tipopagamento == 2) {

                // $resultado = $this->pagamentovia($request->numero, $request->totalApagar);

                // dd($request->numero, $request->totalApagar);
                //  $resultDO =$this->MpesaService->sendPaymentRequest("matricula","258".$request->numero,(float)$request->totalApagar,"matricula");
                $resultDO = new mpesaController;
                $resul = $resultDO->Mpesapagamento('matricula', $request->numero, $request->totalApagar, $talaoNumero);

                if ($resul['INS'] != 'INS-0') {

                    return ['estado' => $resul['INS'], 'messagem' => $resul['Descricao']];
                }
                $Referenciadepagamento = $resul['Referencia'];
            }

            if (isset($request->Referencia)) {
                $Referenciadepagamento = $request->Referencia;

            }
            // encaregado

            // fim

            $nomesDoencas = $request->doencas; // se não existir, cria array vazio
            $array = [];
            if ($nomesDoencas[0] == null) {

                $nomesDoencas[0] = 'Sem doença';

            }
            $doencas = '';
            foreach ($nomesDoencas as $doenca) {
                Doenca::updateOrCreate(
                    ['nome' => $doenca]);
            }
            $doencas = json_encode(Doenca::whereIn('nome', $nomesDoencas)->pluck('id')->toArray());

            $edereco = endereco::updateOrCreate(
                ['Endereco' => $request->bairro, 'RuaAvenida' => $request->rua_avenida]
            );

            $encaregado = $this->fliacao($request->nome_encarregado, $request->profissao_encarregado, $request->sexo_encarregado);
            foreach ($request->contacto as $contacto) {

                if ($contacto != null) {
                    $dados = contacto::updateOrCreate(
                        ['Descricao' => $contacto, 'encaregado_id' => $encaregado],
                        ['Descricao' => $contacto, 'encaregado_id' => $encaregado]);

                }
            }
            //   dd($edereco,$doenca,$request->all());

            $estadoSaude = $request->estado_saude;

            $pais = '';

            $pais = Pais::where('nome', $request->pais)->first();
            $provincia = provincia::updateOrCreate(['nome' => $request->provincia, 'pais_id' => $pais?->id]);
            $naturalidade = distrito::updateOrcreate(['nome' => $request->naturalidade, 'provincia_id' => $provincia?->id]);

            $dadosAlunos = Aluno::updateOrCreate(
                [
                    'nome' => $request->nome_aluno,
                    'dataNascimento' => $request->data_nascimento,
                    'sexo' => $request->sexo_aluno,

                ],
                [
                    'pai_id' => $this->fliacao($request->nome_pai, $request->profissao_pai, 'M'),
                    'mae_id' => $this->fliacao($request->nome_mae, $request->profissao_mae, 'F'),
                    'doencaCronca' => $estadoSaude,
                    'doenca_id' => $doencas,
                    'religiae_id' => $request->religiao,
                    'user_id' => auth()->user()->id,
                    'encaredado_id' => $encaregado,
                    'grauParentesto_id' => $request->grau_parentesco,
                    'endereco_id' => $edereco?->id,
                    'Quarterao' => $request->quarteirao,
                    'Casa' => $request->casa_numero,
                    'provincia_id' => $provincia?->id,
                    'naturalidade_id' => $naturalidade?->id,
                    'pais_id' => $pais?->id,
                ]
            );

            // $aque

            // dd($request->idtipopagamento,$request->all());
            $this->guardaAvatar($dadosAlunos, $request);

            // matrucula
            $mentodoPagaento = DB::table('metodo_pagamento')->where('id', $request->tipopagamento)->first();


            // $metodo = DB::table('metodo_pagamento')->where('id', $request->tipopagamento)->first();
            $metodo=metodo_pagamento::where("id", $request->tipopagamento)->with('banco')->first();
           
         

            $matricula = $this->matricular($dadosAlunos->id, $request->classe, $request->ano_lectivo,
             $Referenciadepagamento, $mentodoPagaento, $request->idtipopagamento, $request->multaActiva ?? 0, $talaoNumero);

               if(  $metodo->banco?->id??false ){
            
                $this->gerarReferenciasBancarias(  $matricula, $request->totalApagar);

            }
          
           $this->registar_pagamentos($matricula->id, $request->input('parcelasPreModal', []));
             
            $this->setpagamentos($matricula, $request->meses ?? null, $request->mesesMulta ?? null,
             $request->tipopagamento, $Referenciadepagamento, $talaoNumero,$request->totalApagar);
            // adicionar pagamentos
            $idaluno = $matricula->id;
            $anolectivo = $matricula->anolectivo_id;


            
            if ($mentodoPagaento->tipo > 0) {
               
                $requestDADOS = new Request;
                $requestDADOS->merge([
                    'Tiposaida' => 101,
                    'idAluno' => $idaluno]);

               

                $this->saidaTran($requestDADOS);
            }

            return ['estado' => 'INS-0', 'messagem' => 'Matricula Realisada Com sucesso', 'idaluno' => $idaluno,
                'anolectivo' => $anolectivo, 'talao' => $talaoNumero, 'metodo' => $request->tipopagamento];
        } else {
            $mensagem = 'nao possue a permissao de Realizar Matricula';

            return ['estado' => 'INS-897', 'messagem' => $mensagem];
        }

    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($ano)
    {


    $tipo1 = DB::table("tipos_pagamentos")->where("id", 1)->first();
$tipo2 = DB::table("tipos_pagamentos")->where("id", 2)->first();

$extrno = "Visualizar-" . trim($tipo1->Descricao ?? '');
$interno = "Visualizar-" . trim($tipo2->Descricao ?? '');


// debug opcional
// dd($extrno, $interno);

if (
    auth()->user()->can($extrno) ||
    auth()->user()->can($interno) ||
    auth()->user()->can('Ver-Aluno') ||
    auth()->user()->can('Modificar-Estado') ||
    auth()->user()->can('Editar-Aluno')
) {
    // código autorizado

            $alunosInscritos = $this->alunosInscritos;
            // dd($alunosInscritos );


            return view('registoAcademico.Alunos-inscritos', compact('alunosInscritos'));
        } else {
            $mensagem = 'nao possue a permisao de ver a lista dos alunos inscritos 4';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (auth()->user()->can('Efetuar-MATRICULA INTERNOS')) {

            $aluno = $this->alunosInscritos
                ->with(['encaregado.contacto', 'morada'])
                ->where('id', $id)
                ->firstOrFail();

            $classeDescricao = $aluno->AlunoClasse->last();
            $class = $aluno->classefrequentada->last();
            $anolectivo = anolectivo::orderByDesc('id')->first();
            if ($class && $classeDescricao?->Descricao === 'Aprovado') {
                $classesshow = $this->classes->where('id', '>', $class->id)->get();
            } elseif ($class) {
                $classesshow = $this->classes->where('id', '>=', $class->id)->get();
            } else {
                $classesshow = $this->classes->all();
            }
            $metodos = DB::table('metodo_pagamento')->get();
            $tabelavaloresano = DB::table('tabelavaloresano')->get();

            return view('registoAcademico.Aluno-matricula-atualizar', compact('aluno', 'class', 'classeDescricao', 'classesshow', 'metodos', 'anolectivo', 'tabelavaloresano'));
        } else {
            $mensagem = 'nao possue a permisao de ver a lista dos alunos inscritos 3';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */

    //  $atualizacao de matricula
    public function gerarReferencia($id, $class, Request $request)
    {
        $ano = anolectivo::where('id', $request->anolectivo)->first();
        $mentodoPagaento = DB::table('metodo_pagamento')->where('Descricao', $request->tipopagamento)->first()->id;
        // dd( $mentodoPagaento);
        $valorPagar = '';
        if (auth()->user()->can('Atualizar-Matriculas')) {
            $valorPagar = DB::table('detalhestabelavaores')
                ->where('classe_id', $class)
                ->where('anolectivo_id', $ano->anolectivo)->where('tipo', 3)->first();

        }

        // dd($request->all(), $ano,$mentodoPagaento, $request->tipopagamento,$valorPagar);

    }

    //
    public function atrualizacaoMatricula($id, Request $request)
    {

  
        if (! auth()->user()->can('Efetuar-MATRICULA INTERNOS')) {
            abort(403, 'Não tem permissão para atualizar matrículas.');
        }

        $validated = $request->validate([
            'anolectivo' => ['required', 'integer', 'exists:anolectivos,id'],
            'ClassedeAtualizacao' => ['required', 'integer', 'exists:classes,id'],
            'idtipopagamento' => ['required', 'integer'],
            'tipopagamento' => ['required', 'integer', 'exists:metodo_pagamento,id'],
            'multaActiva' => ['nullable', 'numeric', 'min:0'],
            'Referencia' => ['nullable', 'string', 'max:255'],
            'numero' => ['required_if:tipopagamento,2', 'nullable', 'string', 'regex:/^[0-9]{9}$/'],
            'meses' => ['sometimes', 'array'],
            'meses.*' => ['string'],
            'mesesMulta' => ['sometimes', 'array'],
            'mesesMulta.*' => ['string'],
            'parcelasPreModal' => ['sometimes', 'array'],
            'parcelasPreModal.*.tipo' => ['required', 'integer'],
            'parcelasPreModal.*.mes' => ['required', 'integer'],
        ]);

        $aluno = Aluno::findOrFail($id);
        $matriculaValor = DB::table('detalhestabelavaores')
            ->where('id', $validated['idtipopagamento'])
            ->where('classe_id', $validated['ClassedeAtualizacao'])
            ->where('anolectivo_id', $validated['anolectivo'])
            ->where('tipo', 2)
            ->first();

        if (! $matriculaValor) {
            abort(422, 'Não existe valor de matrícula configurado para a classe e o ano lectivo selecionados.');
        }

        $parcelas = collect($validated['parcelasPreModal'] ?? []);
        foreach ($parcelas as $parcela) {
            $existe = DB::table('detalhestabelavaores')
                ->where('classe_id', $validated['ClassedeAtualizacao'])
                ->where('anolectivo_id', $validated['anolectivo'])
                ->where('tipo', $parcela['tipo'])
                ->where('mes', $parcela['mes'])
                ->exists();

            if (! $existe) {
                abort(422, 'Uma das parcelas selecionadas não pertence à classe e ao ano lectivo indicados.');
            }
        }

        $mesesSelecionados = [];
        $multaSelecionada = [];
        $totalApagar = (float) $matriculaValor->valorDescricao;
        $valorMatriculaComMulta = 0;
        if ((float) ($validated['multaActiva'] ?? 0) > 0) {
            if (Carbon::parse($matriculaValor->limite)->isFuture()) {
                abort(422, 'Não é possível aplicar multa antes da data limite da matrícula.');
            }
            $valorMatriculaComMulta = (float) $matriculaValor->valorDescricao
                * ((float) $matriculaValor->multa / 100);
            $totalApagar += $valorMatriculaComMulta;
        }

        foreach ($validated['meses'] ?? [] as $mesJson) {
            $mes = json_decode($mesJson, true);
            if (! is_array($mes) || empty($mes['tipo']) || empty($mes['mes'])) {
                abort(422, 'Uma das parcelas de pagamento é inválida.');
            }

            $valorParcela = DB::table('detalhestabelavaores')
                ->where('id', $mes['tipo'])
                ->where('classe_id', $validated['ClassedeAtualizacao'])
                ->where('anolectivo_id', $validated['anolectivo'])
                ->where('mes', $mes['mes'])
                ->first();

            if (! $valorParcela) {
                abort(422, 'Uma das parcelas selecionadas não está configurada para esta matrícula.');
            }

            $mesesSelecionados[] = $mesJson;
            $totalApagar += (float) $valorParcela->valorDescricao;
        }

        foreach ($validated['mesesMulta'] ?? [] as $multaJson) {
            $multa = json_decode($multaJson, true);
            if (! is_array($multa) || empty($multa['tipo']) || empty($multa['mes'])) {
                abort(422, 'Uma das multas selecionadas é inválida.');
            }

            $valorParcela = DB::table('detalhestabelavaores')
                ->where('id', $multa['tipo'])
                ->where('classe_id', $validated['ClassedeAtualizacao'])
                ->where('anolectivo_id', $validated['anolectivo'])
                ->where('mes', $multa['mes'])
                ->first();

            if (! $valorParcela || Carbon::parse($valorParcela->limite)->isFuture()) {
                abort(422, 'A multa selecionada não é válida para a parcela indicada.');
            }

            $mesCorrespondente = collect($validated['meses'] ?? [])
                ->contains(function ($mesJson) use ($multa) {
                    $mes = json_decode($mesJson, true);

                    return is_array($mes)
                        && (int) $mes['tipo'] === (int) $multa['tipo']
                        && (int) $mes['mes'] === (int) $multa['mes'];
                });

            if (! $mesCorrespondente) {
                abort(422, 'A multa seleccionada não corresponde a uma parcela seleccionada.');
            }

            $valorMulta = (float) $valorParcela->valorDescricao * ((float) $valorParcela->multa / 100);
            $multa['valor'] = $valorMulta;
            $multaSelecionada[] = json_encode($multa);
            $totalApagar += $valorMulta;
        }

        //  $metodo = DB::table('metodo_pagamento')->where('id', $validated['tipopagamento'])->first();



        $metodo = metodo_pagamento::with('banco')->where('id',$validated['tipopagamento'])->first();
        
        $referenciaPagamento = $validated['Referencia'] ?? null;
        $talaoNumero = $this->talao($metodo->id, $validated['anolectivo']);

        if ((int) $metodo->id === 2) {
            $resultadoMpesa = (new mpesaController)->Mpesapagamento(
                'matricula',
                $validated['numero'],
                $totalApagar,
                $talaoNumero
            );

            if (($resultadoMpesa['INS'] ?? null) !== 'INS-0') {
                return [
                    'estado' => $resultadoMpesa['INS'] ?? 'INS-1',
                    'messagem' => $resultadoMpesa['Descricao'] ?? 'Não foi possível iniciar o pagamento M-Pesa.',
                ];
            }

            $referenciaPagamento = $resultadoMpesa['Referencia'] ?? null;
        }

        $this->guardaAvatar($aluno, $request);

        $matricula = DB::transaction(function () use (
            $aluno,
            $validated,
            $metodo,
            $referenciaPagamento,
            $valorMatriculaComMulta,
            $talaoNumero,
            $parcelas,
            $mesesSelecionados,
            $multaSelecionada,
            $totalApagar
        ) {
            $matricula = $this->matricular(
                $aluno->id,
                $validated['ClassedeAtualizacao'],
                $validated['anolectivo'],
                $referenciaPagamento,
                $metodo,
                $validated['idtipopagamento'],
                $valorMatriculaComMulta,
                $talaoNumero
            );

            

            if ($metodo->banco) {
                $this->gerarReferenciasBancarias($matricula, $totalApagar);
            }

            $this->registar_pagamentos($matricula->id, $parcelas->all());

            
            $this->setpagamentos(
                $matricula,
                $mesesSelecionados ?: null,
                $multaSelecionada ?: null,
                $metodo->id,
                $referenciaPagamento,
                $talaoNumero
            );



              if ($metodo->tipo > 0) {
               
                $requestDADOS = new Request;
                $requestDADOS->merge([
                    'Tiposaida' => 101,
                    'idAluno' => $matricula->id]);

               

                $this->saidaTran($requestDADOS);
            }


            return $matricula;
        });

        return [
            'estado' => 'INS-0',
            'message' => 'Matrícula atualizada com sucesso.',
            'messagem' => 'Matrícula atualizada com sucesso.',
            'idaluno' => $matricula->id,
            'anolectivo' => $matricula->anolectivo_id,
            'talao' => $talaoNumero,
            'metodo' => $metodo->id,
            'meses' => $mesesSelecionados,
        ];
    }

    public function update(Request $request, $id)
    {

        if (auth()->user()->can('Editar-Aluno')) {
            $parcelasPreModal = null;
            if ($request->has('parcelasPreModal')) {
                $parcelasPreModal = $request->validate([
                    'parcelasPreModal' => ['array'],
                    'parcelasPreModal.*.tipo' => ['required', 'integer'],
                    'parcelasPreModal.*.mes' => ['required', 'integer'],
                ])['parcelasPreModal'];

                foreach ($parcelasPreModal as $parcela) {
                    $parcelaExiste = DB::table('detalhestabelavaores')
                        ->where('anolectivo_id', $request->ano_lectivo)
                        ->where('classe_id', $request->classe)
                        ->where('tipo', $parcela['tipo'])
                        ->where('mes', $parcela['mes'])
                        ->exists();

                    if (! $parcelaExiste) {
                        abort(422, 'Uma das parcelas selecionadas não pertence à classe e ao ano lectivo indicados.');
                    }
                }
            }

            // fim

            $nomesDoencas = $request->doencas; // se não existir, cria array vazio
            $array = [];
            if ($nomesDoencas[0] == null) {

                $nomesDoencas[0] = 'Sem doença';

            }
            $doencas = '';
            foreach ($nomesDoencas as $doenca) {
                Doenca::updateOrCreate(
                    ['nome' => $doenca]);
            }
            $doencas = json_encode(Doenca::whereIn('nome', $nomesDoencas)->pluck('id')->toArray());

            $edereco = endereco::updateOrCreate(
                ['Endereco' => $request?->bairro, 'RuaAvenida' => $request?->rua_avenida]
            );

            $encaregado = $this->fliacao($request->nome_encarregado, $request->profissao_encarregado, $request->sexo_encarregado);
            foreach ($request->contacto as $contacto) {

                if ($contacto != null) {
                    $dados = contacto::updateOrCreate(
                        ['Descricao' => $contacto, 'encaregado_id' => $encaregado],
                        ['Descricao' => $contacto, 'encaregado_id' => $encaregado]);

                }
            }
            //   dd($edereco,$doenca,$request->all());

            $estadoSaude = $request->estado_saude;

            $pais = '';

            $pais = Pais::where('nome', $request->pais)->first();

            $provincia = provincia::updateOrCreate(['nome' => $request?->provincia, 'pais_id' => $pais?->id]);


            $naturalidade = distrito::updateOrcreate(['nome' => $request->naturalidade, 'provincia_id' => $provincia->id]);

            //   dd($request->all());
            $alunoid = alunoClasse::where('id', $id)->update(['classe_id' => $request->classe,
                'anolectivo_id' => $request->ano_lectivo]);

            // dd($alunoid);
            $alunoid = alunoClasse::where('id', $id)->first();

            $dadosAlunos = Aluno::where('id', $alunoid->aluno_id)->update([
                'dataNascimento' => $request->data_nascimento,
                'nome' => $request->nome_aluno,
                'doencaCronca' => $estadoSaude,
                'doenca_id' => $doencas,
                'religiae_id' => $request->religiao,
                'user_id' => auth()->user()->id,
                'sexo' => $request->sexo_aluno,
                'encaredado_id' => $encaregado,
                'grauParentesto_id' => $request->grau_parentesco,
                'endereco_id' => $edereco->id,
                'Quarterao' => $request->quarteirao,
                'Casa' => $request->casa_numero,
                'provincia_id' => $provincia->id,
                'naturalidade_id' => $naturalidade->id,
                'pai_id' => $this->fliacao($request->nome_pai, $request->profissao_pai, 'M'),
                'mae_id' => $this->fliacao($request->nome_mae, $request->profissao_mae, 'F'),
                'pais_id' => $pais?->id,
            ]);

            $aluno = Aluno::where('id', $alunoid->aluno_id)->first();

            // $aque

            // dd($request->idtipopagamento,$request->all());
            $this->guardaAvatar($aluno, $request);

            // dd($request->all(),$dadosAlunos);

            if ($parcelasPreModal !== null) {
                $this->registar_pagamentos($alunoid->id, $parcelasPreModal);
            } elseif (! empty($request->tipospagamento)) {
                $table = array_unique(DB::table('detalhestabelavaores')
                    ->where('anolectivo_id', $request->ano_lectivo)
                    ->where('classe_id', $request->classe)
                    ->whereIn('tipo', $request->tipospagamento)
                    ->pluck('id')->toArray());

                // dd(array_unique($table));

                $this->registar_pagamentos($alunoid->id, $table??[]);
            }

            return redirect()->route('aluno.index');

        } else {
            $mensagem = 'nao possue a permissao de Atualizar dados do aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {

        if (auth()->user()->can('Apagar-Aluno')) {

            $alunoidClassfrequenta = Aluno::where('id', $id)->first()->AlunoClasse;

            foreach ($alunoidClassfrequenta as $alunoidClassfrequentaval) {
                $mensalidade = mensalidade::where('aluno_classe_id', $alunoidClassfrequentaval->id)->delete();
            }

            Aluno::where('id', $id)->delete();

            // observar que apagou dados do aluno
            $this->observador($id, 'Aluno', 'delete');

            return redirect()->Route('aluno.mostrar');
        } else {
            $mensagem = 'Não possui a permissão de apagar  Aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }

    public function photo()
    {

        return view('registoAcademico.capture-web');
    }

  public function matricular($aluno, $classe, $ano, $refe, $metodo, $tipoPagamento, $multa, $talo)
{
    $table = DB::table('detalhestabelavaores')
        ->where('id', $tipoPagamento)
        ->where('anolectivo_id', $ano)
        ->where('classe_id', $classe)
        ->where('tipo', 1)
        ->first();

    if (!$table) {
        abort(422, "Configuração de matrícula não encontrada para a classe {$classe} e ano {$ano}.");
    }

    if (!$metodo) {
        abort(422, 'Método de pagamento não encontrado.');
    }

    $estado = ((int) $metodo->tipo > 0) ? 'Pendente' : 'Activo';

    $multaActiva = ((float) $multa > 0) ? 1 : 0;

    $dados = alunoClasse::updateOrCreate(
        [
            'aluno_id' => $aluno,
            'anolectivo_id' => $ano,
        ],
        [
            'classe_id' => $classe,
            'tipo_Pagamento_id' => $table->id,
            'metodo_pagamento' => $metodo->id,
            'usuario_registou' => auth()->id(),
            'estado' => $estado,
            'referencia' => $refe,
            'multaActiva' => $multaActiva,
            'Multa' => (float) $multa,
            'Ntalao' => $talo,
        ]
    );

    $this->observador($dados->id, 'Aluno', 'matricula');

    return $dados;
}
    public function edititaer($id, $ano)
    {
  $contactos="";
        if (auth()->user()->can('Editar-Aluno')) {
            // $dados=$this->alunosInscritos->where('id',$id)->first();;
            $dados = DB::table('alunosescritos')->where('id', $id)
                ->where('anolectivo_id', $ano)
                ->first();


                $contactos=contacto::whereIn("encaregado_id",[ $dados->Encaregado_id,$dados->id_pai,$dados->id_mae])->get();
    //    dd( $dados,$contactos);
            $religiao = $this->religiao->all();
            $profissao = $this->profissao->all();
            $doencasCronicas = $this->doencas->all();
            $classes = $this->classes->all();
            $grauparentesco = $this->grauparentesco->all();
            $classeAluno = DB::table('aluno_classes')
                ->where('aluno_id', $id)
                ->where('anolectivo_id', $ano)
                ->first();
            $anolectivo = DB::table('anolectivos')->get();
            $tabelavaloresano = DB::table('tabelavaloresano')->get();
            $doenca = Doenca::all();

            $tipoPagamento = DB::table('outros_pagamentosview')
                ->join('detalhestabelavaores', 'outros_pagamentosview.tipo_pagamento_id', '=', 'detalhestabelavaores.id')
                ->where('outros_pagamentosview.aluno_classe_id', $dados->idAlunoclasse)
                ->select('detalhestabelavaores.tipo', 'outros_pagamentosview.mes_id')
                ->distinct()
                ->get();
            $mesesNomes = DB::table('meses')->pluck('Descricao', 'id');
            //  dd($tipoPagamento);

            

            return view('registoAcademico.matricular-atualizar-dados',
                compact('religiao', 'profissao', 'doencasCronicas', 'classes', 'grauparentesco', 'dados', 'classeAluno', 'anolectivo', 'ano', 'tabelavaloresano', 'doenca', 'tipoPagamento', 'mesesNomes', 'contactos'));

        } else {
            $mensagem = 'nao possue a permissao de Atualizar dados do aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }

       public function visualizarAluno($id, $ano = null, $flag = null)
    {
        $dadosmatricula = collect();
        $request = Request();
        $host = $request->getHost();
// dd($id);
        $subdomain = explode('.', $host)[0];

        if (auth()->user()->can('Ver-Aluno')) {
            $aluno = DB::table('alunosescritos')->where('id', $id)->where('anolectivo_id', $ano)->first();
            $contactos=contacto::whereIn("encaregado_id",[ $aluno->Encaregado_id,$aluno->id_pai,$aluno->id_mae])->get();
            $codigoAluno = DB::table('alunos')->where('id', $id)->value('CodigoAluno');

            //  dd($aluno);

            $contactos = DB::table('contactos')->where('encaregado_id', $aluno->Encaregado_id)->get();

            $dadosdedata =collect();
            //  collect(DB::select('CALL  formadepagamentos(?)', [$aluno->anolectivo]));
            // $tiposPagamento = $dadoMesalidades->pluck('tipoPagamento_id')->unique();
// dd($dadosdedata);
            $dados = DB::table('outros_pagamentosview')->where('aluno_classe_id', $aluno->idAlunoclasse)->get();
            $tiposPagamento = $dados->pluck('tipo_pagamento_id')->unique();

            // dd($aluno);

            $talao = $aluno->Ntalao;

            foreach ($tiposPagamento as $item) {
                $dadosmatricula->push([
                    'id' => $item,
                    'Descrica' => $dados
                        ->where('tipo_pagamento_id', $item)
                        ->pluck('tipodepagamentoDescricao')
                        ->unique()
                        ->first(), // pega a primeira descrição única
                    'parcelas' => $dados
                        ->where('tipo_pagamento_id', $item)
                        ->pluck('tipodepagamentoDescricao')
                        ->count(),
                    'pagasNodia' => $dados
                        ->where('tipo_pagamento_id', $item)
                        ->where('Ntalao', $aluno->Ntalao),

                ]);

                // aqui você pode salvar ou acumular $ em um array maior
            }
            $x = 0;
            $meses = $request->meses;
            $dadosMes = [];
            $dadadoitem =   $dados->
                where('Ntalao', $aluno->Ntalao);
            foreach ($dadadoitem as $item) {
                // dd($item->tipo_pagamento_id);
                // $item= (object)$item;
                $dadosMes[$x]['tipo'] = $item->tipo_pagamento_id;
                $dadosMes[$x]['mes'] = $item->mes_id;
                $x++;
            }

            // dd($dadosMes);
            $idaluno = $aluno;
            //          return ["estado"=>"INS-0","messagem"=>"Matricula Realisada Com sucesso",'idaluno' => $idaluno,
            //          'anolectivo' => $anolectivo,"meses"=>$dadosMes,"metodo"=>$request->tipopagamento];
            //    dd($dadosmatricula,$dadosmatricula,$aluno);

            return view('registoAcademico.Visualizar-dados-Recibo', compact('aluno', 'codigoAluno', 'flag', 'dadosMes', 'idaluno',
                'dadosdedata', 'contactos', 'ano', 'subdomain', 'dadosmatricula','contactos'));
        } else {
            $mensagem = 'nao possue a permissao de  Ver dados do aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }


    public function visualizarAlunoCheio($id, $ano = null, $flag = null)
    {
        if (auth()->user()->can('Ver-Aluno')) {
            $aluno = DB::table('alunosescritos')->where('id', $id)->where('anolectivo_id', $ano)->first();

            $dadoMesalidades = DB::table('mensalidadesview')->where('id', $id)->where('anolectivo_id', $ano)->get();
            $contactos = DB::table('contactos')->where('encaregado_id', $aluno->Encaregado_id)->get();

            return view('registoAcademico.Visualizar-dados-Recibocheio', compact('aluno', 'flag', 'dadoMesalidades', 'contactos', 'ano'));
        } else {
            $mensagem = 'nao possue a permissao de  Ver dados do aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }
    }

      public function Informacao($id)
    {
        // Buscar aluno


        $alunoclass=alunoClasse::where("id",$id)->first();

        $aluno = $this->alunosInscritos->where('id', $alunoclass->aluno_id)->firstOrFail();



        $classeDescricao = $aluno->AlunoClasse->last();
        $class = $aluno->classefrequentada->last();

        // Definir classes a mostrar conforme situação
        if ($classeDescricao->Descricao === 'Aprovado') {
            $classesshow = $this->classes->where('id', '>', $class->id)->get();
        } else {
            $classesshow = $this->classes->where('id', '>=', $class->id)->get();
        }

        // Outros dados do processo
        $processo_id = $aluno->id.'/'.now()->year;
        $data_abertura = now()->format('d/m/Y');
        $ano_lectivo = now()->year;
        $conf = DB::table('config')->first();

        // ⚠️ Corrigir: variável $observacoes não estava definida
        $observacoes = $aluno->observacoes ?? null;

        $dadosanteriores = DB::table('alunosescritos')->where('id', $id)->orderBy('idAlunoclasse', 'asc')->get();

        // Dados enviados à view
        $data = [
            'dadosAnterior' => $dadosanteriores,
            'aluno' => $aluno,
            'class' => $class,
            'classeDescricao' => $classeDescricao,
            'classesshow' => $classesshow,
            'observacoes' => $observacoes,
            'processo_id' => $processo_id,
            'data_abertura' => $data_abertura,
            'ano_lectivo' => $ano_lectivo,
            'conf' => $conf,
        ];

        // Renderizar a view como HTML

        $html = view('registoAcademico.imprimirInformacao', $data)->render();

        return $html;
        // Criar o PDF em A3 Landscape
        $css = file_get_contents(public_path('css/processsoIndivual.css'));
        $html2pdf = new Html2Pdf('L', 'A3', 'pt', true, 'UTF-8', [5, 5, 5, 5]);
        // $html2pdf->setTestTdInOnePage(false);
        $html2pdf->setTestIsImage(false);
        // $html2pdf->pdf->SetDisplayMode('fullpage');

        $css = file_get_contents(public_path('css/processsoIndivual.css'));
        $html2pdf->writeHTML('<style>'.$css.'</style>'.$html);

        // Nome do arquivo final
        $filename = 'processo_individual_'.Str::slug($aluno->nome).'_'.str_replace('/', '-', $processo_id).'.pdf';

        // 👉 Exibir no navegador (outra opção abaixo: salvar)
        return response($html2pdf->output($filename, 'S'))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"$filename\"");
    }
    public function fichaAluno($id)
    {
        // Buscar aluno
        $aluno = $this->alunosInscritos->where('id', $id)->firstOrFail();
        $classeDescricao = $aluno->AlunoClasse->last();
        $class = $aluno->classefrequentada->last();

        // Definir classes a mostrar conforme situação
        if ($classeDescricao->Descricao === 'Aprovado') {
            $classesshow = $this->classes->where('id', '>', $class->id)->get();
        } else {
            $classesshow = $this->classes->where('id', '>=', $class->id)->get();
        }

        // Outros dados do processo
        $processo_id = $aluno->id.'/'.now()->year;
        $data_abertura = now()->format('d/m/Y');
        $ano_lectivo = now()->year;
        $conf = DB::table('config')->first();

        // ⚠️ Corrigir: variável $observacoes não estava definida
        $observacoes = $aluno->observacoes ?? null;

        $dadosanteriores = DB::table('alunosescritos')->where('id', $id)->orderBy('idAlunoclasse', 'asc')->get();

        // Dados enviados à view
        $data = [
            'dadosAnterior' => $dadosanteriores,
            'aluno' => $aluno,
            'class' => $class,
            'classeDescricao' => $classeDescricao,
            'classesshow' => $classesshow,
            'observacoes' => $observacoes,
            'processo_id' => $processo_id,
            'data_abertura' => $data_abertura,
            'ano_lectivo' => $ano_lectivo,
            'conf' => $conf,
        ];

        // Renderizar a view como HTML

        $html = view('registoAcademico.Documentos.fichaAluno', $data)->render();

        return $html;
        // Criar o PDF em A3 Landscape
        $css = file_get_contents(public_path('css/processsoIndivual.css'));
        $html2pdf = new Html2Pdf('L', 'A3', 'pt', true, 'UTF-8', [5, 5, 5, 5]);
        // $html2pdf->setTestTdInOnePage(false);
        $html2pdf->setTestIsImage(false);
        // $html2pdf->pdf->SetDisplayMode('fullpage');

        $css = file_get_contents(public_path('css/processsoIndivual.css'));
        $html2pdf->writeHTML('<style>'.$css.'</style>'.$html);

        // Nome do arquivo final
        $filename = 'processo_individual_'.Str::slug($aluno->nome).'_'.str_replace('/', '-', $processo_id).'.pdf';

        // 👉 Exibir no navegador (outra opção abaixo: salvar)
        return response($html2pdf->output($filename, 'S'))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"$filename\"");
    }

    public function imprimir_reciboMatricula($anolectivo, $id, $talao,
    $metodoId, $flag = null)
    {
        // Buscar método de pagamento

        $nomeDoc="Recibo";
        $aluno = alunoClasse::where('id', $id)->first();


        if($flag==null){
            $talao=$aluno->Ntalao;

        }
       
// 2º - Carrega as relações com o filtro correto
$aluno->load([
    "TBdetalhes",
    "Aluno",
    "classe",
    "mensalidades"=> function ($query) use($talao) {
        $query->withTrashed()
            ->where('Ntalao', $talao);

    },
    "referencias",
    
]);

  $metodo=metodo_pagamento::where('id',$metodoId)->with('banco')->first();


$dados=$aluno;

// dd($dados->metodopagamento);
$dadoscolect=collect();
$referencia1=$aluno->referencia;
if($aluno->estado=="Pendente"){

$referencia1=$aluno->referencias->where("tipo_pagamento_id",$aluno->tipo_Pagamento_id)
       ->where("aluno_classe_id",$aluno->id)
       ->where("mes_id",$aluno->TBdetalhes->mes)
       ->where("flag",1)
       ->where("banco_id",$dados->metodopagamento->banco->id)
    ->where("Multa",$aluno->multaActiva==0?null:1)->first()?->referencia;
    // $referencia1=$referencia1??$aluno->referencia;

}



if($flag!=1){
    $dadoscolect->push([
        "metodo"=>$aluno->TBdetalhes->Descricao,
        "mes"=>$aluno->TBdetalhes->mesNome,
        "estado"=>$aluno->estado,
        "referencia"=>$referencia1??null,
        "via"=>$dados->metodopagamento,
        "valor"=>$aluno->TBdetalhes->valorDescricao,
        "limite"=>$aluno->TBdetalhes->limite
         ]);

}

foreach($aluno->mensalidades as $item){

$multaactiva=0;
$multa=0;



$dadositem=$item->TBdetalhes($item->tipo_pagamento_id , $item->mes_id);

if (
    $metodo->banco &&
    Carbon::parse($dadositem->limite)->startOfDay()->lt(Carbon::today())
) {

    $multa = ($dadositem->multa / 100) * $dadositem->valorDescricao;

    $multaactiva = 1;
    //  dd(  $multaactiva,$dadositem->limite,$dadositem);
}
    
    else{
        $multa=0;
$multaactiva=0;
    }


   


$referencia="";

if($item->Estado=="Não pago"){
$referencia=$item->referencidas($item->mes_id,$item->tipo_pagamento_id ,$aluno->id)
->where("Multa",$multaactiva)
->where("banco_id",$item->metodopagamento->banco->id)
->first()?->referencia;



}
else{
    $referencia=$item->referencia;

}



    $dadoscolect->push([
         "metodo"=>$dadositem->Descricao,
        "mes"=>$dadositem->mesNome,
        "referencia"=>$referencia,
        "via"=>$item->metodopagamento,
        "valor"=>$dadositem->valorDescricao+$multa,
         "estado"=>$item->Estado,
        "limite"=>$dadositem->limite

    ]);


}





//  dd($flag,$talao,$aluno);


      

        if($dadoscolect[0]["estado"]=="Pendente"){
$nomeDoc="Comprovativo de Pre inscrição";
        }
         elseif($dadoscolect[0]["estado"]=="Não pago"){
            $nomeDoc="Referencias para Pagamento";

         }
         else{
              $nomeDoc="Recibo"; 
         }

        
     



$dadoscolect=$dadoscolect;

   
// dd($dadoscolect);
        // $pdf = Pdf::load
      return  View('registoAcademico.recibo-matricula-Remprimir',
    compact('aluno','nomeDoc','aluno','metodo','flag','dadoscolect'));

        $pdf->setPaper('A5', 'portrait');

        return $pdf->stream('recibo-matricula.pdf');
    }

    // apagar difinitivamente
    public function Reciclagem()
    {
        $alunosReciclagem = DB::table('alunos')->where('deleted_at', '<>', null)
            ->join('aluno_classes', 'aluno_classes.id', '=', 'alunos.id')
            ->join('classes', 'classes.id', '=', 'aluno_classes.classe_id')
            ->join('anolectivos', 'anolectivos.id', '=', 'aluno_classes.anolectivo_id')
            ->join('enderecos', 'enderecos.id', '=', 'alunos.endereco_id')
            ->join('encaregados', 'encaregados.id', '=', 'alunos.encaredado_id')
            ->join('grauparentestos', 'grauparentestos.id', '=', 'alunos.grauParentesto_id')
            ->get(['alunos.nome', 'alunos.dataNascimento as dataNascimento',
                'alunos.sexo',
                'alunos.id',
                'alunos.Tipo',
                'classes.Descricao as classe',
                'enderecos.Endereco',
                'anolectivos.anolectivo',
                'encaregados.nome as nomeencaregado',
                'grauparentestos.Descricao as encaregadoGrauparentesco',
                'enderecos.RuaAvenida']);

        // dd($alunosReciclagem);
        return view('registoAcademico.Alunos-reciclagem', compact('alunosReciclagem'));
    }

    public function apagarDifinitivo($id)
    {
        // remove
        // $ded=DB::table('')->get();

    }

    public function dadosAlunosAno($ano = null, $classe = null)
    {

   $tipo1 = DB::table("tipos_pagamentos")->where("id", 1)->first();
$tipo2 = DB::table("tipos_pagamentos")->where("id", 2)->first();

$extrno = "Visualizar-" . trim($tipo1->Descricao ?? '');
$interno = "Visualizar-" . trim($tipo2->Descricao ?? '');

// debug opcional
// dd($extrno, $interno);

if (
    auth()->user()->can($extrno) ||
    auth()->user()->can($interno) ||
    auth()->user()->can('Ver-Aluno') ||
    auth()->user()->can('Modificar-Estado') ||
    auth()->user()->can('Editar-Aluno')
) {
    // código autorizado


        $retornoAlunos = '';
        $mes = meses::all();
        if ($classe != null) {
            $retornoAlunos = DB::table('alunosescritos')
                ->where('anolectivo_id', $ano)
                ->where('classe_id', $classe)
                ->get();

        } else {
            $retornoAlunos = DB::table('alunosescritos')->where('anolectivo_id', $ano)->get();
        }
        $tipossaida = tipossaida::all();
        $classes = classe::all();


        return view('registoAcademico.Alunos-inscritos', compact('retornoAlunos', 'mes', 'tipossaida', 'classes'));
 }
 else {
            $mensagem = 'nao possue a permisao de ver a lista dos alunos inscritos 4';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }



    public function alterarclasse($ano = null, $classe = null)
    {

   $tipo1 = DB::table("tipos_pagamentos")->where("id", 1)->first();
$tipo2 = DB::table("tipos_pagamentos")->where("id", 2)->first();

$extrno = "Visualizar-" . trim($tipo1->Descricao ?? '');
$interno = "Visualizar-" . trim($tipo2->Descricao ?? '');

// debug opcional
// dd($extrno, $interno);

if (
    auth()->user()->can($extrno) ||
    auth()->user()->can($interno) ||
    auth()->user()->can('Ver-Aluno') ||
    auth()->user()->can('Modificar-Estado') ||
    auth()->user()->can('Editar-Aluno')
) {
    // código autorizado


        $retornoAlunos = '';
        if ($classe != null) {
            $retornoAlunos = DB::table('alunosescritos')
                ->where('anolectivo_id', $ano)
                ->where('classe_id', $classe)
                ->get();
        } else {
            $retornoAlunos = DB::table('alunosescritos')->where('anolectivo_id', $ano)->get();
        }
        $classes = classe::orderBy('id')->get();
        $turmas = DB::table('turmas')
           ->where('ano_lecttivo_id', $ano)
            ->get();
           
        $idsAlunos = $retornoAlunos->pluck('idAlunoclasse')->filter()->all();
        $turmasDosAlunos = $idsAlunos
            ? DB::table('turma_alunos')
                ->whereIn('aluno_classe_id', $idsAlunos)
                ->pluck('turma_id', 'aluno_classe_id')
            : collect();

        foreach ($retornoAlunos as $aluno) {
            $aluno->turma_id = $turmasDosAlunos->get($aluno->idAlunoclasse);
        }


        return view('registoAcademico.Alunos-inscritos-alterarClasse', compact('retornoAlunos', 'classes', 'turmas', 'ano', 'classe'));
 }
 else {
            $mensagem = 'nao possue a permisao de ver a lista dos alunos inscritos 4';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }

    public function modeloImportacaoClassesAlunos($ano, $classe)
    {
        abort_unless(auth()->user()->can('Editar-Aluno'), 403);

        $anolectivo = anolectivo::findOrFail($ano);
        $classeOrigem = classe::findOrFail($classe);
        $alunos = DB::table('alunosescritos')
            ->where('anolectivo_id', $anolectivo->id)
            ->where('classe_id', $classeOrigem->id)
            ->orderBy('nome')
            ->get(['idAlunoclasse', 'nome', 'turma', 'classe'])
            ->map(function ($aluno) {
                return [$aluno->idAlunoclasse, $aluno->nome, $aluno->turma ?? '', $aluno->classe];
            });

        $classes = classe::orderBy('id')->pluck('Descricao')->filter()->values()->all();
        $turmas = DB::table('turmas')
            ->where('ano_lecttivo_id', $anolectivo->id)
            ->orderBy('Descricao')
            ->pluck('Descricao')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $export = new ModeloImportacaoClassesAlunosExport(
            $classeOrigem->Descricao,
            $anolectivo->anolectivo,
            $alunos,
            $classes,
            $turmas
        );

        return Excel::download(
            $export,
            'Modelo_Importacao_Classes_' . Str::slug($classeOrigem->Descricao) . '.xlsx'
        );
    }

    public function previsualizarImportacaoClassesAlunos(Request $request, $ano, $classe)
    {
        abort_unless($request->user()->can('Editar-Aluno'), 403);

        $validated = $request->validate([
            'ficheiro' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);
        $anolectivo = anolectivo::findOrFail($ano);
        $classeOrigem = classe::findOrFail($classe);
        try {
            $rows = IOFactory::load($validated['ficheiro']->getRealPath())
                ->getActiveSheet()
                ->toArray(null, true, true, false);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception $exception) {
            return response()->json([
                'message' => 'Não foi possível ler o ficheiro Excel. Verifique se o ficheiro está íntegro.',
            ], 422);
        }

        $headerIndex = null;
        $columns = [];

        foreach (array_slice($rows, 0, 20, true) as $index => $row) {
            $candidate = [];

            foreach ($row as $columnIndex => $heading) {
                $heading = Str::ascii(Str::lower(trim((string) $heading)));

                if (in_array($heading, ['id matricula', 'codigo', 'id'], true)) {
                    $candidate['id'] = $columnIndex;
                } elseif ($heading === 'nome') {
                    $candidate['nome'] = $columnIndex;
                } elseif ($heading === 'turma') {
                    $candidate['turma'] = $columnIndex;
                } elseif ($heading === 'classe') {
                    $candidate['classe'] = $columnIndex;
                }
            }

            if (isset($candidate['id'], $candidate['nome'], $candidate['turma'], $candidate['classe'])) {
                $headerIndex = $index;
                $columns = $candidate;
                break;
            }
        }

        if ($headerIndex === null) {
            return response()->json([
                'message' => 'O ficheiro deve conter as colunas ID Matrícula, Nome, Turma e Classe.',
            ], 422);
        }

        if (count($rows) - $headerIndex - 1 > 5000) {
            return response()->json([
                'message' => 'O ficheiro não pode conter mais de 5.000 matrículas por envio.',
            ], 422);
        }

        $classesPorDescricao = [];
        foreach (classe::orderBy('id')->get(['id', 'Descricao']) as $classeDisponivel) {
            $descricao = Str::ascii(Str::lower(trim($classeDisponivel->Descricao)));
            if (array_key_exists($descricao, $classesPorDescricao)) {
                $classesPorDescricao[$descricao] = null;
            } else {
                $classesPorDescricao[$descricao] = $classeDisponivel;
            }
        }

        $turmasDisponiveis = DB::table('turmas')
            ->where('ano_lecttivo_id', $anolectivo->id)
            ->orderBy('Descricao')
            ->orderBy('id')
            ->get(['id', 'Descricao', 'classe_id'])
            ->keyBy('id');
        $turmasPorClasse = [];
        foreach ($turmasDisponiveis as $turmaDisponivel) {
            $descricao = Str::ascii(Str::lower(trim($turmaDisponivel->Descricao)));
            $classeId = (int) $turmaDisponivel->classe_id;
            if (!array_key_exists($descricao, $turmasPorClasse[$classeId] ?? [])) {
                $turmasPorClasse[$classeId][$descricao] = $turmaDisponivel;
            }
        }

        $linhas = [];
        $idsVistos = [];
        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            $idRaw = trim((string) ($row[$columns['id']] ?? ''));
            $nome = trim((string) ($row[$columns['nome']] ?? ''));
            $turma = trim((string) ($row[$columns['turma']] ?? ''));
            $classeDestinoNome = trim((string) ($row[$columns['classe']] ?? ''));

            if ($idRaw === '' && $nome === '' && $turma === '' && $classeDestinoNome === '') {
                continue;
            }

            $numeroLinha = $index + 1;
            if (
                !is_numeric($idRaw) ||
                (float) $idRaw !== (float) (int) $idRaw ||
                (int) $idRaw < 1 ||
                $nome === '' ||
                $classeDestinoNome === ''
            ) {
                return response()->json([
                    'message' => "A linha {$numeroLinha} precisa de um ID Matrícula, Nome e Classe válidos.",
                ], 422);
            }

            $id = (int) $idRaw;
            if (isset($idsVistos[$id])) {
                return response()->json([
                    'message' => "A matrícula {$id} aparece mais de uma vez no ficheiro.",
                ], 422);
            }
            $idsVistos[$id] = true;

            $classeDestino = $classesPorDescricao[Str::ascii(Str::lower($classeDestinoNome))] ?? null;
            if (!$classeDestino) {
                return response()->json([
                    'message' => "A classe '{$classeDestinoNome}' da linha {$numeroLinha} não existe ou é ambígua.",
                ], 422);
            }

            $linhas[] = [
                'linha' => $numeroLinha,
                'id' => $id,
                'nome' => $nome,
                'turma' => $turma,
                'classe_destino' => $classeDestino,
            ];
        }

        if (!$linhas) {
            return response()->json(['message' => 'O ficheiro não contém matrículas para importar.'], 422);
        }

        $alunos = DB::table('alunosescritos')
            ->where('anolectivo_id', $anolectivo->id)
            ->where('classe_id', $classeOrigem->id)
            ->whereIn('idAlunoclasse', collect($linhas)->pluck('id'))
            ->get(['idAlunoclasse', 'nome', 'turma', 'classe', 'Classe_id'])
            ->keyBy('idAlunoclasse');
        $turmasAtuaisDosAlunos = DB::table('turma_alunos')
            ->whereIn('aluno_classe_id', $alunos->keys())
            ->pluck('turma_id', 'aluno_classe_id');

        $previsualizacao = [];
        foreach ($linhas as $linha) {
            $aluno = $alunos->get($linha['id']);
            if (
                !$aluno ||
                Str::ascii(Str::lower(trim($aluno->nome))) !== Str::ascii(Str::lower($linha['nome']))
            ) {
                return response()->json([
                    'message' => "A matrícula da linha {$linha['linha']} não corresponde a um aluno da classe e ano lectivo seleccionados.",
                ], 422);
            }

            $turmaAtualId = $turmasAtuaisDosAlunos->get($aluno->idAlunoclasse);
            $turmaDestino = null;
            $nomeTurmaDestino = trim($linha['turma']);
            if ($nomeTurmaDestino !== '') {
                $chaveTurma = Str::ascii(Str::lower($nomeTurmaDestino));
                $turmaAtual = $turmasDisponiveis->get($turmaAtualId);
                $turmaAtualMantidaAposTroca = $turmaAtual
                    && (int) $aluno->Classe_id !== (int) $linha['classe_destino']->id
                    && Str::ascii(Str::lower(trim($turmaAtual->Descricao))) === $chaveTurma;

                $turmaAtualMantidaNaMesmaClasse = $turmaAtual
                    && (int) $aluno->Classe_id === (int) $linha['classe_destino']->id
                    && Str::ascii(Str::lower(trim($turmaAtual->Descricao))) === $chaveTurma;

                if ($turmaAtualMantidaNaMesmaClasse) {
                    $turmaDestino = $turmaAtual;
                } elseif (!$turmaAtualMantidaAposTroca) {
                    $turmasDaClasse = $turmasPorClasse[(int) $linha['classe_destino']->id] ?? [];
                    $turmaDestino = $turmasDaClasse[$chaveTurma] ?? null;
                }
            }

            $turmaDestinoId = $turmaDestino ? (int) $turmaDestino->id : null;
            $previsualizacao[] = [
                'id' => $aluno->idAlunoclasse,
                'nome' => $aluno->nome,
                'turma_atual' => $aluno->turma,
                'turma_nova' => $turmaDestino ? $turmaDestino->Descricao : '',
                'turma_atual_id' => $turmaAtualId ? (int) $turmaAtualId : null,
                'turma_id' => $turmaDestinoId,
                'classe_atual' => $aluno->classe,
                'classe_atual_id' => (int) $aluno->Classe_id,
                'classe_nova' => $linha['classe_destino']->Descricao,
                'classe_id' => $linha['classe_destino']->id,
                'alterar' => (int) $aluno->Classe_id !== (int) $linha['classe_destino']->id
                    || (int) ($turmaAtualId ?? 0) !== (int) ($turmaDestinoId ?? 0),
            ];
        }

        return response()->json([
            'count' => count($previsualizacao),
            'alteracoes' => count(array_filter($previsualizacao, function ($aluno) {
                return $aluno['alterar'];
            })),
            'alunos' => $previsualizacao,
        ]);
    }

    public function moverAlunosClasseLote(Request $request)
    {


    // dd($request->all());
        abort_unless($request->user()->can('Editar-Aluno'), 403);

        // $dados = $request->validate([
        //     'anolectivo_id' => ['required', 'integer', 'exists:anolectivos,id'],
        //     'alteracoes' => ['required', 'array', 'min:1'],
        //     'alteracoes.*.id' => ['required', 'integer', 'distinct', 'exists:aluno_classes,id'],
        //     'alteracoes.*.classe_id' => ['required', 'integer', 'exists:classes,id'],
        //     'alteracoes.*.turma_id' => ['sometimes', 'nullable', 'integer', 'exists:turmas,id'],
        // ]);


        $dados=collect($request['alteracoes']);
       

        foreach ($dados as $alteracao) {

       if( $alteracao['turma_id']!='Sem Turma'):
            $idturma=turma::firstOrCreate([
                'Descricao' => $alteracao['turma_id'] ?? 'Sem Turma',
                'ano_lecttivo_id' => $request['anolectivo_id'],
                'classe_id' => $alteracao['classe_id'],
            ]);
            

           $turmaAluno = Turma_aluno::updateOrCreate(
    [
        'aluno_classe_id' => $alteracao['id'],
    ],
    [
        'turma_id' => $idturma->id,
    ]
);
       endif;

       alunoClasse::where('id', $alteracao['id'])->update([
            'classe_id' => $alteracao['classe_id'],
        ]);

      

        }
        
       

        return response()->json([
            'message' => count($dados) . ' alteração(ões) guardada(s) no banco de dados.',
            'updated' => $dados,
        ]);
    }

    public function criarConta(Request $request, Aluno $aluno)
    {
        abort_unless($request->user()->can('Editar-Aluno'), 403);

        $conta = DB::transaction(function () use ($aluno) {
            $aluno = Aluno::query()
                ->whereKey($aluno->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($aluno->CodigoAluno || $aluno->password) {
                return null;
            }

            abort_if(!$aluno->created_at, 422, 'Não foi possível determinar o ano de criação do aluno.');

            $ano = Carbon::parse($aluno->created_at)->year;
            $ultimoCodigo = DB::table('alunos')
    ->whereNotNull('CodigoAluno')
    ->whereYear('created_at', $ano)
    ->max('CodigoAluno');

$sequencia = $ultimoCodigo
    ? $ultimoCodigo + 1
    : $ano . '0001';

            $aluno->CodigoAluno = $sequencia;
            $aluno->password = Hash::make($sequencia);
            $aluno->save();

            return ['codigo' => $sequencia, 'password' => $sequencia];
        });

        if (!$conta) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Este aluno já possui uma conta.',
                ], 409);
            }

            return back()->with('erroContaAluno', 'Este aluno já possui uma conta.');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Conta criada com sucesso.',
                'codigo' => $conta['codigo'],
                'password' => $conta['password'],
            ], 201);
        }

        return redirect()->route('aluno.visualizarAluno', [
            $aluno->id,
            $request->input('anolectivo_id', 1),
        ]);
    }

    public function ApagarDados($id, $ano)
    {
        if (auth()->user()->can('Apagar-Aluno')) {
            echo $ano;

            $aluno = json_encode(DB::table('alunos')->where('id', $id)->get());
            $alunosAnolectivo = DB::table('aluno_classes')->where('aluno_id', $id)->where('anolectivo_id', $ano)->first();
            $alunosMensalidade = DB::table('mensalidadesview')->where('id', $id)->where('anolectivo_id', $ano)->first();
            //
            // DB::insert('insert into Reciclagem (id, data_key,data_meta) values (?,?,?)', [$id,"dados_pessoais", $aluno]);
            // DB::insert('insert into Reciclagem (id, data_key,data_meta) values (?,?,?)', [$id,"anolectivo", json_encode([$alunosAnolectivo,$alunosMensalidade])]);

            // DB::delete('delete mensalidades where aluno_classe_id = ?', [$alunosAnolectivo->id]);
            // DB::table('mensalidades')->where('aluno_classe_id',$alunosAnolectivo->id)->delete();
            // DB::delete('delete aluno_classes where aluno_id = ? and anolectivo_id= ?', [$id,$ano]);
            // DB::table('aluno_classes')->where('aluno_id',$id)->where('anolectivo_id',$ano)->delete();
            $this->observador($alunosAnolectivo->id, 'Aluno', 'deleted');
            mensalidade::where('aluno_classe_id', $alunosAnolectivo->id)->delete();
            alunoClasse::where('aluno_id', $id)->where('anolectivo_id', $ano)->delete();

            $classe_aluno = DB::table('aluno_classes')->where('aluno_id', $id)->get();
            if (isset($classe_aluno[0]->aluno_id)) {
                echo 'ainda tem mais dados';
            } else {
                Aluno::where('id', $id)->delete();
            }

            return redirect()->Route('aluno.mostrar');
        } else {
            $mensagem = 'nao possue a permissao de  Apagar Aluno';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }

    public function atualizacaoIndex($id = null, $dados = null, $ano = null, $metodo = null)
    {
        $alunoIds = DB::table('aluno_classes')
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('aluno_id')
            ->toArray();
        $anolectivo = anolectivo::with('modalidadeDivisao')->orderBy('id', 'desc')->get();
        $alunos = Aluno::whereIn('Id', $alunoIds)->get();
        $tabelavaloresano = DB::table('tabelavaloresano')->get();
        $mesesNomes = DB::table('meses')->pluck('Descricao', 'id');
        $modalidadesAnoLectivo = $anolectivo->mapWithKeys(function ($ano) {
            return [
                $ano->id => [
                    'modalidade' => (int) $ano->modalidade,
                    'divisoes' => $ano->modalidadeDivisao->map(function ($divisao) {
                        return [
                            'numero' => $divisao->divisao,
                            'inicio' => $divisao->Inicio,
                            'fim' => $divisao->Fim,
                        ];
                    })->values(),
                ],
            ];
        });

        return view('registoAcademico.Atualizar-matricula-index',
            compact('alunos', 'anolectivo', 'dados', 'id', 'ano', 'metodo', 'tabelavaloresano', 'mesesNomes', 'modalidadesAnoLectivo'));

    }

    public function mensagemAlerta($mensagem)
    {

        return view('Componetes.alerta-Falha', compact('mensagem'));
    }

    public function observador($aluno, $modelo, $tipoOperacao)
    {
        // $tipoOperacao="create";
        // $modelo="Aluno";
        $usuario = auth()->user()->id;
        observadorSys::updateOrCreate(['user_id' => $usuario, 'action' => $tipoOperacao, 'register' => $aluno,
            'model' => $modelo], ['user_id' => $usuario, 'action' => $tipoOperacao, 'register' => $aluno, 'model' => $modelo]);

    }

    public function restoryAlunoClasse($class_aluno_id)
    {
        $aluno = alunoClasse::onlyTrashed()
            ->where('id', $class_aluno_id);
        $aluno->restore();

        return redirect()->Route('aluno.mostrar');
    }

    public function pagamentovia($valorPagar, $numero)
    {

        $mpesa = new modelmpesapay;
        $result = $mpesa->tranferencia($valorPagar, '258'.$numero);

        if ($result[0]->output_ResponseCode == 'INS-0') {
            return collect(['referencia' => $result[2]->output_TransactionID, 'alerta' => '1'])->first();

        } else {

            return collect(['referencia' => $result[2], 'alerta' => '0'])->first();
        }

    }

    public function Relatorio_matriculas()
    {
 if (auth()->user()->can("RelatorioPagameto-MATRICULA EXTERNOS")
                                    || auth()->user()->can("RelatorioPagameto-MATRICULA INTERNOS")){
        $ano = DB::select('SELECT  * from anolectivos  order by(id) desc');
        $classe = DB::select('SELECT  * from classes');
        $tipopagamento = DB::table('tipos_pagamentos')->where('id', '<', 3)->get();
        $data = Carbon::now()->format('m/d/').'20'.Carbon::now()->format('y');
        $tipo = tipos_pagamentos::where('id', '<', 3)->get();

        return view('registoAcademico.relatoriospagamentos.relatoriospagamentos.relatorio-Matricula-index', compact('classe',
            'ano', 'data', 'tipo', 'tipopagamento'));
                                    }
                                  else {
            $mensagem = 'nao possue a permissao  ver Relatorio';

            return view('Componetes.alerta-Falha', compact('mensagem'));
        }

    }
public function pagamentos($ano, $classe, $data1, $data2, $tipo)
{
    $inicio = Carbon::parse($data1, 'Africa/Maputo')->startOfDay();
    $fim = Carbon::parse($data2, 'Africa/Maputo')->endOfDay();

    $classeArray = ($classe == 0)
        ? classe::pluck('id')->toArray()
        : classe::where('id', $classe)->pluck('id')->toArray();

    $dados = collect();

    $pagamentos = detalhestabelavalores::where('tipo', $tipo)
        ->where('anolectivo_id', $ano)
        ->with([
            'matriculas' => function ($q) use ($inicio, $fim, $classeArray) {
                $q->where('estado', 'activo')
                  ->whereIn('classe_id', $classeArray)
                  ->whereNull('deleted_at')
                  ->with(['metodopagamento'])
                  ->whereBetween('updated_at', [$inicio, $fim]);
            }
        ])
        ->first();

    $pagamentos?->matriculas->each(function ($e) use ($dados, $pagamentos) {
        $dados->push((object)[
            "aluno_classe_id" => $e->id,
            'nome' => $e->aluno->nome,
            'classe_id' => $e->classe_id,
            'classe' => $e->classe->Descricao,
            'anolectivo_id' => $e->anolectivo->id,
            'anolectivo' => $e->anolectivo->anolectivo,
            'tipo_pagamento_id' => $pagamentos->tipo,
            'tipo_pagamento_descricao' => $pagamentos->Descricao,
            'valorDescricao' => $pagamentos->valorDescricao,
            'data_pagamento' => $e->data_pagamento,
            'data_Inicio' => $e->data_inicio,
            'data_limite' => $e->data_Fim,
            'Ntalao' => $e->Ntalao,
            'estado' => $e->estado,
            'Multa' => $e->Multa,
            'mes_id' => $e->mes()->id,
            'mes' => $e->mes()->Descricao,
            'referencia' => $e->referencia,
            'deleted_at' => $e->deleted_at,
            'metodo_pagamento' => $e->metodopagamento?->id,
            'metodoPagDesc' => $e->metodopagamento?->Descricao,
        ]);
    });

    // AGRUPAMENTO CORRETO (Collection)
    $esperadoDetalhes = $dados->groupBy('data_pagamento')->map(function ($items) {
        return (object)[
            'data_pagamento' => $items->first()->data_pagamento,
            'Classessize' => $items->pluck('classe_id')->unique()->count(),
            'ClassesList' => $items->pluck('classe')->unique()->implode(', ')
        ];
    });

    $outrosPagamentos = $dados;

    return view('registoAcademico.relatoriospagamentos.pagamentos-Matricula', compact(
        'esperadoDetalhes',
        'outrosPagamentos',
        'ano',
        'inicio',
        'fim',
        'tipo'
    ));
}

    public function pagamentosprint($ano, $classe, $data1, $data2, $tipo)
    {

        $inicio = Carbon::parse($data1, 'Africa/Maputo')->startOfDay();
        $fim = Carbon::parse($data2, 'Africa/Maputo')->endOfDay();
        $classeArray = '';
        if ($classe == 0) {
            $classeArray = classe::all()->pluck('id')->toArray();

        } else {
            $classeArray = classe::where('id', $classe)->pluck('id')->toArray();

        }

        // dd($ano, $classe, $data1, $data2,$tipo);
        $data = Carbon::create($data1)->format('Y-m-d');

        $periodo = CarbonPeriod::create($data1, $data2);
        $classessizeS = 1;

        $inicio = Carbon::parse($data1, 'Africa/Maputo')->startOfDay();
        $fim = Carbon::parse($data2, 'Africa/Maputo')->endOfDay();
        $classeArray = '';
        if ($classe == 0) {
            $classeArray = classe::all()->pluck('id')->toArray();

        } else {
            $classeArray = classe::where('id', $classe)->pluck('id')->toArray();

        }

        $esperadoDetalhes = DB::table('relatoriograficoview')
            ->where('tipo_pagamento_id', $tipo)
            ->whereIn('classe_id', $classeArray)
            ->where('anolectivo_id', $ano)
            ->whereBetween('data_pagamento', [$inicio, $fim])
            ->select('data_pagamento',
                DB::raw('COUNT(DISTINCT classe_id) as Classessize'),
                DB::raw("GROUP_CONCAT(DISTINCT classe ORDER BY classe SEPARATOR ', ') as ClassesList")

            )->groupBy(['data_pagamento'])
            ->get();

        $dados = DB::table('relatoriograficoview')
            ->where('tipo_pagamento_id', $tipo)
            ->whereIn('classe_id', $classeArray)
            ->where('anolectivo_id', $ano)
            ->whereBetween('data_pagamento', [$inicio, $fim])->get();

        // $tipo=tipos_pagamentos::where("id",$tipo)->get();

        return view('registoAcademico.relatoriospagamentos.pagamentosPrint_Matricula',
            compact('esperadoDetalhes', 'periodo', 'tipo', 'ano', 'data1', 'data2'));

    }

    // baixarplanilhas

    public function planilhaCadastro($ano)
    {


      return Excel::download(
        new ModeloImportacaoPagamentos($ano),
        'Modelo_Importacao_Pagamentos.xlsx'
    );
        // return response()->download(storage_path().'/app/fileDanlowad/planilhapararegistaralunos.xlsx');
    }

    public function uplodefileCadastrofile(Request $request,$ano)
    {

        $dadosrelatorio = Excel::toCollection(new alunosImport($ano), $request->file('file'));




       $dados= $this->excelCollectImport($dadosrelatorio->first(),$ano);
    //    dd($dadosrelatorio);

  $anolectivo =anolectivo::where("id",$ano)->first();
                $tipos = DB::table("detalhestabelavaores")->where("anolectivo_id", $anolectivo->id)

                ->where("tipo",">",2)->pluck('Descricao')->unique() ->toArray();

                $metodos = DB::table("metodo_pagamento")->pluck('Descricao')->toArray();
                $classes = DB::table("classes")->pluck('Descricao')->toArray();
                $paises = DB::table("paises")->pluck('nome')->toArray();
                $provincias = DB::table("provincias")->pluck('nome')->toArray();
                $distritos = DB::table("distritos")->pluck('nome')->toArray();
                $religioes = DB::table("religiaes")->pluck('nome')->toArray();
                $doencas = DB::table("doencas")->pluck('nome')->toArray();
                $graus = DB::table("grauparentestos")->pluck('Descricao')->toArray();
                $profissoes = DB::table("profissaos")->pluck('Descricao')->toArray();
        // $dados = request()->cookie('minha_colecao_cookie');
          return view("registoAcademico.alunos-inscrito-upload",["cabecalho"=>$dados["cabecalho"],
          "dados"=>$dados["dados"],
          "classe"=>$classes,
          "metodos"=>$metodos,
          "religioes"=>$religioes,
          "distritos"=>$distritos,
          "provincias"=>$provincias,
          "paises"=>$paises,
          "tipo"=>$tipos,
          "doencas"=>$doencas,
          "profissoes"=>$profissoes,
          "graus"=>$graus,
          "ano"=>$ano

          ]
        );

        // dd($dados);
     return json_encode($dados);

    }

    public function selecionar_tabelaValores(Request $request, $classe, $ano, $tipo)
    {


    // dd($request->all());
    $validated = $request->validate([
        'parcelas' => ['sometimes', 'array'],
        'parcelas.*.tipo' => ['required_with:parcelas', 'integer'],
        'parcelas.*.mes' => ['required_with:parcelas', 'integer'],
    ]);

    $dadosanoQuery = DB::table('detalhestabelavaores')
        ->where('classe_id', $classe)
        ->where('anolectivo_id', $ano)
        ->where('tipo', '>', 2);

    if ($request->exists('parcelas')) {
        $parcelas = $validated['parcelas'] ?? [];

        if (empty($parcelas)) {
            $dadosanoQuery->whereIn('id', []);
        } else {
            $dadosanoQuery->where(function ($query) use ($parcelas) {
                foreach ($parcelas as $parcela) {
                    $query->orWhere(function ($query) use ($parcela) {
                        $query->where('tipo', $parcela['tipo'])
                            ->where('mes', $parcela['mes']);
                    });
                }
            });
        }
    } else {
        $pagamentos = is_array($request->pagamentos) ? $request->pagamentos : [];
        $dadosanoQuery->whereIn('tipo', $pagamentos);
    }

        $anos = anolectivo::find($ano);
        $dadosano = $dadosanoQuery->get();

        $tabela_valores = DB::table('detalhestabelavaores')
            ->where('classe_id', $classe)
            ->where('anolectivo_id', $ano)
            ->where('tipo', $tipo)
            ->first();

        // dd($request->all(),$dadosano);

        $diasdeatraso = 0;
        $multa = 0;
        $mensagem = 'Não foi configurado para este tipo de pagamento no ano '.($anos->anolectivo ?? '');

        // Só define a mensagem vazia e calcula multa se tabela_valores existir
        if (! empty($tabela_valores)) {
            $mensagem = '';
            // calcula dias de atraso e multa se a data limite passou
            if (Carbon::now()->gt(Carbon::create($tabela_valores->limite))) {
                $diasdeatraso = Carbon::now()->diffInDays(Carbon::create($tabela_valores->limite));
                $multa = ($tabela_valores->valorDescricao * ($tabela_valores->multa / 100));
            }
        }

        $metodosdepagamento = DB::table('metodo_pagamento')->get();

        //  dd( $metodosdepagamento);

        return view('registoAcademico.matriculas-pagar', [
            'dados' => $tabela_valores, // talvez usar tabela_valores aqui?
            'multa' => $multa,
            'diasdeatraso' => $diasdeatraso,
            'metodosdepagamento' => $metodosdepagamento,
            'tabela_valores' => $tabela_valores,
            'mensagem' => $mensagem,
            'dadosano' => $dadosano,
        ]);
    }



    public function mostrarPagamento($ano, $classe)
    {




$tabelavalores = DB::table('detalhes2')
    ->where('anolectivo_id', $ano)
    ->where('classe_id', $classe)
    ->where('tipo', '>', 2)
    ->get()
    ->groupBy('Descricao');
return view("registoAcademico.pagamento-lista",compact('tabelavalores'));

    }



public function registar_pagamentos(int $alunoId, array $pagamentos)
{
    return DB::transaction(function () use ($alunoId, $pagamentos) {

        /*
        |--------------------------------------------------------------------------
        | 1. LOCALIZAR MATRÍCULA
        |--------------------------------------------------------------------------
        */

        $aluno = alunoClasse::findOrFail($alunoId);

        /*
        |--------------------------------------------------------------------------
        | 2. EVITAR PAGAMENTOS DUPLICADOS
        |--------------------------------------------------------------------------
        */

        $pagamentosRegistados = [];

        foreach ($pagamentos as $item) {

            /*
            |--------------------------------------------------------------------------
            | 3. VALIDAR DADOS RECEBIDOS
            |--------------------------------------------------------------------------
            */

            if (
                !is_array($item) ||
                !isset($item['tipo'], $item['mes']) ||
                !is_numeric($item['tipo']) ||
                !is_numeric($item['mes'])
            ) {
                abort(422, 'A parcela selecionada é inválida.');
            }

            $tipoId = (int) $item['tipo'];
            $mesId = (int) $item['mes'];

            /*
            |--------------------------------------------------------------------------
            | 4. LOCALIZAR PARCELA NA TABELA DE VALORES
            |--------------------------------------------------------------------------
            */

            $tabelaValores = DB::table('detalhestabelavaores')
                ->where('id', $tipoId)
                ->where('mes', $mesId)
                ->where('tipo', '>', 2)
                ->where('classe_id', $aluno->classe_id)
                ->where('anolectivo_id', $aluno->anolectivo_id)
                ->first();

            if (!$tabelaValores) {

                abort(
                    422,
                    "A parcela ID {$tipoId}, mês {$mesId}, não está configurada para esta classe e ano lectivo."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 5. REGISTAR PAGAMENTO
            |--------------------------------------------------------------------------
            */

            $pagamento = outros_pagamentos::updateOrCreate(

                [
                    'aluno_classe_id' => $alunoId,
                    'mes_id' => $tabelaValores->mes,
                    'tipo_pagamento_id' => $tabelaValores->id,
                ],

                [
                    'data_inicio' => $tabelaValores->inicio,
                    'data_Fim' => $tabelaValores->limite,
                    'deleted_at' => null,
                ]
            );

            $pagamentosRegistados[] = $pagamento->id;
        }

        /*
        |--------------------------------------------------------------------------
        | 6. RETORNAR RESULTADO
        |--------------------------------------------------------------------------
        */

        return [
            'status' => true,
            'matricula_id' => $alunoId,
            'total' => count($pagamentosRegistados),
            'pagamentos' => $pagamentosRegistados,
            'mensagem' => 'Pagamentos registados com sucesso.'
        ];

    });
}

    // registar os pagamentos efetuados
    public function setpagamentos($aluno, $meses, $mesesMulta,
    $metodopagamento, $referencia,
    $talao)
    {



       $referenciaget = null;
       if ($aluno->estado == 'Pendente') {
           $referenciaget = DB::table('referenciasbancarias')
               ->where('aluno_classe_id', $aluno->id)
               ->where('tipo_Pagamento_id', $aluno->tipo_Pagamento_id)
               ->where('flag', 1)
               ->first();

            //    dd( $meses,  $referenciaget);
           if ($referenciaget) {
               $referencia = $referenciaget->referencia;
           }

    }
   
    
  
$dadosMulta = collect();

        if ($mesesMulta != null) {
            $dadosMulta = collect(array_map(fn ($v) => json_decode($v, true), $mesesMulta));
        }
        if ($meses != null) {

            foreach ($meses as $item) {
// dd($meses);

                $dado = json_decode($item);
                $tabelavalores = DB::table('detalhestabelavaores')
                    ->where('classe_id', $aluno->classe_id)
                    ->where('anolectivo_id', $aluno->anolectivo_id)
                    ->where('id', $dado->tipo)
                    ->where('mes', $dado->mes)
                    ->first();


                // dd($tabelavalores);
                $dadosM = $dadosMulta->where('tipo', $dado->tipo)->where('mes', $dado->mes)->first()['valor'] ?? 0;
                $multaActiva = $dadosM != 0 ? 1 : 0;
                $dadosmetodopagamento = DB::table('metodo_pagamento')
                    ->where('id', $metodopagamento)->first();
                $mesnome = meses::where('id', $dado->mes)->first();

                $mesedado = $multaActiva == 0 ? $mesnome : $mesnome->Descricao.' com Multa';
                
            
                if ($dadosmetodopagamento->tipo == 0) {
                    $saidadedado = outros_pagamentos::withoutTrashed()-> where('tipo_pagamento_id',
                        $dado->tipo)
                        ->where('aluno_classe_id', $aluno->id)
                        ->where('mes_id', $dado->mes)
                        ->update([
          'Ntalao' => $talao,
          'Estado' => 'Pago',
          'multaActiva' => $multaActiva,
          'Multa' => $dadosM,
          'metodo_pagamento_id' => $dadosmetodopagamento->id,
          'referencia' => $referencia,
          'usuario_Registou' => auth()->user()->id,
          'data_pagamento' => Carbon::now(),

      ]);
                } else {

               
                    $saidadedado = outros_pagamentos::where('tipo_pagamento_id',
                        $dado->tipo)
                        ->where('aluno_classe_id', $aluno->id)
                        ->where('mes_id', $dado->mes)
                        ->update([
                                           'Ntalao' => $talao,
                                           'multaActiva' => $multaActiva,
                                           'Multa' => $dadosM,
                                           'metodo_pagamento_id' => $dadosmetodopagamento->id,
                                           'referencia' => $referencia,
                                           'usuario_Registou' => auth()->user()->id,
                                           'data_pagamento' => Carbon::now(),

                                       ]);

                    $dadosmatricula=referenciasbancaria
                    ::where('aluno_classe_id', $aluno->id)
                    ->where('flag',1)
                    ->where('tipo_pagamento_id',$aluno->tipo_Pagamento_id)
                    ->first();;

                    ;
                    // dd( $dadosmatricula,$dado->tipo,$aluno);




                                       referenciasbancaria::updateOrCreate(
                                           [
                                               
                                               'aluno_classe_id' => $aluno->id,
                                               'tipo_pagamento_id' => $dado->tipo,
                                               'mes_id' => $dado->mes,
                                           ],
                                           [
                                               'referencia' => $dadosmatricula->referencia,
                                               'flag' =>1,
                                               
                                               
                                           ]
                                       );

                }

                $this->observador($aluno->id, $tabelavalores->Descricao, $mesedado);

            }

        }

    }

    public function guardaAvatar($dadosAlunos, $request)
    {

        //  dd($request->all(), $request->file('avatar-file'),($dadosAlunos));

        if (! $dadosAlunos) {
            return false;
        }

        $host = $request->getHost();
        $subdomain = explode('.', $host)[0];

        $pasta = $subdomain.'/fotoAluno';
        $disk = 'public';

        $nomeArquivo = null;

        try {
            /**
             * 1️⃣ FOTO VIA UPLOAD
             */
            if ($request->hasFile('avatar-file') && $request->file('avatar-file')->isValid()) {
                $ext = $request->file('avatar-file')->extension();
                $nomeArquivo = $dadosAlunos->id.'.'.$ext;

                $request->file('avatar-file')->storeAs($pasta, $nomeArquivo, $disk);
            }

            /**
             * 2️⃣ FOTO VIA CÂMERA (BASE64)
             */
            elseif ($request->filled('image') && ! $request->hasFile('image')) {
                $imagemBase64 = $request->input('image');
                $imagemBase64 = preg_replace('/^data:image\/\w+;base64,/', '', $imagemBase64);

                $imagemBase64 = base64_decode($imagemBase64);
                $nomeArquivo = $dadosAlunos->id.'.jpg';

// dd($imagemBase64);
                Storage::disk($disk)->put($pasta.'/'.$nomeArquivo, $imagemBase64);
            }

            /**
             * 3️⃣ FOTO VIA UPLOAD (CAMPO "image")
             */
            elseif ($request->hasFile('image') && $request->file('image')->isValid()) {
                $ext = $request->file('image')->extension();
                $nomeArquivo = $dadosAlunos->id.'.'.$ext;

                $request->file('image')->storeAs($pasta, $nomeArquivo, $disk);
            } else {
                return false;
            }

            // Atualiza no banco
            $dadosAlunos->update([
                'avatar' => $nomeArquivo,
            ]);

            return true;
        } catch (\Exception $e) {
            // Loga o erro para debug
            \Log::error('Erro ao guardar avatar: '.$e->getMessage());

            return false;
        }
    }
    public function fliacao($nome, $profisao, $sexo)
    {

        $profissao = new profissaoController;

        $propfisaoid = $profissao->store($profisao ?? 'por confimar');

        $encaregdo = encaregado::Create(
            ['nome' => $nome ?? 'por Confirmar',
                'profissao_id' => $propfisaoid->id,
                'sexo' => $sexo ?? 'por confimar',
            ]

        );

        return $encaregdo->id;
    }

    public function validarReferencia($referencia)
    {
        $referencias = collect(DB::select('SELECT referencia COLLATE utf8mb4_general_ci AS referencia FROM outros_pagamentos UNION SELECT referencia COLLATE utf8mb4_general_ci AS referencia FROM aluno_classes'));

        $resultado = '';
        $dados = $referencias->where('referencia', $referencia)->first();
        // dd($dados==null);
        if ($dados == null) {
            $resultado = 'valido';

            // dd($referencia);

        } else {

            // invalido
            $resultado = 'invalido';

        }

        return ['status' => $resultado];
    }



    public function talao($metodo, $ano)
{
    /*
    |--------------------------------------------------------------------------
    | METODO PAGAMENTO
    |--------------------------------------------------------------------------
    */

    $metodoPagamento = DB::table('metodo_pagamento')
        ->select('id', 'tipo')
        ->where('id', $metodo)
        ->first();

    $metodoPagamento = DB::table('metodo_pagamento')
        ->select('id', 'tipo')
        ->where('id', $metodo)
        ->first();

    // dd( $metodo, $ano,$metodoPagamento);
    $anoRe = Carbon::now()->format('y');

    /*
    |--------------------------------------------------------------------------
    | CASO 1
    |--------------------------------------------------------------------------
    */
    

    if ($metodoPagamento->tipo == 1) {

        $ultimoNtalao = alunoClasse::where('Estado', 'Pendente')
            ->whereNotNull('Ntalao')
            ->where('anolectivo_id', $ano)
            ->max('Ntalao');



    } else {

        /*
        |--------------------------------------------------------------------------
        | CASO 2
        |--------------------------------------------------------------------------
        */

        // dd($ano);

     $ntalao1 = outros_pagamentos::where('Estado', 'Pago')
    ->whereNotNull('Ntalao')
    ->whereHas('anolectivo', function($query) use($ano){
        $query->where('anolectivos.id', $ano);
    })
    ->max('Ntalao');


        $ntalao2 = alunoClasse::where('Estado', 'activo')
            ->whereNotNull('Ntalao')
            ->where('anolectivo_id', $ano)
            ->max('Ntalao');

        $ultimoNtalao = max($ntalao1 ?? 0, $ntalao2 ?? 0);
    }

    /*
    |--------------------------------------------------------------------------
    | EXTRAIR NUMERO
    |--------------------------------------------------------------------------
    */

    $sequencia = 0;

    if ($ultimoNtalao) {

        // remove os 2 primeiros dígitos do ano
        $sequencia = (int) substr($ultimoNtalao, 2);
    }

    /*
    |--------------------------------------------------------------------------
    | NOVO TALAO
    |--------------------------------------------------------------------------
    */

    $novoNumero = $sequencia + 1;

    // 260001
    $ntalao = $anoRe . str_pad($novoNumero, 4, '0', STR_PAD_LEFT);

    return $ntalao;
}



    // tranformarEcel e, collect

    public function excelCollectImport($collection,$ano){


     // Obtém tipos de pagamento únicos do ano lectivo
        $this->tipopagamento = DB::table("detalhestabelavaores")
            ->where("anolectivo_id", $ano)
            ->where("tipo", ">", 2)
            ->pluck('Descricao')
            ->unique()
            ->toArray();
         $dados = collect();

        // Começa a processar a partir da linha 8 (0-indexed)
        for ($x = 8; $x < $collection->count(); $x++) {
            $linha = $collection[$x];


            // --- 1. Verifica se a linha tem pelo menos 8 colunas ---
            if (!is_array($linha) && !($linha instanceof \ArrayAccess)) {
                continue; // ignora linhas inválidas
            }

            $colunasObrigatorias = array_slice($linha->toArray(), 0, 8);
            // dd($colunasObrigatorias);
            if (in_array(null, $colunasObrigatorias, true) || in_array('', $colunasObrigatorias, true)) {
                continue; // pula linhas incompletas
            }

            // --- 2. Sexo ---
            $sexoRaw = strtolower(trim($linha[2] ?? ''));
            $sexo = match($sexoRaw) {
                'masculino' => 'M',
                'feminino' => 'F',
                default => 'M',
            };

            // --- 3. Data de nascimento ---
            $dataNascimento = null;
            if (isset($linha[3]) && $linha[3] !== '') {
                try {
                    $dataNascimento = Date::excelToDateTimeObject($linha[3])->format('Y-m-d');
                } catch (\Exception $e) {
                    $dataNascimento = null;
                }
            }

            // --- 4. Tipo de pagamento ---
            $descricaoPagamento = trim($linha[5] ?? '');
            $tipopagamentoDB = DB::table("metodo_pagamento")
                ->where("Descricao", $descricaoPagamento)
                ->first();
            $tipopagamentoDesc = $tipopagamentoDB->Descricao ?? '';

            // --- 5. Colunas de pagamento ---
            $celunasPagamento = [];
            for ($i = self::COLUNAS_FIXAS; $i < self::COLUNAS_FIXAS + count($this->tipopagamento); $i++) {
                $celunasPagamento[$i] = $linha[$i] ?? null;
            }

            // --- 6. Monta linha final ---
            $linhaFinal = [
                ($x - 7),                   // posição
                trim($linha[1] ?? ''),      // nome aluno
                $sexo,                      // sexo
                $dataNascimento,            // data nascimento
                $linha[4] ?? '',            // classe
                $tipopagamentoDesc,         // tipo pagamento
                $linha[6] ?? '',            // multa matrícula
            ];

            // Adiciona colunas de pagamento
            $linhaFinal = array_merge($linhaFinal, $celunasPagamento);

            // Adiciona colunas extras restantes, se houver
            $restantes = array_slice($linha->toArray(), self::COLUNAS_FIXAS + count($this->tipopagamento));
            $linhaFinal = array_merge($linhaFinal, $restantes);

            // Adiciona linha processada à coleção final
            $dados->push($linhaFinal);
        }

        // Retorna dados processados e cabeçalho
        return [
            "dados" => $dados,
            "cabecalho" => $collection[7] ?? []
        ];


    }



public function MatriculaFila(Request $DADOSeXCEL)
{
    /*
    |--------------------------------------------------------------------------
    | 1. VALIDAR PERMISSÕES
    |--------------------------------------------------------------------------
    */

    if (!auth()->user() || !auth()->user()->can('Efetuar-matricula')) {
        abort(403, 'Não tem permissão para efectuar matrículas.');
    }

    /*
    |--------------------------------------------------------------------------
    | 2. VALIDAR FICHEIRO RECEBIDO
    |--------------------------------------------------------------------------
    */

    if (
        !$DADOSeXCEL->filled('ano') ||
        !is_array($DADOSeXCEL->cabecalho) ||
        !is_array($DADOSeXCEL->dados)
    ) {
        return response()->json([
            'status' => false,
            'mensagem' => 'Dados da folha Excel inválidos.'
        ], 422);
    }

    $ano = (int) $DADOSeXCEL->ano;

    $anoModel = anolectivo::find($ano);

    if (!$anoModel) {
        return response()->json([
            'status' => false,
            'mensagem' => 'Ano lectivo não encontrado.'
        ], 422);
    }

    $anolectivo = $anoModel->anolectivo;

    /*
    |--------------------------------------------------------------------------
    | 3. IDENTIFICAR TIPOS DE PAGAMENTO
    |--------------------------------------------------------------------------
    */

    $tipos = DB::table('detalhestabelavaores')
        ->where('anolectivo_id', $ano)
        ->where('tipo', '>', 2)
        ->pluck('Descricao')
        ->unique()
        ->values()
        ->toArray();

    $TIPOS_SIZE = count($tipos);

    $sizepagamentoFolha = count($DADOSeXCEL->cabecalho) - 28;

    if ($sizepagamentoFolha < 0 || $TIPOS_SIZE != $sizepagamentoFolha) {

        return response()->json([
            'status' => false,
            'mensagem' => "Incompatibilidade entre o ano lectivo e a folha Excel. " .
                "Ano seleccionado: {$anolectivo}. " .
                "Tipos de pagamento na folha: {$sizepagamentoFolha}. " .
                "Tipos de pagamento configurados: {$TIPOS_SIZE}."
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | 4. INICIALIZAR RESULTADOS
    |--------------------------------------------------------------------------
    */

    $sucessos = [];
    $erros = [];

    /*
    |--------------------------------------------------------------------------
    | 5. PROCESSAR ALUNOS
    |--------------------------------------------------------------------------
    */

    foreach ($DADOSeXCEL->dados as $indice => $linha) {

        $numeroLinha = $indice + 1;

        try {

            DB::transaction(function () use (
                $linha,
                $indice,
                $ano,
                $TIPOS_SIZE,
                &$sucessos
            ) {

                /*
                |--------------------------------------------------------------------------
                | 5.1 VALIDAR DADOS PRINCIPAIS
                |--------------------------------------------------------------------------
                */

                if (
                    !is_array($linha) ||
                    empty($linha[1]) ||
                    empty($linha[2]) ||
                    empty($linha[3]) ||
                    empty($linha[4]) ||
                    empty($linha[5])
                ) {
                    throw new \Exception(
                        'Nome, sexo, data de nascimento, classe ou método de pagamento em falta.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | 5.2 LOCALIZAR CLASSE
                |--------------------------------------------------------------------------
                */

                $classe = classe::where(
                    'Descricao',
                    trim($linha[4])
                )->first();

                if (!$classe) {
                    throw new \Exception(
                        'Classe não encontrada: ' . $linha[4]
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | 5.3 LOCALIZAR CONFIGURAÇÃO DA MATRÍCULA
                |--------------------------------------------------------------------------
                */

                $matriculaid = DB::table('detalhestabelavaores')
                    ->where('anolectivo_id', $ano)
                    ->where('classe_id', $classe->id)
                    ->where('tipo', 1)
                    ->first();

                if (!$matriculaid) {
                    throw new \Exception(
                        'Configuração da matrícula não encontrada para a classe ' .
                        $classe->Descricao
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | 5.4 LOCALIZAR MÉTODO DE PAGAMENTO
                |--------------------------------------------------------------------------
                */

                $metodoPagamento = DB::table('metodo_pagamento')
                    ->where('Descricao', trim($linha[5]))
                    ->first();

                if (!$metodoPagamento) {
                    throw new \Exception(
                        'Método de pagamento não encontrado: ' . $linha[5]
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | 5.5 GERAR TALÃO
                |--------------------------------------------------------------------------
                */

                // Gerar um número para cada matrícula.
                $talaoNumero = $this->talao(
                    $metodoPagamento->id,
                    $ano
                );

                /*
                |--------------------------------------------------------------------------
                | 5.6 CALCULAR MULTA
                |--------------------------------------------------------------------------
                */

                $multaActiva = ($linha[6] ?? '') === 'Sim';

                $multa = 0;

                if ($multaActiva) {

                    $multa = (
                        ($matriculaid->multa ?? 0) / 100
                    ) * ($matriculaid->valorDescricao ?? 0);

                }

                $Referenciadepagamento = null;

                /*
                |--------------------------------------------------------------------------
                | 5.7 DOENÇAS
                |--------------------------------------------------------------------------
                */

                $nomeDoenca = trim(
                    $linha[16 + $TIPOS_SIZE] ?? 'Sem doença'
                );

                if ($nomeDoenca === '') {
                    $nomeDoenca = 'Sem doença';
                }

                $doencaModel = Doenca::firstOrCreate([
                    'nome' => $nomeDoenca
                ]);

                $doencas = json_encode([
                    $doencaModel->id
                ]);

                /*
                |--------------------------------------------------------------------------
                | 5.8 ENDEREÇO
                |--------------------------------------------------------------------------
                */

                $edereco = Endereco::updateOrCreate(
                    [
                        'Endereco' => $linha[8 + $TIPOS_SIZE] ?? null,
                        'RuaAvenida' => $linha[9 + $TIPOS_SIZE] ?? null
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | 5.9 ENCARREGADO
                |--------------------------------------------------------------------------
                */

                $encarregado = $this->fliacao(
                    $linha[21 + $TIPOS_SIZE] ?? null,
                    $linha[24 + $TIPOS_SIZE] ?? null,
                    $linha[22 + $TIPOS_SIZE] ?? 'M'
                );

                /*
                |--------------------------------------------------------------------------
                | 5.10 CONTACTOS
                |--------------------------------------------------------------------------
                */

                $CONTACTOS = [
                    $linha[25 + $TIPOS_SIZE] ?? null,
                    $linha[26 + $TIPOS_SIZE] ?? null,
                    $linha[27 + $TIPOS_SIZE] ?? null
                ];

                foreach ($CONTACTOS as $contacto) {

                    if (!empty($contacto)) {

                        Contacto::updateOrCreate(
                            [
                                'Descricao' => $contacto
                            ],
                            [
                                'encaregado_id' => $encarregado
                            ]
                        );

                    }
                }

                /*
                |--------------------------------------------------------------------------
                | 5.11 LOCALIZAÇÃO
                |--------------------------------------------------------------------------
                */

                $pais = Pais::where(
                    'nome',
                    $linha[14 + $TIPOS_SIZE] ?? 'Por definir'
                )->first();

                $provincia = Provincia::updateOrCreate(
                    [
                        'nome' => $linha[13 + $TIPOS_SIZE] ?? 'Por definir'
                    ],
                    [
                        'pais_id' => $pais?->id
                    ]
                );

                $naturalidade = Distrito::updateOrCreate(
                    [
                        'nome' => $linha[12 + $TIPOS_SIZE] ?? 'Por definir'
                    ],
                    [
                        'provincia_id' => $provincia->id
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | 5.12 RELIGIÃO
                |--------------------------------------------------------------------------
                */

                $relig = trim(
                    $linha[7 + $TIPOS_SIZE] ?? 'Por definir'
                );

                if ($relig === '') {
                    $relig = 'Por definir';
                }

                $religiao = religiao::firstOrCreate([
                    'nome' => $relig
                ]);

                /*
                |--------------------------------------------------------------------------
                | 5.13 DATA DE NASCIMENTO
                |--------------------------------------------------------------------------
                */

                try {

                    $dataNascimento = \Carbon\Carbon::createFromFormat(
                        'd/m/Y',
                        trim($linha[3])
                    );

                    if (!$dataNascimento) {
                        throw new \Exception();
                    }

                } catch (\Throwable $e) {

                    try {
                        $dataNascimento = \Carbon\Carbon::parse(
                            $linha[3]
                        );
                    } catch (\Throwable $erro) {

                        throw new \Exception(
                            'Data de nascimento inválida: ' . $linha[3]
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | 5.14 PAI E MÃE
                |--------------------------------------------------------------------------
                */

                $pai = $this->fliacao(
                    $linha[17 + $TIPOS_SIZE] ?? null,
                    $linha[18 + $TIPOS_SIZE] ?? null,
                    'M'
                );

                $mae = $this->fliacao(
                    $linha[19 + $TIPOS_SIZE] ?? null,
                    $linha[20 + $TIPOS_SIZE] ?? null,
                    'F'
                );

                /*
                |--------------------------------------------------------------------------
                | 5.15 REGISTAR ALUNO
                |--------------------------------------------------------------------------
                */

                $aluno = Aluno::updateOrCreate(
                    [
                        'nome' => trim($linha[1]),
                        'dataNascimento' => $dataNascimento,
                        'sexo' => $linha[2]
                    ],
                    [
                        'pai_id' => $pai,
                        'mae_id' => $mae,

                        'doencaCronca' => $linha[15 + $TIPOS_SIZE] ?? 'nao',

                        'doenca_id' => $doencas,

                        'religiae_id' => $religiao->id,

                        'user_id' => auth()->id(),

                        'encaredado_id' => $encarregado,

                        'grauParentesto_id' =>
                            $linha[23 + $TIPOS_SIZE] ?? null,

                        'endereco_id' => $edereco->id,

                        'Quarterao' =>
                            $linha[10 + $TIPOS_SIZE] ?? null,

                        'Casa' =>
                            $linha[11 + $TIPOS_SIZE] ?? null,

                        'provincia_id' => $provincia->id,

                        'naturalidade_id' => $naturalidade->id,

                        'pais_id' => $pais?->id
                    ]
                );

                /*
                |--------------------------------------------------------------------------
                | 5.16 EFECTUAR MATRÍCULA
                |--------------------------------------------------------------------------
                */

                $matricula = $this->matricular(
                    $aluno->id,
                    $classe->id,
                    $ano,
                    $Referenciadepagamento,
                    $metodoPagamento,
                    $matriculaid->id,
                    $multa,
                    $talaoNumero
                );

                /*
                |--------------------------------------------------------------------------
                | 5.17 PAGAMENTOS DINÂMICOS
                |--------------------------------------------------------------------------
                */

                $tipoPagamento = [];

                for (
                    $x = 7;
                    $x < (7 + $TIPOS_SIZE);
                    $x++
                ) {

                    $descricaoTipo = $DADOSeXCEL->cabecalho[$x] ?? null;

                    $valor = trim((string) ($linha[$x] ?? ''));

                    if (
                        $valor === 'Sim' &&
                        !empty($descricaoTipo)
                    ) {

                        $parcelasTipo = DB::table(
                            'detalhestabelavaores'
                        )
                            ->where('Descricao', $descricaoTipo)
                            ->where('anolectivo_id', $ano)
                            ->where('classe_id', $classe->id)
                            ->where('tipo', '>', 2)
                            ->get();

                        foreach ($parcelasTipo as $parcelaId) {

                            $tipoPagamento[] = [
                                'tipo' => $parcelaId->id,
                                'mes' => $parcelaId->mes
                            ];

                        }
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | 5.18 REGISTAR PAGAMENTOS
                |--------------------------------------------------------------------------
                */

                if (!empty($tipoPagamento)) {

                    $this->registar_pagamentos(
                        $matricula->id,
                        $tipoPagamento
                    );

                }

                /*
                |--------------------------------------------------------------------------
                | 5.19 GUARDAR RESULTADO
                |--------------------------------------------------------------------------
                */

                $sucessos[] = [
                    'linha' => $indice + 1,
                    'aluno' => $aluno->nome,
                    'matricula_id' => $matricula->id,
                    'talao' => $talaoNumero,
                    'pagamentos' => count($tipoPagamento)
                ];

            });

        } catch (\Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | 6. REGISTAR ERROS SEM INTERROMPER A IMPORTAÇÃO
            |--------------------------------------------------------------------------
            */

            $erros[] = [
                'linha' => $numeroLinha,
                'aluno' => is_array($linha)
                    ? ($linha[1] ?? 'Não identificado')
                    : 'Não identificado',
                'erro' => $e->getMessage()
            ];

        }

    }

    /*
    |--------------------------------------------------------------------------
    | 7. DEVOLVER RESULTADO FINAL
    |--------------------------------------------------------------------------
    */

    return response()->json([

        'status' => count($erros) === 0,

        'mensagem' => count($erros) === 0
            ? 'Todos os alunos foram importados com sucesso.'
            : 'Importação concluída com algumas linhas que precisam de correcção.',

        'anolectivo' => $anolectivo,

        'total_processados' => count($DADOSeXCEL->dados),

        'total_sucesso' => count($sucessos),

        'total_erros' => count($erros),

        'sucessos' => $sucessos,

        'erros' => $erros

    ]);
}






    public  function gerarReferenciasBancarias($alunoclasse,$valor)
    {

   
        // Busca o tipo de pagamento padrão para a classe e ano letivo
        $tipopagamento = DB::table('detalhestabelavaores')
            ->where('id', $alunoclasse->tipo_Pagamento_id)
            ->where('classe_id', $alunoclasse->classe_id)
            ->where('anolectivo_id', $alunoclasse->anolectivo_id)
            ->first();
            

        // Se não encontrar o tipo de pagamento, não faz nada
        if (!$tipopagamento) {
            return;
        }

        // Correspondência
        $codigoBase = $alunoclasse->codigo_AC;

        // Busca métodos de pagamento válidos e os bancos associados
        $metodos = DB::table('metodo_pagamento')->where('tipo', '>', 0)->get();
        $bancos  = DB::table('bancos')
            ->whereIn('id', $metodos->pluck('tipo')->toArray())
            ->get();

        // Calcula o valor a pagar incluindo multa, se aplicável
        $multaactiva = $alunoclasse->multaActiva;
        $valorBase   = $tipopagamento->valorDescricao;
        // dd($valorBase,$valor);
        // $multa       = $alunoclasse->Multa;
        $valorApagar = $valor;;

        // Correspondência de meses
        $mes1 = Carbon::parse($tipopagamento->limite)->format('m');
        $mes2 = DB::table('corespondeciameses')
            ->where('id', $mes1)
            ->first()?->ccorespondente_ID;

        foreach ($bancos as $banco) {
            $entidade = $banco->Entidade;
            $descricaoBanco = strtoupper(trim($banco->Descricao ?? $banco->descricao ?? ''));
//  dd($alunoclasse,$valor,$tipopagamento,$banco);
            // Formata os meses com dois dígitos
            $mes1Fmt = str_pad($mes1, 2, '0', STR_PAD_LEFT);
            $mes2Fmt = str_pad($mes2, 2, '0', STR_PAD_LEFT);

            $codigoBase1 = $tipopagamento->tipo . $codigoBase;

            $referencias = collect();
          

       
        $valor=$this->converterValor($valor);

            if ($descricaoBanco === 'BIM') {
                $referencia  = ReferenciaBIMHelper::gerarReferencia(
                    $entidade, $tipopagamento->tipo . $codigoBase, $mes2Fmt, $valor
                );
                $referencia2 = ReferenciaBIMHelper::gerarReferencia(
                    $entidade, $tipopagamento->tipo . $codigoBase, $mes2Fmt, $valor
                );

                $referencias->push(["refe" => $referencia,  "multa" =>0,"mes"=>$tipopagamento->mes]);
                $referencias->push(["refe" => $referencia2, "multa" => 1,"mes"=>$tipopagamento->mes]);

                static::salvarReferencias($alunoclasse, $banco, $tipopagamento, $referencias);

            } elseif ($descricaoBanco === 'BCI') {
                $referencia  = ReferenciaBCIHelper::gerarReferencia(
                    $entidade, $codigoBase1, $mes2Fmt, $valor
                );
                $referencia2 = ReferenciaBCIHelper::gerarReferencia(
                    $entidade, $codigoBase1, $mes2Fmt, $valor
                );

                $referencias->push(["refe" => $referencia,  "multa" =>0,"mes"=>$tipopagamento->mes]);
                $referencias->push(["refe" => $referencia2, "multa" => 1,"mes"=>$tipopagamento->mes]);

                static::salvarReferencias($alunoclasse, $banco, $tipopagamento, $referencias);
            }
        }
    }


    /**
     * Boot do Model - associa o evento saved.
     */
   
function converterValor($valor) {
    // Remove espaços
    $valor = trim($valor);
    
    // Se tiver vírgula, assume formato brasileiro (1.234,56)
    if (strpos($valor, ',') !== false) {
        // Remove pontos de milhar e troca vírgula por ponto
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);
    }
    
    // Converte para float
    $valor = (float) $valor;
    
    // Se não tiver casas decimais, retorna como int
    if ($valor == (int) $valor) {
        return (int) $valor;
    }
    
    return $valor;
}


     protected static function salvarReferencias($alunoclasse, $banco, $tipopagamento, $referencias)
    {

   
        foreach ($referencias as $referenciaItem) {


            referenciasbancaria::
            
            updateOrCreate(
                [
                    "tipo_pagamento_id" => $alunoclasse->tipo_Pagamento_id,
                
                    "aluno_classe_id"   => $alunoclasse->id,
                    "mes_id"            => $referenciaItem["mes"],
                      "Multa"    => $referenciaItem["multa"],
                ],
                [ "referencia"        => $referenciaItem["refe"],
                    "banco_id" => $banco->id,
                  
                    "flag"=>1
                ]
            );
        }
    }

    public function alterarCasse(){

    $classes=classe::all();
    $anolectivos=anolectivo::all();
    return view("registoAcademico.alterarClasse",compact('classes', 'anolectivos'));

    }

}
