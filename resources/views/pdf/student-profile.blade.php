<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Student Profile - {{ $student->full_name }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 14px;
            color: #333;
            line-height: 1.5;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #2c5f2d;
            padding-bottom: 20px;
        }
        .logo {
            max-width: 80px;
            max-height: 80px;
            margin-bottom: 10px;
        }
        .school-name {
            font-size: 24px;
            font-weight: bold;
            color: #2c5f2d;
            margin: 0;
            text-transform: uppercase;
        }
        .report-title {
            font-size: 18px;
            font-weight: bold;
            margin-top: 5px;
            color: #555;
        }
        .profile-container {
            width: 100%;
            margin-bottom: 20px;
        }
        .photo-section {
            width: 150px;
            float: right;
            text-align: center;
            margin-left: 20px;
        }
        .student-photo {
            width: 140px;
            height: 140px;
            object-fit: cover;
            border: 4px solid #eee;
            border-radius: 5px;
        }
        .main-info {
            float: left;
            width: 60%;
        }
        .info-row {
            margin-bottom: 8px;
        }
        .label {
            font-weight: bold;
            width: 140px;
            display: inline-block;
            color: #555;
        }
        .value {
            display: inline-block;
            color: #000;
        }
        .clear {
            clear: both;
        }
        .section-title {
            background-color: #f0fdf4;
            color: #2c5f2d;
            padding: 8px 10px;
            font-weight: bold;
            border-left: 4px solid #2c5f2d;
            margin-top: 25px;
            margin-bottom: 15px;
            font-size: 15px;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            background-color: #dcfce7;
            color: #166534;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 30px;
            text-align: center;
            font-size: 10px;
            color: #888;
            border-top: 1px solid #eee;
            padding-top: 10px;
        }
    </style>
</head>
<body>
    <div class="header">
        @if($logoBase64)
            <img src="data:image/png;base64,{{ $logoBase64 }}" class="logo" alt="School Logo">
        @endif
        <h1 class="school-name">{{ $schoolName }}</h1>
        <div class="report-title">Student Profile Record</div>
    </div>

    <div class="profile-container">
        <div class="photo-section">
            @if($studentPhotoBase64)
                <img src="data:image/png;base64,{{ $studentPhotoBase64 }}" class="student-photo" alt="Student Photo">
            @else
                <div class="student-photo" style="background: #f3f3f3; padding-top: 50px; text-align: center; font-size: 40px; color: #ccc;">
                    {{ substr($student->full_name, 0, 1) }}
                </div>
            @endif
            <div style="margin-top: 10px; font-weight: bold; font-size: 12px; color: #666;">
                {{ $student->index_number }}
            </div>
            <div class="status-badge" style="margin-top: 5px;">
                {{ $student->status }}
            </div>
        </div>

        <div class="main-info">
            <div class="info-row">
                <span class="label">Full Name:</span>
                <span class="value" style="font-size: 16px; font-weight: bold;">{{ $student->full_name }}</span>
            </div>
            <div class="info-row">
                <span class="label">Index Number:</span>
                <span class="value">{{ $student->index_number }}</span>
            </div>
            <div class="info-row">
                <span class="label">Current Grade:</span>
                <span class="value">Grade {{ $student->grade }} - {{ $student->class ?? 'N/A' }}</span>
            </div>
            <div class="info-row">
                <span class="label">Admission Date:</span>
                <span class="value">{{ $student->admission_date ? date('d M, Y', strtotime($student->admission_date)) : '-' }}</span>
            </div>
            <div class="info-row">
                <span class="label">Date of Birth:</span>
                <span class="value">{{ $student->dob ? date('d M, Y', strtotime($student->dob)) : '-' }}</span>
            </div>
            <div class="info-row">
                <span class="label">Age:</span>
                <span class="value">{{ $age !== null ? $age . ' Years' : '-' }}</span>
            </div>
            <div class="info-row">
                <span class="label">Gender:</span>
                <span class="value">{{ $student->gender ?? '-' }}</span>
            </div>
        </div>
    </div>

    <div class="clear"></div>

    <div class="section-title">Contact Information</div>
    <div style="padding-left: 10px;">
        <div class="info-row">
            <span class="label">Guardian Name:</span>
            <span class="value">{{ $student->guardian_name ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="label">Phone Number:</span>
            <span class="value">{{ $student->contact_number ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="label">Email Address:</span>
            <span class="value">{{ $student->parent_email ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="label">Address:</span>
            <br>
            <span class="value" style="padding-left: 140px; display: block; margin-top: -20px;">
                {{ $student->address ?? '-' }}
            </span>
        </div>
    </div>

    @if($student->status === 'Left')
        <div class="section-title" style="border-color: #dc2626; color: #dc2626; background: #fef2f2;">Leaving Information</div>
        <div style="padding-left: 10px;">
            <div class="info-row">
                <span class="label">Leaving Date:</span>
                <span class="value">{{ $student->leaving_date }}</span>
            </div>
            <div class="info-row">
                <span class="label">Reason:</span>
                <span class="value">{{ $student->leaving_reason }}</span>
            </div>
        </div>
    @endif

    <div class="footer">
        Generated on {{ date('Y-m-d H:i') }} | School Management System
    </div>
</body>
</html>
