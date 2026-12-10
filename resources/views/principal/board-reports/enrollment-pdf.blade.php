<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1a1a1a; font-size: 13px; }
        .header { text-align: center; border-bottom: 3px solid #1F573D; padding-bottom: 16px; margin-bottom: 24px; }
        .header h1 { margin: 0; color: #1F573D; font-size: 20px; }
        .title { text-align: center; font-size: 18px; font-weight: bold; margin: 24px 0; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px; text-align: left; font-size: 13px; }
        .footer { margin-top: 40px; font-size: 10px; color: #999; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <img src="{{ \App\Services\SchoolLogo::dataUri() }}" alt="" style="height: 56px; margin-bottom: 6px;">
        <h1>{{ \App\Support\SchoolProfile::current()->nameEn() }}</h1>
        <p>School Board Report</p>
    </div>
    <div class="title">Enrollment Summary — {{ now()->format('F Y') }}</div>
    <table>
        <thead><tr><th>Department</th><th>Students</th><th>New this year</th></tr></thead>
        <tbody>
            @foreach ($enrollment as $row)
                <tr><td>{{ $row->department }}</td><td>{{ $row->total }}</td><td>+{{ $row->newThisYear }}</td></tr>
            @endforeach
            <tr><td><strong>Total</strong></td><td><strong>{{ $total }}</strong></td><td></td></tr>
        </tbody>
    </table>
    <div class="footer">Generated {{ now()->format('F j, Y \a\t H:i') }} for School Board review.</div>
</body>
</html>
