<?php

namespace App\Jobs;

use App\Models\Admin\tranferencias_disistencias;
use App\Models\banco;
use App\Models\registoAcademico\alunoClasse;
use App\Models\registoAcademico\outros_pagamentos;
use App\Models\User;
use App\Notifications\CadastroProcessadoNotification;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessarCadastroFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $filePath;
    protected string $originalFileName;
    protected string $tenantDatabase;
    protected int $userId;
    protected string $uploadedAt;

    public int $tries = 3;
    public int $backoff = 10;

    public function __construct(
        string $filePath,
        string $originalFileName,
        string $tenantDatabase,
        int $userId,
        string $uploadedAt
    ) {
        $this->filePath = $filePath;
        $this->originalFileName = $originalFileName;
        $this->tenantDatabase = $tenantDatabase;
        $this->userId = $userId;
        $this->uploadedAt = $uploadedAt;
    }

    public function handle(): void
    {
        $this->ativarTenant();

        $fullPath = Storage::disk('local')->path($this->filePath);

        if (!is_file($fullPath) || !is_readable($fullPath)) {
            throw new \RuntimeException("Ficheiro não encontrado/ilegível: {$this->filePath}");
        }

        $linhas = file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($linhas === false) {
            throw new \RuntimeException("Não foi possível ler o ficheiro: {$this->filePath}");
        }

        $dados = $this->fileCollect($linhas);
        if ($dados === []) {
            throw new \RuntimeException("Ficheiro sem registos válidos: {$this->originalFileName}");
        }

        $elementos = collect($dados)->groupBy('codigo_ac');

        $registos = array_map(fn (array $item): array => [
            'referencias' => $item['referencia'],
            'nome_documento' => $item['Nomeficheiro'],
        ], $dados);

        $dataCarregamento = Carbon::parse($this->uploadedAt)->format('d/m/Y H:i');
        $totalReferencias = count($registos);
        $processados = 0;
        $ultimosTalaoPorMetodo = [];

        DB::connection('tenant')->transaction(function () use ($registos, $elementos, &$processados, &$ultimosTalaoPorMetodo): void {
            if ($registos !== []) {
                DB::connection('tenant')
                    ->table('referencias_caregadas')
                    ->insert($registos);
            }

            foreach ($elementos as $codigoAc => $grupo) {
                $referencias = $grupo->pluck('referencia')->unique()->values()->all();
                $entidades = $grupo->pluck('Entidade')->unique()->filter()->values()->all();

                if ($referencias === [] || $entidades === []) {
                    continue;
                }

                $registosDb = DB::connection('tenant')
                    ->table('referenciasbancariasview')
                    ->where('codigo_AC', $codigoAc)
                    ->whereIn('Entidade', $entidades)
                    ->whereIn('referencia', $referencias)
                    ->get();

                if ($registosDb->isEmpty()) {
                    continue;
                }

                $dataPorReferencia = $grupo->keyBy('referencia')->map(fn ($item) => $item['datadeposito']);

                foreach ($registosDb as $ref) {
                    $this->processarReferencia($ref, $dataPorReferencia, $ultimosTalaoPorMetodo, $processados);
                }
            }
        });

        $this->notificarSucesso($dataCarregamento, $totalReferencias, $processados);
    }

    private function processarReferencia(
        object $ref,
        Collection $dataPorReferencia,
        array &$ultimosTalaoPorMetodo,
        int &$processados
    ): void {
        $multaflag = (int) ($ref->multaflag ?? 0);
        $multa = $multaflag === 1
            ? (float) ($ref->valorDescricao ?? 0) * ((float) ($ref->multa ?? 0) / 100)
            : 0.0;

        $banco = banco::where('Entidade', $ref->Entidade)->first();
        if (!$banco) {
            Log::warning('Banco não encontrado', ['entidade' => $ref->Entidade]);
            return;
        }

        $metodo = DB::connection('tenant')
            ->table('metodo_pagamento')
            ->where('tipo', $banco->id)
            ->first();

        if (!$metodo) {
            Log::warning('Método de pagamento não encontrado', ['banco_id' => $banco->id]);
            return;
        }

        $dataRef = $dataPorReferencia->get($ref->referencia);
        if ($dataRef === null) {
            Log::warning('Data de depósito não encontrada para referência', ['referencia' => $ref->referencia]);
            return;
        }

        $talaoNumero = $this->proximoTalao($metodo->id, $ref->anolectivo_id ?? null, $ultimosTalaoPorMetodo);
        if ($talaoNumero === null) {
            Log::warning('Não foi possível gerar o talão para o pagamento', ['metodo_id' => $metodo->id]);
            return;
        }

        if ((int) ($ref->tipo ?? 0) > 2) {
            outros_pagamentos::onlyTrashed()
                ->where('aluno_classe_id', $ref->id)
                // ->where('mes_id', $ref->mes_id)
                ->where('tipo_pagamento_id', $ref->tipo_pagamento_id)
                ->restore();

            outros_pagamentos::where('aluno_classe_id', $ref->id)
                ->where('mes_id', $ref->mes_id)
                ->where('tipo_pagamento_id', $ref->tipo_pagamento_id)
                ->update([
                    'Estado' => 'Pago',
                    'metodo_pagamento_id' => $metodo->id,
                    'usuario_Atualizou' => $this->userId,
                    'usuario_registou' => $this->userId,
                    'data_pagamento' => $dataRef,
                    'referencia' => $ref->referencia,
                    'multaActiva' => $multaflag,
                    'Multa' => $multa,
                    'Ntalao' => $talaoNumero,
                ]);
        } else {
            tranferencias_disistencias::where('aluno_classe_id', $ref->id)->forceDelete();

            alunoClasse::where('id', $ref->id)->update([
                'estado' => 'activo',
                'referencia' => $ref->referencia,
                'codigo_AC' => $ref->codigo_AC,
                'Multa' => $multa,
                'data_matricula' => $dataRef,
                'Ntalao' => $talaoNumero,
                'usuario_registou' => $this->userId,
                'metodo_pagamento' => $metodo->id,
            ]);
        }

        $processados++;
    }

    private function proximoTalao(int $metodoId, ?int $ano, array &$ultimosTalaoPorMetodo): ?string
    {
        $metodoPagamento = DB::connection('tenant')
            ->table('metodo_pagamento')
            ->select('id', 'tipo')
            ->where('id', $metodoId)
            ->first();

        if (!$metodoPagamento) {
            return null;
        }

        $key = $metodoId . ':' . ($ano ?? 'all');
        $ultimo = $ultimosTalaoPorMetodo[$key] ?? $this->obterUltimoTalao($metodoId, $ano);
        $proximo = ($ultimo === null ? 0 : (int) $ultimo) + 1;
        $ultimosTalaoPorMetodo[$key] = $proximo;

        if ((int) $metodoPagamento->tipo > 0) {
            $anoAtual = Carbon::now()->format('y');
            return $anoAtual . str_pad((string) $proximo, 4, '0', STR_PAD_LEFT);
        }

        return str_pad((string) $proximo, 5, '0', STR_PAD_LEFT);
    }

    private function obterUltimoTalao(int $metodoId, ?int $ano): ?int
    {
        $ultimoAluno = alunoClasse::where('estado', 'activo')
            ->whereNotNull('Ntalao')
            ->when($ano !== null, fn ($query) => $query->where('anolectivo_id', $ano))
            ->orderByRaw('CAST(Ntalao AS UNSIGNED) DESC')
            ->value('Ntalao');

        $ultimoOutro = DB::connection('tenant')
            ->table('outros_pagamentosview')
            ->where('Estado', 'Pago')
            ->whereNotNull('Ntalao')
            ->when($ano !== null, fn ($query) => $query->where('anolectivo_id', $ano))
            ->orderByRaw('CAST(Ntalao AS UNSIGNED) DESC')
            ->value('Ntalao');

        $valor = max((int) ($ultimoAluno ?? 0), (int) ($ultimoOutro ?? 0));

        return $valor > 0 ? $valor : null;
    }

    private function notificarSucesso(string $dataCarregamento, int $totalReferencias, int $processados): void
    {
        $user = (new User())->setConnection('tenant')->findOrFail($this->userId);

        $user->notify(new CadastroProcessadoNotification(
            true,
            "Ficheiro: {$this->originalFileName} | Data do carregamento: {$dataCarregamento} | Referências processadas: {$processados}.",
            [
                'ficheiro' => $this->originalFileName,
                'data_carregamento' => $dataCarregamento,
                'referencias_processadas' => $processados,
                'total_linhas' => $totalReferencias,
            ]
        ));
    }

    private function ativarTenant(): void
    {
        config(['database.connections.tenant.database' => $this->tenantDatabase]);
        DB::purge('tenant');
        DB::reconnect('tenant');
        DB::setDefaultConnection('tenant');
    }

    public function failed(\Throwable $e): void
    {
        Log::error('ProcessarCadastroFile falhou', [
            'userId' => $this->userId,
            'file' => $this->originalFileName,
            'tenantDatabase' => $this->tenantDatabase,
            'erro' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);
    }

    protected function fileCollect(array $linhas): array
    {
        if (empty($linhas)) {
            return [];
        }

        $entidade = trim(substr($linhas[0], 1, 5));

        $dataDocumentoRaw = trim(substr($linhas[0], 6, 8));
        try {
            $dataDocumento = Carbon::createFromFormat('!dmY', $dataDocumentoRaw)->format('Y-m-d');
        } catch (\Throwable $e) {
            throw new \RuntimeException("Data do documento inválida: {$dataDocumentoRaw}");
        }

        $totalLinhas = count($linhas);
        $dados = [];

        foreach ($linhas as $key => $linhaItem) {
            if ($key === 0 || $key >= ($totalLinhas - 1)) {
                continue;
            }

            if (trim($linhaItem) === '' || strlen($linhaItem) < 52) {
                continue;
            }

            $referencia = trim(substr($linhaItem, 1, 11));
            $codigoAluno = trim(substr($linhaItem, 2, 6));
            $dataRaw = trim(substr($linhaItem, 44, 8));

            try {
                $dataDeposito = Carbon::createFromFormat('!dmY', $dataRaw)->format('Y-m-d');
            } catch (\Throwable $e) {
                continue;
            }

            $dados[] = [
                'Entidade' => $entidade,
                'referencia' => $referencia,
                'datadeposito' => $dataDeposito,
                'datadoDocumeto' => $dataDocumento,
                'codigo_ac' => $codigoAluno,
                'Nomeficheiro' => $this->originalFileName,
            ];
        }

        return $dados;
    }
}