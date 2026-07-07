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
            <h3>Feedback Report</h3>
            <p>{{ now()->format('d M Y') }}</p>
        </div>

        <div class="clearfix"></div>
    </div>

    {{-- FILTER INFO --}}
    <div style="margin-bottom:10px;">
        <strong>Batch :</strong> {{ $batchName ?? 'All Batches' }}
        &nbsp;&nbsp;&nbsp;&nbsp;
        <strong>Type :</strong> {{ $feedbackType ?? 'All' }}
    </div>

    {{-- TABLE --}}
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Batch</th>
                <th>Learner</th>
                <th>Trainer</th>
                <th>Type</th>
                <th>Category</th>
                <th>Score</th>
                <th>Date</th>
            </tr>
        </thead>

        <tbody>
            @forelse($summaries as $index => $s)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $s['batch'] }}</td>
                    <td>{{ $s['learner'] }}</td>
                    <td>{{ $s['trainer'] }}</td>
                    <td>{{ $s['type'] }}</td>
                    <td>{{ $s['categories'] }}</td>
                    <td>{{ $s['avg_score'] }}</td>
                    <td>{{ $s['date'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align:center;">No records found</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- FOOTER --}}
    <div class="footer">
        © {{ date('Y') }} UNI Business Solutions
    </div>

</body>

</html>
