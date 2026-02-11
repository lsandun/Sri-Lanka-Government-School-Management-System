@props(['teacher', 'timetable', 'workloadSummary', 'days', 'periods'])

<div class="teacher-page" style="page-break-after: always; padding: 20px;">
    <div style="text-align: center; margin-bottom: 20px;">
        <h2 style="margin: 0; text-transform: uppercase;">{{ $teacher->title }} {{ $teacher->full_name }}</h2>
        <p style="margin: 5px 0;">{{ $teacher->designation }} | {{ $teacher->service_grade }}</p>
    </div>

    <table style="width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 20px;">
        <thead>
            <tr>
                <th style="border: 1px solid #000; padding: 5px; background: #f0f0f0; width: 80px;">Time</th>
                @foreach($days as $day)
                    <th style="border: 1px solid #000; padding: 5px; background: #f0f0f0;">{{ $day->name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($periods as $period)
                <tr>
                    <td style="border: 1px solid #000; padding: 5px; text-align: center; font-weight: bold; background: #f9f9f9;">
                        {{ $period->label }}<br>
                        <span style="font-size: 10px; color: #666;">
                            {{ \Carbon\Carbon::parse($period->start_time)->format('H:i') }} - 
                            {{ \Carbon\Carbon::parse($period->end_time)->format('H:i') }}
                        </span>
                    </td>
                    @foreach($days as $day)
                        @php
                            $entry = $timetable->where('day_id', $day->id)->where('period_id', $period->id)->first();
                        @endphp
                        <td style="border: 1px solid #000; padding: 5px; text-align: center; height: 50px; vertical-align: middle;">
                            @if($entry)
                                <div style="font-weight: bold; font-size: 14px;">{{ $entry['class'] }}</div>
                                <div style="font-size: 11px;">{{ $entry['subject'] }}</div>
                                @if(!empty($entry['room']))
                                    <div style="font-size: 10px; font-style: italic; color: #555;">{{ $entry['room'] }}</div>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top: 20px;">
        <h3 style="border-bottom: 1px solid #000; padding-bottom: 5px; font-size: 14px; text-transform: uppercase;">Workload Summary</h3>
        <table style="width: 100%; font-size: 12px; border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 1px solid #ccc;">
                    <th style="text-align: left; padding: 5px;">Subject</th>
                    <th style="text-align: left; padding: 5px;">Classes</th>
                    <th style="text-align: right; padding: 5px;">Periods</th>
                </tr>
            </thead>
            <tbody>
                @foreach($workloadSummary as $item)
                    <tr style="border-bottom: 1px solid #eee;">
                        <td style="padding: 5px;">{{ $item['subject'] }}</td>
                        <td style="padding: 5px; color: #555;">{{ $item['classes'] }}</td>
                        <td style="padding: 5px; text-align: right; font-weight: bold;">{{ $item['count'] }}</td>
                    </tr>
                @endforeach
                <tr style="background: #f9f9f9; font-weight: bold; border-top: 1px solid #000;">
                    <td style="padding: 5px;">Total Weekly Load</td>
                    <td></td>
                    <td style="padding: 5px; text-align: right;">{{ $workloadSummary->sum('count') }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    
    <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #ccc; display: flex; justify-content: space-between; font-size: 12px;">
         <div style="float: left;">
            <div style="border-top: 1px solid #000; width: 150px; margin-bottom: 5px;"></div>
            Principal's Signature
        </div>
        <div style="float: right;">
            <div style="border-top: 1px solid #000; width: 150px; margin-bottom: 5px;"></div>
            Teacher's Signature
        </div>
    </div>
    <div style="clear: both;"></div>
</div>
