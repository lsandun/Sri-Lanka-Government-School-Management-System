<?php

namespace App\Http\Controllers;

use App\Models\GoogleSheetConfig;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class GoogleSheetController extends Controller
{
    public function index()
    {
        // Get active grades settings
        $activeGrades = \App\Models\SystemSetting::where('key', 'active_grades')->value('value');

        // Filter students by active grades if configured
        $studentQuery = Student::query()
            ->where('status', 'Active');

        if (!empty($activeGrades) && is_array($activeGrades)) {
            $studentQuery->whereIn('grade', $activeGrades);
        }

        return Inertia::render('GoogleSheets/Index', [
            'configs' => GoogleSheetConfig::orderByDesc('updated_at')->get(),
            'subjects' => Subject::orderBy('name')->pluck('name'),
            'studentCount' => $studentQuery->count(),
            'teacherCount' => Teacher::count(),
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

        // Extract sheet ID from full URL if pasted
        if (preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $validated['sheet_id'], $matches)) {
            $validated['sheet_id'] = $matches[1];
        }

        GoogleSheetConfig::create($validated);

        return back()->with('success', 'Google Sheet configuration saved.');
    }

    public function sync(GoogleSheetConfig $config)
    {
        $config->update(['sync_status' => 'syncing']);

        try {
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

            $headers = array_shift($rows);
            $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

            if ($config->data_type === 'students') {
                $result = $this->importStudents($rows, $headers, $config->column_mapping);
            } elseif ($config->data_type === 'teachers') {
                $result = $this->importTeachers($rows, $headers, $config->column_mapping);
            }

            $total = $result['created'] + $result['updated'];
            $syncLog = "Total: {$total} | New: {$result['created']} | Updated: {$result['updated']} | Skipped: {$result['skipped']}";
            if (!empty($result['errors'])) {
                $syncLog .= ' | Errors: ' . count($result['errors']);
            }

            $config->update([
                'sync_status' => 'success',
                'last_synced_at' => now(),
                'sync_log' => $syncLog,
            ]);

            return back()->with('success', $syncLog);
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
            $preview = array_slice($rows, 0, 5);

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

    public function export(Request $request)
    {
        $type = $request->input('type', 'students');

        if ($type === 'students') {
            $students = Student::orderBy('grade')->orderBy('class')->orderBy('index_number')->get();
            $headers = ['Index Number', 'Full Name', 'Gender', 'Grade', 'Class', 'Guardian Name', 'Contact Number', 'Address', 'Date of Birth', 'Admission Date', 'Parent Email', 'Status'];
            $rows = $students->map(fn($s) => [
                $s->index_number, $s->full_name, $s->gender, $s->grade, $s->class,
                $s->guardian_name, $s->contact_number, $s->address, $s->dob, $s->admission_date, $s->parent_email, $s->status,
            ]);
            $filename = 'students_export_' . date('Y-m-d') . '.csv';
        } else {
            $teachers = Teacher::with('subjects')->orderBy('full_name')->get();
            $headers = ['Emp Number', 'Title', 'Full Name', 'NIC', 'Gender', 'Phone', 'Designation', 'Service Grade', 'EPF No', 'Teacher Reg No', 'Salary Increment Date', 'Subjects', 'Date of Birth', 'Address', 'Email', 'Appointment Date', 'Date Joined School', 'Status'];
            $rows = $teachers->map(fn($t) => [
                $t->emp_number, $t->title, $t->full_name, $t->nic, $t->gender, $t->phone,
                $t->designation, $t->service_grade, $t->epf_no, $t->teacher_reg_no, $t->salary_increment_date,
                $t->subjects->pluck('name')->implode(', '),
                $t->dob, $t->address, $t->email, $t->appointment_date, $t->date_joined_school,
                $t->status,
            ]);
            $filename = 'teachers_export_' . date('Y-m-d') . '.csv';
        }

        return $this->downloadCsv($filename, $headers, $rows->toArray());
    }

    public function downloadTemplate(Request $request)
    {
        $type = $request->input('type', 'students');

        if ($type === 'students') {
            $headers = ['Index Number', 'Full Name', 'Gender', 'Grade', 'Class', 'Guardian Name', 'Contact Number', 'Address', 'Date of Birth', 'Admission Date', 'Parent Email'];
            $sampleRows = [
                ['STU-00001', 'Kamal Perera', 'Male', '6', 'A', 'Nimal Perera', '0771234567', 'Rajagalathanna, Padiyathalawa', '2010-05-15', '2020-01-15', 'nimal@example.com'],
                ['STU-00002', 'Sanduni Silva', 'Female', '6', 'A', 'Anura Silva', '0769876543', 'Padiyathalawa Town, Ampara', '2010-08-20', '2020-01-15', 'anura@example.com'],
                ['STU-00003', 'Dinesh Bandara', 'Male', '7', 'B', 'Sunil Bandara', '0712345678', 'Uhana, Ampara', '2009-03-10', '2019-01-20', ''],
                ['STU-00004', 'Hiruni Jayawardena', 'Female', '7', 'B', 'Mahesh Jayawardena', '0751122334', 'Dehiattakandiya, Ampara', '2009-11-05', '2019-01-20', 'mahesh@example.com'],
                ['STU-00005', 'Lakmal Fernando', 'Male', '8', 'C', 'Chandana Fernando', '0789988776', 'Ampara Town', '2008-01-25', '2018-02-01', ''],
            ];
            $filename = 'student_template.csv';
        } else {
            $headers = ['Emp Number', 'Title', 'Full Name', 'NIC', 'Gender', 'Phone', 'Designation', 'Service Grade', 'EPF No', 'Teacher Reg No', 'Salary Increment Date', 'Subjects', 'Date of Birth', 'Address', 'Email', 'Appointment Date', 'Date Joined School'];
            $sampleRows = [
                ['E12345', 'Mr', 'Anura Perera', '851234567V', 'Male', '0771234567', 'Teacher', 'Class 2-I', 'EPF001', 'REG001', '2025-01-01', 'Mathematics, Combined Mathematics', '1985-05-10', 'Padiyathalawa', 'anura@school.local', '2010-01-01', '2015-05-20'],
                ['E12346', 'Mrs', 'Kumari Silva', '882345678V', 'Female', '0769876543', 'Teacher', 'Class 2-II', 'EPF002', 'REG002', '2024-05-15', 'Mathematics, Science', '1988-11-20', 'Ampara', 'kumari@school.local', '2012-03-15', '2018-01-01'],
                ['E12347', 'Ms', 'Fathima Azwer', '901234567V', 'Female', '0712345678', 'Teacher', 'Class 2-II', 'EPF003', 'REG003', '2023-10-10', 'English Language, General English', '1990-08-05', 'Uhana', '', '2015-09-01', '2019-02-15'],
                ['E12348', 'Mr', 'Kasun Dias', '881122334V', 'Male', '0751122334', 'Teacher', 'Class 3-I', 'EPF004', 'REG004', '2026-02-01', 'Art, Dancing', '1988-04-12', 'Dehiattakandiya', '', '2016-01-20', '2020-01-01'],
                ['E12349', 'Mrs', 'Ranjani Kumari', '791234567V', 'Female', '0789988776', 'Teacher', 'Class 2-II', 'EPF005', 'REG005', '2025-11-20', 'History, Civic Education', '1979-12-30', 'Maha Oya', '', '2005-05-15', '2010-06-01'],
            ];
            $filename = 'teacher_template.csv';
        }

        return $this->downloadCsv($filename, $headers, $sampleRows);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
            'data_type' => 'required|in:students,teachers',
        ]);

        try {
            $csv = file_get_contents($request->file('file')->getRealPath());
            $rows = $this->parseCsv($csv);

            if (empty($rows)) {
                return back()->withErrors(['file' => 'No data found in the uploaded file.']);
            }

            $headers = array_shift($rows);
            $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

            if ($request->data_type === 'students') {
                $result = $this->importStudents($rows, $headers, null);
            } elseif ($request->data_type === 'teachers') {
                $result = $this->importTeachers($rows, $headers, null);
            }

            $total = $result['created'] + $result['updated'];
            $msg = "Total: {$total} | New: {$result['created']} | Updated: {$result['updated']} | Skipped: {$result['skipped']}";
            if (!empty($result['errors'])) {
                $msg .= ' | Errors: ' . count($result['errors']) . ' (' . implode(', ', array_slice($result['errors'], 0, 3)) . ')';
            }

            return back()->with('success', $msg);
        } catch (\Exception $e) {
            Log::error('CSV upload failed: ' . $e->getMessage());
            return back()->withErrors(['file' => 'Import failed: ' . $e->getMessage()]);
        }
    }

    private function downloadCsv(string $filename, array $headers, array $rows)
    {
        $callback = function () use ($headers, $rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $headers);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    private function parseCsv($csv)
    {
        $rows = [];
        // Handle BOM
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $lines = explode("\n", trim($csv));
        foreach ($lines as $line) {
            if (empty(trim($line))) continue;
            $rows[] = str_getcsv($line);
        }
        return $rows;
    }

    /**
     * Import students with soft-delete awareness and merge support.
     * If a record with the same index_number exists, it will be updated (merged).
     * If soft-deleted, it will be restored and updated.
     * Returns detailed stats: created, updated, skipped, errors.
     */
    private function importStudents($rows, $headers, $mapping)
    {
        $mapping = $mapping ?: $this->autoMapStudentColumns($headers);
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($rows as $rowIndex => $row) {
            try {
                $data = array_combine($headers, array_pad($row, count($headers), ''));

                $indexNumber = trim($data[$mapping['index_number'] ?? 'Index Number'] ?? '');
                if (!$indexNumber) {
                    $result['skipped']++;
                    continue;
                }

                $updateData = [
                    'full_name' => trim($data[$mapping['full_name'] ?? 'Full Name'] ?? ''),
                    'grade' => trim($data[$mapping['grade'] ?? 'Grade'] ?? ''),
                    'class' => trim($data[$mapping['class'] ?? 'Class'] ?? ''),
                    'guardian_name' => trim($data[$mapping['guardian_name'] ?? 'Guardian Name'] ?? ''),
                    'contact_number' => trim($data[$mapping['contact_number'] ?? 'Contact'] ?? ''),
                    'gender' => trim($data[$mapping['gender'] ?? 'Gender'] ?? ''),
                    'address' => trim($data[$mapping['address'] ?? 'Address'] ?? ''),
                    'dob' => $this->parseDate($data[$mapping['dob'] ?? 'Date of Birth'] ?? null),
                    'admission_date' => $this->parseDate($data[$mapping['admission_date'] ?? 'Admission Date'] ?? null),
                    'parent_email' => trim($data[$mapping['parent_email'] ?? 'Parent Email'] ?? ''),
                    'sync_source' => 'google_sheet',
                    'status' => 'Active',
                ];

                // Only update fields that have non-empty values (merge, don't overwrite with blanks)
                $updateData = array_filter($updateData, fn($v) => $v !== '' && $v !== null);
                $updateData['sync_source'] = 'google_sheet';

                // Check including soft-deleted records to prevent duplicates
                $existing = Student::withTrashed()->where('index_number', $indexNumber)->first();
                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($updateData);
                    $result['updated']++;
                } else {
                    Student::create(array_merge(['index_number' => $indexNumber], $updateData));
                    $result['created']++;
                }
            } catch (\Exception $e) {
                $result['errors'][] = "Row " . ($rowIndex + 2) . ": " . $e->getMessage();
                $result['skipped']++;
            }
        }

        return $result;
    }

    /**
     * Import teachers with soft-delete awareness and merge support.
     * Uses Emp Number as the primary identifier.
     * Auto-generates Employee ID if missing.
     * Returns detailed stats: created, updated, skipped, errors.
     */
    private function importTeachers($rows, $headers, $mapping)
    {
        $mapping = $mapping ?: $this->autoMapTeacherColumns($headers);
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($rows as $rowIndex => $row) {
            try {
                $data = array_combine($headers, array_pad($row, count($headers), ''));

                $empNumber = trim($data[$mapping['emp_number'] ?? 'Emp Number'] ?? '');
                if (!$empNumber) {
                    $result['skipped']++;
                    continue;
                }

                $empId = "EMP-{$empNumber}";

                $updateData = [
                    'emp_number' => $empNumber,
                    'full_name' => trim($data[$mapping['full_name'] ?? 'Full Name'] ?? ''),
                    'nic' => trim($data[$mapping['nic'] ?? 'NIC'] ?? ''),
                    'phone' => trim($data[$mapping['phone'] ?? 'Phone'] ?? ''),
                    'designation' => trim($data[$mapping['designation'] ?? 'Designation'] ?? ''),
                    'service_grade' => trim($data[$mapping['service_grade'] ?? 'Service Grade'] ?? ''),
                    'epf_no' => trim($data[$mapping['epf_no'] ?? 'EPF No'] ?? ''),
                    'teacher_reg_no' => trim($data[$mapping['teacher_reg_no'] ?? 'Teacher Reg No'] ?? ''),
                    'salary_increment_date' => $this->parseDate($data[$mapping['salary_increment_date'] ?? 'Salary Increment Date'] ?? null),
                    'gender' => trim($data[$mapping['gender'] ?? 'Gender'] ?? ''),
                    'title' => trim($data[$mapping['title'] ?? 'Title'] ?? ''),
                    'dob' => $this->parseDate($data[$mapping['dob'] ?? 'Date of Birth'] ?? null),
                    'address' => trim($data[$mapping['address'] ?? 'Address'] ?? ''),
                    'email' => trim($data[$mapping['email'] ?? 'Email'] ?? ''),
                    'appointment_date' => $this->parseDate($data[$mapping['appointment_date'] ?? 'Appointment Date'] ?? null),
                    'date_joined_school' => $this->parseDate($data[$mapping['date_joined_school'] ?? 'Date Joined School'] ?? null),
                    'status' => 'Active',
                ];

                // Only update fields that have non-empty values (merge, don't overwrite with blanks)
                $updateData = array_filter($updateData, fn($v) => $v !== '' && $v !== null);
                $updateData['emp_number'] = $empNumber; // Always keep emp_number

                $existing = Teacher::withTrashed()
                    ->where('emp_number', $empNumber)
                    ->orWhere('employee_id', $empId)
                    ->first();

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($updateData);
                    $result['updated']++;
                } else {
                    if (Teacher::withTrashed()->where('employee_id', $empId)->exists()) {
                        $empId .= '-' . uniqid();
                    }
                    // Set defaults for new records only
                    $updateData['designation'] = $updateData['designation'] ?? 'Teacher';
                    $updateData['service_grade'] = $updateData['service_grade'] ?? 'Class 3-II';
                    $updateData['title'] = $updateData['title'] ?? 'Mr';
                    Teacher::create(array_merge(['employee_id' => $empId], $updateData));
                    $result['created']++;
                }

                // Handle Subjects column
                $subjectsStr = trim($data[$mapping['subjects'] ?? 'Subjects'] ?? '');
                if ($subjectsStr) {
                    $teacher = Teacher::withTrashed()->where('emp_number', $empNumber)->first();
                    if ($teacher) {
                        $subjectNames = array_map('trim', explode(',', $subjectsStr));
                        $subjectIds = Subject::whereIn('name', $subjectNames)->pluck('id')->toArray();
                        if (!empty($subjectIds)) {
                            $teacher->subjects()->syncWithoutDetaching($subjectIds);
                        }
                    }
                }
            } catch (\Exception $e) {
                $result['errors'][] = "Row " . ($rowIndex + 2) . ": " . $e->getMessage();
                $result['skipped']++;
            }
        }

        return $result;
    }

    private function autoMapStudentColumns($headers)
    {
        $map = [];
        $synonyms = [
            'index_number' => ['index', 'index number', 'admission no', 'id'],
            'full_name' => ['name', 'full name', 'student name'],
            'grade' => ['grade', 'class grade'],
            'class' => ['class', 'section', 'division'],
            'guardian_name' => ['parent', 'guardian', 'parent name', 'guardian name'],
            'contact_number' => ['contact', 'phone', 'mobile', 'contact number'],
            'gender' => ['gender', 'sex'],
            'address' => ['address', 'home address'],
            'dob' => ['dob', 'date of birth', 'birth date'],
            'parent_email' => ['parent email', 'guardian email', 'email'],
            'admission_date' => ['admission date', 'date of admission'],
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
            'emp_number' => ['emp number', 'emp no', 'official emp', 'government emp', 'index'],
            'full_name' => ['name', 'full name', 'teacher name'],
            'nic' => ['nic', 'national id'],
            'phone' => ['phone', 'contact', 'mobile'],
            'designation' => ['designation', 'position'],
            'service_grade' => ['grade', 'service grade'],
            'epf_no' => ['epf', 'epf no', 'epf number'],
            'teacher_reg_no' => ['teacher reg no', 'reg no', 'registration number', 'guru liyapadinchi ankaya'],
            'salary_increment_date' => ['salary increment date', 'increment date', 'salary date'],
            'gender' => ['gender', 'sex'],
            'subjects' => ['subjects', 'subject', 'teaching subjects'],
            'title' => ['title', 'salutation'],
            'dob' => ['dob', 'date of birth'],
            'address' => ['address', 'residential address'],
            'email' => ['email', 'email address'],
            'appointment_date' => ['appointment date', 'date of appointment'],
            'date_joined_school' => ['date joined', 'date joined school'],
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
