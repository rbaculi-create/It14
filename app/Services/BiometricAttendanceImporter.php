<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceAppeal;
use App\Models\Employee;
use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class BiometricAttendanceImporter
{
    private const REQUIRED_COLUMNS = ['employee_number', 'date', 'time_in', 'time_out'];
    private const DAY_OFF_MARKER = 'DAYOFF';

    public function __construct(private readonly AttendanceMetrics $metrics) {}

    public function import(UploadedFile $file): array
    {
        try {
            $reader = match (strtolower($file->getClientOriginalExtension())) {
                'csv' => IOFactory::createReader('Csv'),
                'xlsx' => IOFactory::createReader('Xlsx'),
                default => throw new \InvalidArgumentException('Upload a CSV or Excel .xlsx file.'),
            };
            $reader->setReadDataOnly(false);
            $workbook = $reader->load($file->getRealPath());
        } catch (Exception) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file could not be read as a CSV or Excel workbook.',
            ]);
        }

        $sheet = $workbook->getActiveSheet();
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $lastRow = $sheet->getHighestDataRow();

        if ($lastColumn > 20) {
            $workbook->disconnectWorksheets();
            throw ValidationException::withMessages([
                'file' => 'The file has too many columns. Use the provided attendance template.',
            ]);
        }
        if ($lastRow > 5001) {
            $workbook->disconnectWorksheets();
            throw ValidationException::withMessages([
                'file' => 'The file contains more than 5,000 attendance rows. Split it into smaller files.',
            ]);
        }

        $columns = [];
        for ($column = 1; $column <= $lastColumn; $column++) {
            $header = strtolower(trim((string) $sheet->getCell([$column, 1])->getFormattedValue()));
            $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);
            if ($header === '') {
                continue;
            }
            if (isset($columns[$header])) {
                $workbook->disconnectWorksheets();
                throw ValidationException::withMessages([
                    'file' => "The file has a duplicate column header: {$header}.",
                ]);
            }
            $columns[$header] = $column;
        }

        $missingColumns = array_diff(self::REQUIRED_COLUMNS, array_keys($columns));
        if ($missingColumns) {
            $workbook->disconnectWorksheets();
            throw ValidationException::withMessages([
                'file' => 'The file must include these columns: '.implode(', ', self::REQUIRED_COLUMNS).'.',
            ]);
        }

        $records = [];
        $rowErrors = [];
        for ($row = 2; $row <= $lastRow; $row++) {
            $employeeCell = $sheet->getCell([$columns['employee_number'], $row]);
            $dateCell = $sheet->getCell([$columns['date'], $row]);
            $timeInCell = $sheet->getCell([$columns['time_in'], $row]);
            $timeOutCell = $sheet->getCell([$columns['time_out'], $row]);

            $employeeRaw = $employeeCell->getValue();
            $dateRaw = $dateCell->getValue();
            $timeInRaw = $timeInCell->getValue();
            $timeOutRaw = $timeOutCell->getValue();

            if (trim((string) $employeeRaw) === '' && trim((string) $dateRaw) === '' && trim((string) $timeInRaw) === '' && trim((string) $timeOutRaw) === '') {
                continue;
            }

            try {
                $this->assertValuesOnly([$employeeCell, $dateCell, $timeInCell, $timeOutCell]);
                $employeeNumber = trim((string) $employeeCell->getFormattedValue());
                if ($employeeNumber === '') {
                    throw new \InvalidArgumentException('Employee number is required.');
                }

                $date = $this->parseDate($dateCell);
                $timeInMarker = strtoupper(trim((string) $timeInRaw));
                $timeOutMarker = strtoupper(trim((string) $timeOutRaw));
                $isDayOff = $timeInMarker === self::DAY_OFF_MARKER && $timeOutMarker === self::DAY_OFF_MARKER;
                if ($timeInMarker === self::DAY_OFF_MARKER || $timeOutMarker === self::DAY_OFF_MARKER) {
                    if (! $isDayOff || ! Carbon::parse($date)->isWeekend()) {
                        throw new \InvalidArgumentException('DAYOFF must appear in both time columns on a weekend.');
                    }
                    $timeIn = null;
                    $timeOut = null;
                } else {
                    $timeIn = $this->parseTime($timeInCell);
                    $timeOut = $this->parseTime($timeOutCell);
                }
                $key = strtoupper($employeeNumber).'|'.$date;
                if (isset($records[$key])) {
                    throw new \InvalidArgumentException('Duplicate employee/date row in this file.');
                }

                $records[$key] = [
                    'employee_number' => $employeeNumber,
                    'date' => $date,
                    'time_in' => $timeIn,
                    'time_out' => $timeOut,
                    'day_off' => $isDayOff,
                    'row' => $row,
                ];
            } catch (\InvalidArgumentException $exception) {
                $this->addRowError($rowErrors, "Row {$row}: {$exception->getMessage()}");
            }
        }

        $workbook->disconnectWorksheets();

        if ($rowErrors) {
            throw ValidationException::withMessages(['file' => $rowErrors]);
        }
        if (! $records) {
            throw ValidationException::withMessages(['file' => 'The file contains no attendance rows.']);
        }

        $employeeNumbers = array_values(array_unique(array_column($records, 'employee_number')));
        $employees = Employee::whereIn('employee_number', $employeeNumbers)
            ->get(['employee_id', 'employee_number'])
            ->keyBy(fn (Employee $employee) => strtoupper((string) $employee->employee_number));

        foreach ($records as $record) {
            if (! $employees->has(strtoupper($record['employee_number']))) {
                $this->addRowError($rowErrors, "Row {$record['row']}: employee number {$record['employee_number']} does not exist.");
            }
        }
        if ($rowErrors) {
            throw ValidationException::withMessages(['file' => $rowErrors]);
        }

        return DB::transaction(function () use ($records, $employees): array {
            $imported = 0;
            $updated = 0;

            foreach ($records as $record) {
                $employee = $employees->get(strtoupper($record['employee_number']));
                $matches = Attendance::where('employee_id', $employee->employee_id)
                    ->whereDate('date', $record['date'])
                    ->lockForUpdate()
                    ->get();

                if ($matches->count() > 1) {
                    throw ValidationException::withMessages([
                        'file' => "Employee {$record['employee_number']} has duplicate attendance records for {$record['date']}. Resolve those records before importing again.",
                    ]);
                }

                $attendance = $matches->first();
                if ($attendance && AttendanceAppeal::where('attendance_id', $attendance->attendance_id)->exists()) {
                    throw ValidationException::withMessages([
                        'file' => "Employee {$record['employee_number']} has an appeal for {$record['date']}; the biometric import will not overwrite that record.",
                    ]);
                }

                $attendanceMetrics = $record['day_off']
                    ? [
                        'time_in' => null,
                        'time_out' => null,
                        'status' => 'Day Off',
                        'late_minutes' => 0,
                        'undertime_minutes' => 0,
                        'overtime_hours' => 0,
                        'total_hours' => 0,
                    ]
                    : $this->metrics->calculate($record['date'], $record['time_in'], $record['time_out']);
                $values = array_merge(
                    ['employee_id' => $employee->employee_id, 'date' => $record['date']],
                    $attendanceMetrics
                );

                if ($attendance) {
                    $attendance->update($values);
                    $updated++;
                } else {
                    Attendance::create($values);
                    $imported++;
                }
            }

            return ['imported' => $imported, 'updated' => $updated];
        });
    }

    private function assertValuesOnly(array $cells): void
    {
        foreach ($cells as $cell) {
            if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                throw new \InvalidArgumentException('Formula cells are not supported; upload values only.');
            }
        }
    }

    private function addRowError(array &$errors, string $message): void
    {
        if (count($errors) < 20) {
            $errors[] = $message;
        } elseif (count($errors) === 20) {
            $errors[] = 'Additional row errors were omitted. Correct the listed rows and upload again.';
        }
    }

    private function parseDate($cell): string
    {
        $value = $cell->getValue();
        if (is_numeric($value) && $cell->getDataType() === DataType::TYPE_NUMERIC) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $formatted = trim((string) $cell->getFormattedValue());
        foreach (['!Y-m-d', '!m/d/Y', '!n/j/Y', '!d/m/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $formatted);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        throw new \InvalidArgumentException('Date must be a valid date (the template uses YYYY-MM-DD).');
    }

    private function parseTime($cell): ?string
    {
        $value = $cell->getValue();
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value) && $cell->getDataType() === DataType::TYPE_NUMERIC) {
            if ((float) $value < 0 || (float) $value >= 1) {
                throw new \InvalidArgumentException('Time must be a time-of-day value.');
            }

            return ExcelDate::excelToDateTimeObject((float) $value)->format('H:i:s');
        }

        $formatted = trim((string) $cell->getFormattedValue());
        foreach (['!H:i:s', '!H:i', '!g:i A', '!g:i:s A', '!h:i A', '!h:i:s A'] as $format) {
            $time = DateTimeImmutable::createFromFormat($format, $formatted);
            $errors = DateTimeImmutable::getLastErrors();
            if ($time && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $time->format('H:i:s');
            }
        }

        throw new \InvalidArgumentException('Time must use HH:MM, HH:MM:SS, or a valid AM/PM time.');
    }
}
