<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Teacher Timetables</title>
    <style>
        body { font-family: sans-serif; }
        @media print {
            .page-break { page-break-after: always; }
        }
    </style>
</head>
<body>
    @foreach($teachers as $teacher)
        @php
            // Prepare data for this teacher
            $entries = $timetableEntries->where('teacher_id', $teacher->id);
            $workload = $entries->groupBy('subject_id')->map(function($group) {
                return [
                    'subject' => $group->first()->subject->name ?? '-',
                    'count' => $group->count(),
                    'classes' => $group->pluck('schoolClass.name')->unique()->implode(', ')
                ];
            });
            
            // Transform entries for the view
            $teacherTimetable = $entries->map(function($e) {
                return [
                   'day_id' => $e->week_day_id,
                   'period_id' => $e->time_slot_id,
                   'subject' => $e->subject->name ?? '-',
                   'class' => $e->schoolClass->name ?? '-',
                   // 'room' => $e->room->name ?? '' 
                ];
            });
        @endphp

        <div class="page-break">
            <h1 style="text-align: center; text-transform: uppercase; font-size: 18px; margin-bottom: 2px;">{{ $schoolName }}</h1>
            <h2 style="text-align: center; font-size: 14px; color: #555; margin-top: 0; margin-bottom: 20px;">Staff Timetable Report</h2>

            <div style="text-align: center; margin-bottom: 20px; border: 1px solid #ccc; padding: 10px;">
                <h2 style="margin: 0; text-transform: uppercase;">{{ $teacher->title }} {{ $teacher->full_name }}</h2>
                <p style="margin: 5px 0;">{{ $teacher->designation }} | {{ $teacher->service_grade }} | Emp ID: {{ $teacher->employee_id }}</p>
            </div>

            <table style="width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 20px;">
                <thead>
                    <tr>
                        <th style="border: 1px solid #000; padding: 4px; background: #eee; width: 60px;">Time</th>
                        @foreach($days as $day)
                            <th style="border: 1px solid #000; padding: 4px; background: #eee;">{{ $day->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($periods as $period)
                        <tr>
                            <td style="border: 1px solid #000; padding: 4px; text-align: center; font-weight: bold; background: #f9f9f9;">
                                {{ \Carbon\Carbon::parse($period->start_time)->format('H:i') }}<br>-<br>
                                {{ \Carbon\Carbon::parse($period->end_time)->format('H:i') }}
                            </td>
                            @foreach($days as $day)
                                @php
                                    $entry = $teacherTimetable->where('day_id', $day->id)->where('period_id', $period->id)->first();
                                @endphp
                                <td style="border: 1px solid #000; padding: 2px; text-align: center; height: 40px; vertical-align: middle;">
                                    @if($entry)
                                        <div style="font-weight: bold; font-size: 12px;">{{ $entry['class'] }}</div>
                                        <div style="font-size: 10px;">{{ $entry['subject'] }}</div>
                                        {{-- @if(!empty($entry['room']))
                                            <div style="font-size: 9px; font-style: italic; color: #555;">{{ $entry['room'] }}</div>
                                        @endif --}}
                                    @else
                                        <!-- Check unavailability -->
                                        @php
                                            $blocked = $unavailabilities->where('teacher_id', $teacher->id)
                                                ->where('day_id', $day->id)
                                                ->where('period_id', $period->id)
                                                ->first();
                                        @endphp
                                        @if($blocked)
                                            <div style="color: #999; font-style: italic; font-size: 9px;">
                                                {{ $blocked->reason ?: 'Unavailable' }}
                                            </div>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="margin-top: 10px;">
                <h3 style="border-bottom: 1px solid #000; padding-bottom: 2px; font-size: 12px; text-transform: uppercase;">Workload Summary</h3>
                <table style="width: 100%; font-size: 11px; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid #ccc;">
                            <th style="text-align: left; padding: 3px;">Subject</th>
                            <th style="text-align: left; padding: 3px;">Classes</th>
                            <th style="text-align: right; padding: 3px;">Periods</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workload as $item)
                            <tr style="border-bottom: 1px solid #eee;">
                                <td style="padding: 3px;">{{ $item['subject'] }}</td>
                                <td style="padding: 3px; color: #555;">{{ $item['classes'] }}</td>
                                <td style="padding: 3px; text-align: right; font-weight: bold;">{{ $item['count'] }}</td>
                            </tr>
                        @endforeach
                        <tr style="background: #f9f9f9; font-weight: bold; border-top: 1px solid #000;">
                            <td style="padding: 3px;">Total Weekly Load</td>
                            <td></td>
                            <td style="padding: 3px; text-align: right;">{{ $workload->sum('count') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="margin-top: 30px; padding-top: 10px; border-top: 1px solid #ccc; display: flex; justify-content: space-between; font-size: 10px;">
                <div style="float: left; width: 200px;">
                    <br><br>
                    <div style="border-top: 1px solid #000;"></div>
                    Principal's Signature
                </div>
                <div style="float: right; width: 200px; text-align: right;">
                    <br><br>
                    <div style="border-top: 1px solid #000;"></div>
                    Teacher's Signature
                </div>
                <div style="clear: both;"></div>
            </div>
            
            <div style="text-align: center; font-size: 9px; color: #aaa; margin-top: 10px;">
                Generated on {{ date('Y-m-d H:i:s') }}
            </div>
        </div>
    @endforeach

    <script>
        window.onload = function() {
            window.print();
        }
    </script>
</body>
</html>
