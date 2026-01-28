<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Exam Results - {{ $exam->name }}</title>
    <style>
        body { font-family: sans-serif; font-size: 10px; }
        .header { text-align: center; margin-bottom: 15px; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px; }
        .logo { height: 50px; width: auto; margin-bottom: 5px; }
        .school-name { font-size: 18px; font-weight: bold; color: #2c5f2d; margin: 0; }
        .report-title { font-size: 14px; margin-top: 5px; color: #555; }
        .exam-info { font-size: 11px; color: #666; margin-top: 5px; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 4px 6px; text-align: center; font-size: 9px; }
        th { background-color: #f0fdf4; color: #166534; font-weight: bold; }
        tr:nth-child(even) { background-color: #f9fafb; }

        .grade-A { background-color: #dcfce7; color: #166534; font-weight: bold; }
        .grade-B { background-color: #dbeafe; color: #1e40af; font-weight: bold; }
        .grade-C { background-color: #fef9c3; color: #854d0e; font-weight: bold; }
        .grade-S { background-color: #fed7aa; color: #9a3412; font-weight: bold; }
        .grade-W, .grade-F { background-color: #fee2e2; color: #991b1b; font-weight: bold; }

        .summary-box { margin: 10px 0; padding: 10px; background: #f0fdf4; border: 1px solid #86efac; border-radius: 5px; }
        .summary-item { display: inline-block; margin-right: 20px; }
        .summary-label { font-size: 9px; color: #666; }
        .summary-value { font-size: 12px; font-weight: bold; color: #166534; }

        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 9px; text-align: center; color: #999; border-top: 1px solid #eee; padding-top: 5px; }

        .analysis-table { margin-top: 20px; }
        .analysis-table th { background-color: #f3f4f6; color: #374151; }

        .grade-dist { font-size: 8px; }
    </style>
</head>
<body>
    <div class="header">
        @if($schoolLogo)
            <img src="{{ $schoolLogo }}" class="logo" />
        @endif
        <h1 class="school-name">{{ $schoolName }}</h1>
        <div class="report-title">{{ $exam->name }} - Result Sheet</div>
        <div class="exam-info">
            {{ $exam->type === 'term' ? 'Term Exam' : ($exam->type === 'ol' ? 'O/L Exam' : 'A/L Exam') }}
            | Year: {{ $exam->year }}
            @if($exam->term) | Term: {{ $exam->term }} @endif
            @if($exam->grade) | Grade: {{ $exam->grade }} @endif
        </div>
        <div style="font-size: 9px; color: #999; margin-top: 5px;">Generated on {{ date('Y-m-d H:i') }}</div>
    </div>

    <!-- Summary -->
    <div class="summary-box">
        <div class="summary-item">
            <span class="summary-label">Total Students:</span>
            <span class="summary-value">{{ count($studentResults) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">Subjects:</span>
            <span class="summary-value">{{ count($subjects) }}</span>
        </div>
        <div class="summary-item">
            <span class="summary-label">Overall Average:</span>
            <span class="summary-value">{{ $overallAverage }}%</span>
        </div>
    </div>

    <!-- Student Results Table -->
    <table>
        <thead>
            <tr>
                <th style="width: 25px;">#</th>
                <th style="width: 60px;">Index</th>
                <th style="text-align: left; width: 120px;">Student Name</th>
                @foreach($subjects as $subject)
                    <th style="width: 40px;">{{ Str::limit($subject, 4, '') }}</th>
                @endforeach
                <th style="width: 40px;">Total</th>
                <th style="width: 40px;">Avg</th>
                <th style="width: 30px;">Rank</th>
            </tr>
        </thead>
        <tbody>
            @foreach($studentResults as $index => $sr)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td style="font-size: 8px;">{{ $sr['student']->index_number ?? '-' }}</td>
                <td style="text-align: left; font-size: 9px;">{{ $sr['student']->full_name ?? 'Unknown' }}</td>
                @foreach($subjects as $subject)
                    @php
                        $subResult = collect($sr['subjects'])->firstWhere('subject', $subject);
                        $grade = $subResult['grade'] ?? '-';
                        $marks = $subResult['marks'] ?? '-';
                    @endphp
                    <td class="grade-{{ $grade }}">
                        {{ $marks }}
                        @if($marks !== '-')
                            <br><small>({{ $grade }})</small>
                        @endif
                    </td>
                @endforeach
                <td style="font-weight: bold;">{{ $sr['total'] }}</td>
                <td style="font-weight: bold;">{{ $sr['average'] }}%</td>
                <td style="font-weight: bold; color: {{ $index < 3 ? '#166534' : '#666' }};">{{ $index + 1 }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Subject Analysis -->
    @if($includeAnalysis && count($subjectAnalysis) > 0)
    <div style="page-break-before: always;"></div>
    <h3 style="margin-top: 20px; color: #166534;">Subject-wise Analysis</h3>
    <table class="analysis-table">
        <thead>
            <tr>
                <th>Subject</th>
                <th>Students</th>
                <th>Average</th>
                <th>Highest</th>
                <th>Lowest</th>
                <th>Pass Rate</th>
                <th>Grade Distribution</th>
            </tr>
        </thead>
        <tbody>
            @foreach($subjectAnalysis as $sa)
            <tr>
                <td style="text-align: left; font-weight: bold;">{{ $sa['subject'] }}</td>
                <td>{{ $sa['count'] }}</td>
                <td>{{ $sa['average'] }}%</td>
                <td style="color: #166534;">{{ $sa['highest'] }}</td>
                <td style="color: #991b1b;">{{ $sa['lowest'] }}</td>
                <td style="font-weight: bold; color: {{ $sa['pass_rate'] >= 50 ? '#166534' : '#991b1b' }};">{{ $sa['pass_rate'] }}%</td>
                <td class="grade-dist">
                    @foreach($sa['grade_distribution'] as $grade => $count)
                        <span class="grade-{{ $grade }}" style="padding: 1px 3px; margin-right: 2px;">{{ $grade }}:{{ $count }}</span>
                    @endforeach
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Grading Key -->
    <div style="margin-top: 15px; padding: 10px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 5px;">
        <strong style="font-size: 10px;">Sri Lankan Grading Scale:</strong>
        <span style="font-size: 9px; margin-left: 10px;">
            <span class="grade-A" style="padding: 2px 5px;">A: 75-100</span>
            <span class="grade-B" style="padding: 2px 5px; margin-left: 5px;">B: 65-74</span>
            <span class="grade-C" style="padding: 2px 5px; margin-left: 5px;">C: 55-64</span>
            <span class="grade-S" style="padding: 2px 5px; margin-left: 5px;">S: 35-54</span>
            <span class="grade-W" style="padding: 2px 5px; margin-left: 5px;">W/F: Below 35</span>
        </span>
    </div>
    @endif

    <div class="footer">
        Generated by School Management System | {{ $exam->name }} Results
    </div>
</body>
</html>
