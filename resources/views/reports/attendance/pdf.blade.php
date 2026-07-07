<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f2f2f2;
            font-weight: bold;
        }

        th,
        td {
            border: 1px solid #000;
            padding: 6px;
            text-align: left;
        }

        .header {
            margin-bottom: 15px;
        }

        .logo {
            float: left;
        }

        .title {
            text-align: right;
        }

        .clearfix {
            clear: both;
        }

        .footer {
            position: fixed;
            bottom: 20px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 10px;
        }
    </style>
</head>

<body>

    {{-- HEADER --}}
    <div class="header">
        <div class="logo">
            <img src="{{ public_path('assets/images/company-logo.png') }}" height="60">
        </div>

        <div class="title">
            <h3>Attendance Report</h3>
            <p>{{ now()->format('d M Y') }}</p>
        </div>

        <div class="clearfix"></div>
    </div>

    <div style="margin-bottom:10px;">
        <strong>Batch :</strong> {{ $batchName ?? 'All Batches' }}
        &nbsp;&nbsp;&nbsp;&nbsp;
        <strong>Course :</strong> {{ $courseName ?? 'All Courses' }}
    </div>

    <table>
        <thead>
            <tr>
                <th>Trainer</th>
                <th>Learner</th>
                <th>Session</th>
                <th>Date</th>
                <th>Attendance</th>
                <th>LE</th>
                <th>EE</th>
            </tr>
        </thead>

        <tbody>
        <tbody>

            @forelse($summaries as $index => $s)
                @php
                    $avgScore = !empty($s['avg_score']) ? round(($s['avg_score'] / 5) * 100) . '%' : '-';
                @endphp

                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $s['batch'] ?? '-' }}</td>
                    <td>{{ $s['learner'] ?? '-' }}</td>
                    <td>{{ $s['trainer'] ?? '-' }}</td>
                    <td>{{ !empty($s['type']) ? ucfirst($s['type']) : '-' }}</td>
                    <td>{{ $s['categories'] ?? '-' }}</td>
                    <td>{{ $avgScore }}</td>
                    <td>{{ $s['date'] ?? '-' }}</td>
                </tr>

            @empty

                <tr>
                    <td colspan="8" style="text-align:center;">No records found</td>
                </tr>
            @endforelse

        </tbody>
        </tbody>
    </table>

    <div class="footer">
        © {{ date('Y') }} UNI Business Solutions
    </div>

</body>

</html>
