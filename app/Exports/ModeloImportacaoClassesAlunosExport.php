<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ModeloImportacaoClassesAlunosExport implements FromCollection, WithHeadings, WithCustomStartCell, WithEvents
{
    public function __construct(
        private string $classeOrigem,
        private string $anoLectivo,
        private Collection $alunos,
        private array $classes,
        private array $turmas
    ) {
    }

    public function collection()
    {
        return $this->alunos;
    }

    public function headings(): array
    {
        return ['ID Matrícula', 'Nome', 'Turma', 'Classe'];
    }

    public function startCell(): string
    {
        return 'A8';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(9, $sheet->getHighestRow());

                $sheet->mergeCells('A2:D2');
                $sheet->mergeCells('A3:D3');
                $sheet->mergeCells('A4:D4');
                $sheet->mergeCells('A5:D5');
                $sheet->setCellValue('A2', 'MODELO DE ALTERAÇÃO DE CLASSE E TURMA DOS ALUNOS');
                $sheet->setCellValue('A3', 'Classe de origem: ' . $this->classeOrigem);
                $sheet->setCellValue('A4', 'Ano lectivo: ' . $this->anoLectivo);
                $sheet->setCellValue('A5', 'Seleccione a nova turma e classe. Deixe Turma vazia para atribuir Sem turma; os dados de identificação estão protegidos.');

                $sheet->getStyle('A2:D2')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E78']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle('A3:D4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FF1F2937']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFEAF1F8']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle('A5:D5')->applyFromArray([
                    'font' => ['italic' => true, 'color' => ['argb' => 'FF7F6000']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFF2CC']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getStyle('A8:D8')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF2F75B5']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle("A8:D{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFD9E2F3'],
                        ],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);

                foreach (['A' => 16, 'B' => 38, 'C' => 26, 'D' => 26] as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getRowDimension(2)->setRowHeight(32);
                $sheet->getRowDimension(5)->setRowHeight(30);
                $sheet->getRowDimension(8)->setRowHeight(24);
                $sheet->freezePane('A9');
                $sheet->setAutoFilter("A8:D{$lastRow}");
                $sheet->setShowGridlines(false);
                $sheet->getStyle("A9:B{$lastRow}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_PROTECTED);
                $sheet->getStyle("C9:D{$lastRow}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_UNPROTECTED);

                if ($this->classes || $this->turmas) {
                    $spreadsheet = $event->sheet->getParent();
                    if ($this->classes) {
                        $listaClasses = new Worksheet($spreadsheet, 'Classes');
                        $spreadsheet->addSheet($listaClasses);
                        $listaClasses->setCellValue('A1', 'Classes disponíveis');

                        foreach ($this->classes as $index => $classe) {
                            $listaClasses->setCellValue('A' . ($index + 2), $classe);
                        }

                        $listaClasses->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
                        $ultimaLinhaLista = count($this->classes) + 1;

                        for ($row = 9; $row <= $lastRow; $row++) {
                            $validation = $sheet->getCell("D{$row}")->getDataValidation();
                            $validation->setType(DataValidation::TYPE_LIST)
                                ->setErrorStyle(DataValidation::STYLE_STOP)
                                ->setAllowBlank(false)
                                ->setShowErrorMessage(true)
                                ->setErrorTitle('Classe inválida')
                                ->setError('Selecione uma classe da lista.')
                                ->setFormula1("=Classes!\$A\$2:\$A\${$ultimaLinhaLista}");
                        }
                    }

                    if ($this->turmas) {
                        $listaTurmas = new Worksheet($spreadsheet, 'Turmas');
                        $spreadsheet->addSheet($listaTurmas);
                        $listaTurmas->setCellValue('A1', 'Turmas disponíveis');

                        foreach ($this->turmas as $index => $turma) {
                            $listaTurmas->setCellValue('A' . ($index + 2), $turma);
                        }

                        $listaTurmas->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
                        $ultimaLinhaLista = count($this->turmas) + 1;

                        for ($row = 9; $row <= $lastRow; $row++) {
                            $validation = $sheet->getCell("C{$row}")->getDataValidation();
                            $validation->setType(DataValidation::TYPE_LIST)
                                ->setErrorStyle(DataValidation::STYLE_STOP)
                                ->setAllowBlank(true)
                                ->setShowErrorMessage(true)
                                ->setErrorTitle('Turma inválida')
                                ->setError('Selecione uma turma da lista ou deixe a célula vazia.')
                                ->setFormula1("=Turmas!\$A\$2:\$A\${$ultimaLinhaLista}");
                        }
                    }
                }

                $sheet->getProtection()->setSheet(true);
            },
        ];
    }
}
