<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AttendanceLog;
use App\Models\CashAdvance;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\TaxTerCalculatorService;
use App\Services\Security\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait HandlesHrmImportExportTrait
{
    /**
     * Export Data Pegawai ke Format CSV (Excel Compatible).
     */
    public function exportEmployees()
    {
        $filename = 'employees_export_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($file, [
                'NIK', 'NAMA_LENGKAP', 'JABATAN', 'DIVISI_TIM', 'MODE_KERJA', 'STATUS_KONTRAK',
                'GAJI_POKOK', 'BANK', 'NO_REKENING', 'ATAS_NAMA', 'BPJS_TK', 'BPJS_KES', 'STATUS_PTKP', 'STATUS_AKTIF'
            ]);

            Employee::with('latestContract')->orderBy('full_name')->chunk(250, function ($employees) use ($file) {
                foreach ($employees as $emp) {
                    fputcsv($file, CsvSanitizer::escapeRow([
                        $emp->nik,
                        $emp->full_name,
                        $emp->position,
                        $emp->team,
                        $emp->work_mode ?? 'OFFICE',
                        $emp->latestContract?->kind ?? 'PKWT',
                        (float) ($emp->base_salary ?? 0),
                        $emp->bank_name ?? 'BCA',
                        $emp->bank_account_number ?? '',
                        $emp->bank_account_holder ?? $emp->full_name,
                        $emp->bpjs_tk_number ?? '',
                        $emp->bpjs_kes_number ?? '',
                        $emp->tax_ptkp_status ?? 'TK/0',
                        $emp->status,
                    ]));
                }
            });
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Download Template CSV untuk Import Pegawai.
     */
    public function employeeTemplate()
    {
        $filename = 'template_import_karyawan_genie.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, [
                'NIK', 'NAMA_LENGKAP', 'EMAIL', 'JABATAN', 'DIVISI_TIM', 'GAJI_POKOK', 
                'TANGGAL_MASUK', 'JENIS_KONTRAK', 'BANK', 'NO_REKENING', 'BPJS_TK', 'BPJS_KES'
            ]);
            fputcsv($file, [
                'ATS-00101', 'Ahmad Fadillah', 'ahmad@agungtranssolusindo.com', 'Customs Specialist PPJK', 'DOCUMENT', '7500000',
                '2025-01-15', 'PKWT', 'BCA', '1234567890', '00012345678', '00087654321'
            ]);
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Import Pegawai dari File CSV / Excel.
     */
    public function previewEmployeeImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);

        $rows = [];
        $validCount = 0;
        $duplicateCount = 0;
        $existingNiks = Employee::pluck('nik')->toArray();

        $rowIndex = 1;
        while (($row = fgetcsv($handle)) !== false) {
            if (empty(array_filter($row))) continue;
            $rowIndex++;
            $nik = trim($row[0] ?? '');
            $name = trim($row[1] ?? '');
            $email = trim($row[2] ?? '');
            $position = trim($row[3] ?? 'Staff');
            $team = trim($row[4] ?? 'OPERATIONS');
            $salary = (float) (preg_replace('/[^0-9.]/', '', $row[5] ?? '5000000') ?: 5000000);

            $isDuplicate = in_array($nik, $existingNiks);
            if ($isDuplicate) {
                $duplicateCount++;
            } else {
                $validCount++;
            }

            $rows[] = [
                'row_index' => $rowIndex,
                'nik' => $nik,
                'name' => $name,
                'email' => $email,
                'position' => $position,
                'team' => $team,
                'base_salary' => $salary,
                'is_duplicate' => $isDuplicate,
                'status' => $isDuplicate ? 'DUPLICATE' : 'VALID',
            ];
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'data' => [
                'total_count' => count($rows),
                'valid_count' => $validCount,
                'duplicate_count' => $duplicateCount,
                'rows' => $rows,
            ]
        ]);
    }

    /**
     * Eksekusi Import Pegawai ke Database.
     */
    public function executeEmployeeImport(Request $request)
    {
        $validated = $request->validate([
            'rows' => 'required|array',
            'duplicate_strategy' => 'required|in:skip,overwrite',
        ]);

        $rows = $validated['rows'];
        $strategy = $validated['duplicate_strategy'];
        $imported = 0;
        $updated = 0;

        DB::transaction(function () use ($rows, $strategy, &$imported, &$updated) {
            foreach ($rows as $item) {
                if (empty($item['nik']) || empty($item['name'])) continue;

                $existing = Employee::where('nik', $item['nik'])->first();
                if ($existing) {
                    if ($strategy === 'overwrite') {
                        $existing->update([
                            'full_name' => $item['name'],
                            'position' => $item['position'] ?? $existing->position,
                            'team' => $item['team'] ?? $existing->team,
                            'base_salary' => $item['base_salary'] ?? $existing->base_salary,
                        ]);
                        $updated++;
                    }
                    continue;
                }

                $user = null;
                if (!empty($item['email'])) {
                    $user = User::firstOrCreate(
                        ['email' => $item['email']],
                        [
                            'name' => $item['name'],
                            'password' => Hash::make('password123'),
                            'job_title' => $item['position'] ?? 'Staff',
                            'department' => $item['team'] ?? 'OPERATIONS',
                            'is_active' => true,
                        ]
                    );
                }

                $emp = Employee::create([
                    'nik' => $item['nik'],
                    'user_id' => $user?->id,
                    'full_name' => $item['name'],
                    'position' => $item['position'] ?? 'Staff',
                    'team' => $item['team'] ?? 'OPERATIONS',
                    'start_date' => now()->toDateString(),
                    'status' => 'ACTIVE',
                    'base_salary' => $item['base_salary'] ?? 5500000,
                ]);

                if ($user) {
                    $user->employee_id = $emp->id;
                    $user->save();
                }

                EmploymentContract::create([
                    'employee_id' => $emp->id,
                    'kind' => 'PKWT',
                    'number' => 'CTR/' . $emp->nik . '/' . date('Y'),
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addYear()->toDateString(),
                ]);

                $imported++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Proses import tuntas: {$imported} data baru ditambahkan, {$updated} diperbarui.",
        ]);
    }

    /**
     * Export Log Presensi ke CSV.
     */
    public function exportAttendance(Request $request)
    {
        $filename = 'attendance_logs_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $query = AttendanceLog::with(['employee', 'location'])->latest('at');
        if ($request->filled('date_from')) {
            $query->whereDate('at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('at', '<=', $request->date_to);
        }

        $callback = function () use ($query) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, [
                'WAKTU', 'TANGGAL', 'NIK', 'NAMA_PEGAWAI', 'TIPE', 'MODE_PRESENSI',
                'LOKASI_TITIK', 'STATUS_GEOFENCE', 'JARAK_METER', 'AKURASI_GPS_M', 'VALID'
            ]);

            $query->chunk(500, function ($logs) use ($file) {
                foreach ($logs as $log) {
                    fputcsv($file, CsvSanitizer::escapeRow([
                        $log->at?->format('H:i:s'),
                        $log->at?->format('Y-m-d'),
                        $log->employee?->nik,
                        $log->employee?->full_name,
                        $log->kind,
                        $log->attendance_mode ?? 'OFFICE',
                        $log->location?->name ?? 'Titik Lapangan Bebas',
                        $log->is_geofenced ? 'DALAM RADIUS' : 'LUAR RADIUS',
                        $log->distance_m ?? 0,
                        $log->accuracy_m ?? '-',
                        $log->valid ? 'SAH' : 'TIDAK VALID',
                    ]));
                }
            });
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Rekapitulasi Absensi, Lapangan, Lembur & Cuti Bulanan (CSV).
     */
    public function exportMonthlyAttendanceRecap(Request $request)
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        $rows = app(\App\Services\Hrm\EnterpriseHrmService::class)->getMonthlyAttendanceRecap($year, $month);
        $filename = sprintf('rekap_absensi_bulanan_%04d_%02d.csv', $year, $month);

        return response()->streamDownload(function () use ($rows, $year, $month) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['Rekapitulasi Kehadiran & Lembur Bulanan', sprintf('%04d-%02d', $year, $month)]);
            fputcsv($file, [
                'NIK', 'NAMA_PEGAWAI', 'TIM', 'MODE_KERJA',
                'HARI_HADIR', 'HARI_VALID', 'HARI_TIDAK_VALID', 'HARI_LAPANGAN',
                'TOTAL_LEMBUR_JAM', 'TOTAL_CUTI_HARI'
            ]);

            foreach ($rows as $r) {
                fputcsv($file, CsvSanitizer::escapeRow([
                    $r['nik'],
                    $r['full_name'],
                    $r['team'],
                    $r['work_mode'],
                    $r['present_days'],
                    $r['valid_days'],
                    $r['invalid_days'],
                    $r['field_days'],
                    $r['overtime_hours'],
                    $r['leave_days'],
                ]));
            }
            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Download Template CSV Presensi Mesin / Fingerprint.
     */
    public function attendanceTemplate()
    {
        $filename = 'template_import_presensi_mesin.csv';
        $headers = ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];
        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['NIK', 'TANGGAL (YYYY-MM-DD)', 'JAM_MASUK (HH:MM)', 'JAM_PULANG (HH:MM)']);
            fputcsv($file, ['GENIE-00101', date('Y-m-d'), '08:02', '17:05']);
            fclose($file);
        };
        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Import Presensi.
     */
    public function previewAttendanceImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        fgetcsv($handle);

        $rows = [];
        $valid = 0;
        $dups = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (empty(array_filter($row))) continue;
            $nik = trim($row[0] ?? '');
            $date = trim($row[1] ?? date('Y-m-d'));
            $in = trim($row[2] ?? '08:00');
            $out = trim($row[3] ?? '17:00');

            $emp = Employee::where('nik', $nik)->first();
            $rows[] = [
                'nik' => $nik,
                'employee_name' => $emp?->full_name ?? 'Tidak Dikenali',
                'date' => $date,
                'clock_in' => $in,
                'clock_out' => $out,
                'exists' => (bool) $emp,
            ];
            $valid++;
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'data' => [
                'total_count' => count($rows),
                'valid_count' => $valid,
                'duplicate_count' => $dups,
                'rows' => $rows,
            ]
        ]);
    }

    /**
     * Eksekusi Import Presensi Mesin.
     */
    public function executeAttendanceImport(Request $request)
    {
        $validated = $request->validate(['rows' => 'required|array']);
        $rows = $validated['rows'];
        $count = 0;

        DB::transaction(function () use ($rows, &$count) {
            foreach ($rows as $item) {
                $emp = Employee::where('nik', $item['nik'])->first();
                if (!$emp) continue;

                if (!empty($item['clock_in'])) {
                    AttendanceLog::create([
                        'employee_id' => $emp->id,
                        'kind' => 'CLOCK_IN',
                        'at' => Carbon::parse($item['date'] . ' ' . $item['clock_in']),
                        'valid' => true,
                        'notes' => 'Import Otomatis Mesin Absensi',
                    ]);
                }

                if (!empty($item['clock_out'])) {
                    AttendanceLog::create([
                        'employee_id' => $emp->id,
                        'kind' => 'CLOCK_OUT',
                        'at' => Carbon::parse($item['date'] . ' ' . $item['clock_out']),
                        'valid' => true,
                        'notes' => 'Import Otomatis Mesin Absensi',
                    ]);
                }
                $count++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Berhasil memproses {$count} catatan presensi karyawan.",
        ]);
    }

    /**
     * Export Rangkuman Payroll Batch ke Excel / CSV.
     */
    public function exportPayrollExcel(PayrollRun $payrollRun)
    {
        $payrollRun->load('payslips.employee');
        $filename = CsvSanitizer::sanitizeFilename('payroll_summary_' . $payrollRun->period . '.csv', 'payroll_summary.csv');

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($payrollRun) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['PERIODE', $payrollRun->period, 'STATUS', $payrollRun->status]);
            fputcsv($file, []);
            fputcsv($file, ['NIK', 'NAMA_KARYAWAN', 'JABATAN', 'BANK', 'NO_REKENING', 'TOTAL_KOTOR', 'TOTAL_POTONGAN', 'GAJI_BERSIH_THP']);

            foreach ($payrollRun->payslips as $slip) {
                fputcsv($file, CsvSanitizer::escapeRow([
                    $slip->employee?->nik,
                    $slip->employee?->full_name,
                    $slip->employee?->position,
                    $slip->employee?->bank_name ?? 'BCA',
                    $slip->employee?->bank_account_number ?? '',
                    (float) $slip->gross,
                    (float) $slip->deductions,
                    (float) $slip->net,
                ]));
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Format Transfer Bank Massal (BCA Corporate / Mandiri MCM).
     */
    public function exportPayrollBankCsv(PayrollRun $payrollRun)
    {
        $payrollRun->load('payslips.employee');
        $filename = CsvSanitizer::sanitizeFilename('bca_payroll_disburse_' . $payrollRun->period . '.csv', 'bca_payroll_disburse.csv');

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($payrollRun) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            // Format BCA Payroll CSV Standard
            fputcsv($file, ['BENEFICIARY_ACCOUNT', 'BENEFICIARY_NAME', 'AMOUNT', 'REMARK1', 'REMARK2']);

            foreach ($payrollRun->payslips as $slip) {
                $acc = $slip->employee?->bank_account_number ?: '0000000000';
                $name = $slip->employee?->bank_account_holder ?: $slip->employee?->full_name;
                fputcsv($file, CsvSanitizer::escapeRow([
                    $acc,
                    $name,
                    number_format((float) $slip->net, 2, '.', ''),
                    'GAJI ' . $payrollRun->period,
                    'PT AGUNG TRANS SOLUSINDO',
                ]));
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

}
