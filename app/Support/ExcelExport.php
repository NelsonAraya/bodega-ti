<?php

namespace App\Support;

use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generador de planillas Excel (Paso 9) con un formato común:
 * encabezado institucional, título, filtros aplicados, tabla con formato por columna y totales.
 *
 * Uso:
 *   (new ExcelExport)
 *       ->hoja('Kardex', 'Kardex de producto', ['Producto: Resma carta'], [
 *           ['Fecha', 'fecha'], ['Tipo', 'texto'], ['Cantidad', 'entero'], ['Valor', 'pesos'],
 *       ], $filas, totales: [3 => 120])
 *       ->descargar('kardex.xlsx');
 *
 * Tipos de columna: texto, entero, decimal, pesos, porcentaje (0..100), fecha, fecha_hora.
 */
class ExcelExport
{
    private const COLOR_ENCABEZADO = '1E3A8A'; // mismo azul de las actas PDF

    private const FORMATOS = [
        'entero' => '#,##0',
        'decimal' => '#,##0.0',
        'pesos' => '"$" #,##0',
        'porcentaje' => '0.0"%"',
        'fecha' => 'dd-mm-yyyy',
        'fecha_hora' => 'dd-mm-yyyy hh:mm',
    ];

    private Spreadsheet $libro;

    private bool $primera = true;

    public function __construct()
    {
        $this->libro = new Spreadsheet;
        $this->libro->getProperties()
            ->setCreator(config('bodega.sigla').' · '.config('bodega.unidad', 'Bodega TI'))
            ->setCompany(config('bodega.institucion', ''));
        $this->libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);
    }

    /**
     * Agrega una hoja con una tabla.
     *
     * @param  string  $nombre  nombre de la pestaña (máx. 31 caracteres)
     * @param  string  $titulo  título visible en la hoja
     * @param  array<int,string>  $info  líneas bajo el título (período, filtros, etc.)
     * @param  array<int,array{0:string,1:string}>  $columnas  [encabezado, tipo]
     * @param  iterable<array<int,mixed>>  $filas  valores en el mismo orden que las columnas
     * @param  array<int,mixed>|null  $totales  índice de columna => valor; el resto queda vacío
     */
    public function hoja(string $nombre, string $titulo, array $info, array $columnas, iterable $filas, ?array $totales = null): static
    {
        $hoja = $this->primera ? $this->libro->getActiveSheet() : $this->libro->createSheet();
        $this->primera = false;
        $hoja->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $nombre), 0, 31));

        $ultimaCol = Coordinate::stringFromColumnIndex(max(1, count($columnas)));

        // Encabezado institucional
        $hoja->setCellValue('A1', config('bodega.institucion').' · '.config('bodega.unidad'));
        $hoja->getStyle('A1')->getFont()->setBold(true)->getColor()->setRGB(self::COLOR_ENCABEZADO);
        $hoja->setCellValue('A2', $titulo);
        $hoja->getStyle('A2')->getFont()->setBold(true)->setSize(14);

        $fila = 3;
        foreach (array_merge($info, ['Generado el '.now()->format('d-m-Y H:i')]) as $linea) {
            $hoja->setCellValue("A{$fila}", $linea);
            $hoja->getStyle("A{$fila}")->getFont()->getColor()->setRGB('4B5563');
            $fila++;
        }
        $fila++;

        // Encabezados de la tabla (los anchos se calculan solo con la tabla, no con el título)
        $filaEncabezado = $fila;
        $anchos = [];
        foreach ($columnas as $i => [$texto, $tipo]) {
            $hoja->setCellValue([$i + 1, $fila], $texto);
            $anchos[$i] = mb_strlen($texto);
        }
        $hoja->getStyle("A{$fila}:{$ultimaCol}{$fila}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::COLOR_ENCABEZADO]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Datos
        foreach ($filas as $valores) {
            $fila++;
            foreach (array_values($valores) as $i => $valor) {
                $this->escribir($hoja, $i + 1, $fila, $valor, $columnas[$i][1] ?? 'texto');
                $anchos[$i] = max($anchos[$i] ?? 0, $this->largo($valor, $columnas[$i][1] ?? 'texto'));
            }
        }
        $ultimaFilaDatos = $fila;

        if ($ultimaFilaDatos === $filaEncabezado) {
            $fila++;
            $hoja->setCellValue("A{$fila}", 'Sin registros para los filtros aplicados.');
            $hoja->getStyle("A{$fila}")->getFont()->setItalic(true);
        } else {
            $hoja->setAutoFilter("A{$filaEncabezado}:{$ultimaCol}{$ultimaFilaDatos}");
        }

        // Totales
        if ($totales) {
            $fila++;
            $hoja->setCellValue("A{$fila}", 'TOTAL');
            foreach ($totales as $i => $valor) {
                $this->escribir($hoja, $i + 1, $fila, $valor, $columnas[$i][1] ?? 'texto');
            }
            $hoja->getStyle("A{$fila}:{$ultimaCol}{$fila}")->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::COLOR_ENCABEZADO]]],
            ]);
        }

        // Formato por columna y anchos
        foreach ($columnas as $i => [$texto, $tipo]) {
            $letra = Coordinate::stringFromColumnIndex($i + 1);
            if (isset(self::FORMATOS[$tipo])) {
                $hoja->getStyle("{$letra}".($filaEncabezado + 1).":{$letra}{$fila}")
                    ->getNumberFormat()->setFormatCode(self::FORMATOS[$tipo]);
            }
            if (in_array($tipo, ['entero', 'decimal', 'pesos', 'porcentaje'])) {
                $hoja->getStyle("{$letra}{$filaEncabezado}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
            $hoja->getColumnDimension($letra)->setWidth(min(60, max(8, ($anchos[$i] ?? 8) + 2)));
        }

        $hoja->freezePane('A'.($filaEncabezado + 1));
        $hoja->getPageSetup()->setFitToWidth(1)->setFitToHeight(0)
            ->setOrientation(count($columnas) > 6 ? 'landscape' : 'portrait');
        $hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($filaEncabezado, $filaEncabezado);

        return $this;
    }

    private function escribir(Worksheet $hoja, int $col, int $fila, mixed $valor, string $tipo): void
    {
        if ($valor === null || $valor === '') {
            return;
        }

        if ($valor instanceof DateTimeInterface) {
            $hoja->setCellValue([$col, $fila], FechaExcel::PHPToExcel($valor));

            return;
        }

        if (in_array($tipo, ['entero', 'decimal', 'pesos', 'porcentaje']) && is_numeric($valor)) {
            $hoja->setCellValue([$col, $fila], $tipo === 'entero' ? (int) $valor : (float) $valor);

            return;
        }

        // Texto explícito: evita que folios o RUT se interpreten como número o fórmula
        $hoja->setCellValueExplicit([$col, $fila], (string) $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }

    /** Largo aproximado del valor tal como se verá, para el ancho de columna. */
    private function largo(mixed $valor, string $tipo): int
    {
        return match (true) {
            $valor === null => 0,
            $valor instanceof DateTimeInterface => $tipo === 'fecha' ? 10 : 16,
            is_numeric($valor) && $tipo !== 'texto' => mb_strlen(number_format((float) $valor, $tipo === 'decimal' || $tipo === 'porcentaje' ? 1 : 0)) + ($tipo === 'pesos' ? 2 : 0),
            default => mb_strlen((string) $valor),
        };
    }

    /** Respuesta de descarga del archivo .xlsx */
    public function descargar(string $archivo): StreamedResponse
    {
        $this->libro->setActiveSheetIndex(0);
        $escritor = new Xlsx($this->libro);

        return new StreamedResponse(function () use ($escritor) {
            $escritor->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$archivo.'"',
            'Cache-Control' => 'max-age=0, no-cache, no-store',
        ]);
    }

    /** Texto del período para el encabezado de la planilla. */
    public static function periodo(?string $desde, ?string $hasta): string
    {
        $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d-m-Y');

        return match (true) {
            $desde && $hasta => "Período: {$f($desde)} al {$f($hasta)}",
            (bool) $desde => "Período: desde el {$f($desde)}",
            (bool) $hasta => "Período: hasta el {$f($hasta)}",
            default => 'Período: todo el historial',
        };
    }

    /** Nombre de archivo seguro: "Kardex Resma carta" → Kardex-Resma-carta-2026-11-27.xlsx */
    public static function nombreArchivo(string $base): string
    {
        return \Illuminate\Support\Str::slug($base, '-', 'es').'-'.now()->format('Y-m-d').'.xlsx';
    }
}
