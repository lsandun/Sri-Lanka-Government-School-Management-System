<?php

namespace App\Http\Controllers;

use App\Models\GoogleSheetConfig;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class GoogleSheetController extends Controller
{
    public function index()
    {
        return Inertia::render('GoogleSheets/Index', [
            'configs' => GoogleSheetConfig::orderByDesc('updated_at')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sheet_id' => 'required|string',
            'sheet_name' => 'nullable|string',
            'data_type' => 'required|in:students,teachers,results',
            'column_mapping' => 'nullable|array',
        ]);

        GoogleSheetConfig::create($validated);

        return back()->with('success', 'Google Sheet configuration saved.');
    }

    public function sync(GoogleSheetConfig $config)
    {
        $config->update(['sync_status' => 'syncing']);

        try {
            // Build the public CSV export URL
            $sheetName = $config->sheet_name ? urlencode($config->sheet_name) : '';
            $url = "https://docs.google.com/spreadsheets/d/{$config->sheet_id}/gviz/tq?tqx=out:csv";
            if ($sheetName) {
                $url .= "&sheet={$sheetName}";
            }

            $response = Http::timeout(30)->get($url);

            if (!$response->successful()) {
                throw new \Exception('Failed to fetch sheet. Ensure the sheet is shared as "Anyone with the link can view".');
            }

            $csv = $response->body();
            $rows = $this->parseCsv($csv);

            if (empty($rows)) {
                throw new \Exception('No data found in the sheet.');
            }

            $imported = 0;
            $headers = array_shift($rows); // First row = headers

            if ($config->data_type === 'students') {
                $imported = $this->importStudents($rows, $headers, $config->column_mapping);
            } elseif ($config->data_type === 'teachers') {
                $imported = $this->importTeachers($rows, $headers, $config->column_mapping);
            }

            $config->update([
                'sync_status' => 'success',
                'last_synced_at' => now(),
                'sync_log' => "Successfully imported {$imported} records.",
            ]);

            return back()->with('success', "Synced {$imported} records from Google Sheet.");
        } catch (\Exception $e) {
            Log::error('Google Sheet sync failed: ' . $e->getMessage());
            $config->update([
                'sync_status' => 'error',
                'sync_log' => $e->getMessage(),
            ]);

            return back()->withErrors(['sync' => 'Sync failed: ' . $e->getMessage()]);
        }
    }

    public function preview(GoogleSheetConfig $config)
    {
        try {
            $sheetName = $config->sheet_name ? urlencode($config->sheet_name) : '';
            $url = "https://docs.google.com/spreadsheets/d/{$config->sheet_id}/gviz/tq?tqx=out:csv";
            if ($sheetName) {
                $url .= "&sheet={$sheetName}";
            }

            $response = Http::timeout(30)->get($url);

            if (!$response->successful()) {
                return response()->json(['error' => 'Failed to fetch. Is the sheet shared publicly?'], 422);
            }

            $rows = $this->parseCsv($response->body());
            $headers = !empty($rows) ? array_shift($rows) : [];
            $preview = array_slice($rows, 0, 5); // First 5 data rows

            return response()->json([
                'headers' => $headers,
                'preview' => $preview,
                'total_rows' => count($rows),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function destroy(GoogleSheetConfig $config)
    {
        $config->delete();
        return back()->with('success', 'Configuration removed.');
    }

    private function parseCsv($csv)
    {
        $rows = [];
        $lines = explode("\n", trim($csv));
        foreach ($lines as $line) {
            if (empty(trim($line))) continue;
            $rows[] = str_getcsv($line);
        }
        return $rows;
    }

    private function importStudents($rows, $headers, $mapping)
    {
        $mapping = $mapping ?: $this->autoMapStudentColumns($headers);
        $imported = 0;

        foreach ($rows as $row) {
            $data = array_combine($headers, array_pad($row, count($headers), ''));

            $indexNumber = $data[$mapping['index_number'] ?? 'Index Number'] ?? null;
            if (!$indexNumber) continue;

            Student::updateOrCreate(
                ['index_number' => trim($indexNumber)],
                [
                    'full_name' => trim($data[$mapping['full_name'] ?? 'Full Name'] ?? ''),
                    'grade' => trim($data[$mapping['grade'] ?? 'Grade'] ?? ''),
                    'class' => trim($data[$mapping['class'] ?? 'Class'] ?? ''),
                    'parent_name' => trim($data[$mapping['parent_name'] ?? 'Parent Name'] ?? ''),
                    'contact_number' => trim($data[$mapping['contact_number'] ?? 'Contact'] ?? ''),
                    'gender' => trim($data[$mapping['gender'] ?? 'Gender'] ?? ''),
                    'address' => trim($data[$mapping['address'] ?? 'Address'] ?? ''),
                    'admission_date' => $this->parseDate($data[$mapping['admission_date'] ?? 'Admission Date'] ?? null),
                    'sync_source' => 'google_sheet',
                    'status' => 'Active',
                ]
            );
            $imported++;
        }

        return $imported;
    }

    private function importTeachers($rows, $headers, $mapping)
    {
        $mapping = $mapping ?: $this->autoMapTeacherColumns($headers);
        $imported = 0;

        foreach ($rows as $row) {
            $data = array_combine($headers, array_pad($row, count($headers), ''));

            $empId = $data[$mapping['employee_id'] ?? 'Employee ID'] ?? null;
            if (!$empId) continue;

            Teacher::updateOrCreate(
                ['employee_id' => trim($empId)],
                [
                    'full_name' => trim($data[$mapping['full_name'] ?? 'Full Name'] ?? ''),
                    'nic' => trim($data[$mapping['nic'] ?? 'NIC'] ?? ''),
                    'phone' => trim($data[$mapping['phone'] ?? 'Phone'] ?? ''),
                    'designation' => trim($data[$mapping['designation'] ?? 'Designation'] ?? 'Teacher'),
                    'service_grade' => trim($data[$mapping['service_grade'] ?? 'Service Grade'] ?? 'Class 3-II'),
                    'gender' => trim($data[$mapping['gender'] ?? 'Gender'] ?? ''),
                    'status' => 'Active',
                ]
            );
            $imported++;
        }

        return $imported;
    }

    private function autoMapStudentColumns($headers)
    {
        $map = [];
        $synonyms = [
            'index_number' => ['index', 'index number', 'admission no', 'id'],
            'full_name' => ['name', 'full name', 'student name'],
            'grade' => ['grade', 'class grade'],
            'class' => ['class', 'section', 'division'],
            'parent_name' => ['parent', 'guardian', 'parent name'],
            'contact_number' => ['contact', 'phone', 'mobile'],
            'gender' => ['gender', 'sex'],
            'address' => ['address', 'home address'],
        ];

        foreach ($synonyms as $field => $terms) {
            foreach ($headers as $header) {
                if (in_array(strtolower(trim($header)), $terms)) {
                    $map[$field] = $header;
                    break;
                }
            }
        }

        return $map;
    }

    private function autoMapTeacherColumns($headers)
    {
        $map = [];
        $synonyms = [
            'employee_id' => ['employee id', 'emp id', 'id'],
            'full_name' => ['name', 'full name', 'teacher name'],
            'nic' => ['nic', 'national id'],
            'phone' => ['phone', 'contact', 'mobile'],
            'designation' => ['designation', 'position'],
            'service_grade' => ['grade', 'service grade'],
            'gender' => ['gender', 'sex'],
        ];

        foreach ($synonyms as $field => $terms) {
            foreach ($headers as $header) {
                if (in_array(strtolower(trim($header)), $terms)) {
                    $map[$field] = $header;
                    break;
                }
            }
        }

        return $map;
    }

    private function parseDate($value)
    {
        if (!$value) return now()->format('Y-m-d');
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Exception $e) {
            return now()->format('Y-m-d');
        }
    }
}
