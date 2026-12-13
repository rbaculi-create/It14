<?php

namespace App\Http\Controllers;

use App\Services\BiometricAttendanceImporter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class BiometricAttendanceController extends Controller
{
    public function import(Request $request, BiometricAttendanceImporter $importer)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Upload a CSV or Excel .xlsx file.',
            ]);
        }
        if ($extension === 'xlsx') {
            $this->ensureExcelSupport();
        }

        $counts = $importer->import($file);

        return redirect()->route('attendance.index')->with(
            'success',
            "Biometric import complete: {$counts['imported']} new records and {$counts['updated']} updated records."
        );
    }

    public function template(Request $request)
    {
        $validated = $request->validate([
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);
        $format = $validated['format'] ?? 'csv';
        if ($format === 'xlsx') {
            $this->ensureExcelSupport();
        }

        return response()->streamDownload(function () use ($format) {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->fromArray([['employee_number', 'date', 'time_in', 'time_out']], null, 'A1');
            $sheet->getStyle('A1:D1')->getFont()->setBold(true);
            $sheet->getColumnDimension('A')->setWidth(22);
            $sheet->getColumnDimension('B')->setWidth(14);
            $sheet->getColumnDimension('C')->setWidth(14);
            $sheet->getColumnDimension('D')->setWidth(14);

            if ($format === 'xlsx') {
                (new Xlsx($spreadsheet))->save('php://output');
            } else {
                $writer = new Csv($spreadsheet);
                $writer->setDelimiter(',');
                $writer->setEnclosure('"');
                $writer->setUseBOM(true);
                $writer->save('php://output');
            }

            $spreadsheet->disconnectWorksheets();
        }, "biometric-attendance-template.{$format}", [
            'Content-Type' => $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ]);
    }

    private function ensureExcelSupport(): void
    {
        if (! extension_loaded('zip') || ! extension_loaded('gd')) {
            throw ValidationException::withMessages([
                'file' => 'Excel support is unavailable. Enable PHP extensions zip and gd in the web server.',
            ]);
        }
    }
}
