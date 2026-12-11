<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>TNELB Certificate Verification</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f6fa;
            margin: 0;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 950px;
            margin: 25px auto;
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 3px 15px rgba(0, 0, 0, 0.08);
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #dce4ee;
            padding-bottom: 18px;
            margin-bottom: 25px;
        }

        .header h2 {
            color: #003366;
            margin-bottom: 8px;
        }

        .header p {
            margin: 5px;
            color: #666;
        }

        .status {
            text-align: center;
            margin: 20px 0;
        }

        .status span {
            display: inline-block;
            padding: 10px 30px;
            border-radius: 25px;
            font-size: 17px;
            font-weight: bold;
        }

        .active {
            background: #e2f7e9;
            color: #16803c;
            border: 1px solid #a9dfb9;
        }

        .inactive {
            background: #fde8e8;
            color: #c62828;
            border: 1px solid #f0b4b4;
        }

        h3 {
            color: #003366;
            border-bottom: 1px solid #ddd;
            padding-bottom: 10px;
            margin-top: 25px;
        }

        .details-table,
        .history-table {
            width: 100%;
            border-collapse: collapse;
        }

        .details-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #eee;
        }

        .details-table td:first-child {
            font-weight: bold;
            width: 35%;
            color: #444;
        }

        .history-table th,
        .history-table td {
            padding: 12px 8px;
            border: 1px solid #ddd;
            text-align: center;
        }

        .history-table th {
            background: #003366;
            color: white;
        }

        .history-table tr:nth-child(even) {
            background: #f7f9fc;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #ddd;
            color: #777;
            font-size: 13px;
        }

        @media(max-width: 600px) {
            body {
                padding: 8px;
            }

            .container {
                padding: 15px;
                margin: 10px auto;
            }

            .details-table td {
                padding: 9px 5px;
                font-size: 13px;
            }

            .history-table {
                font-size: 12px;
            }

            .history-table th,
            .history-table td {
                padding: 8px 4px;
            }
        }
    </style>
</head>

<body>

    <div class="container">

        <div class="header">
            <h2>GOVERNMENT OF TAMIL NADU</h2>
            <h3>TAMIL NADU ELECTRICAL LICENCING BOARD</h3>
            <p>Thiru Vi. Ka. Industrial Estate, Guindy, Chennai - 600 032.</p>
            <h3>{{ $licenceName->licence_name ?? '-' }}</h3>
            <p>Certificate Verification</p>
        </div>

        <!-- STATUS -->
        <div class="status">
            <span class="{{ $isActive ? 'active' : 'inactive' }}">
                {{ $status }}
            </span>
        </div>

        <!-- CERTIFICATE DETAILS -->
        <h3>Certificate Details</h3>

        <table class="details-table">
            <tr>
                <td>Certificate Number</td>
                <td>{{ $applicant->license_number ?? '-' }}</td>
            </tr>

            <tr>
                <td>Applicant Name</td>
                <td>{{ $applicant->name ?? '-' }}</td>
            </tr>

            <tr>
                <td>Father / Husband Name</td>
                <td>{{ $applicant->fathers_name ?? '-' }}</td>
            </tr>

            <tr>
                <td>Date of Birth</td>
                <td>
                    {{ !empty($applicant->d_o_b) ? \Carbon\Carbon::parse($applicant->d_o_b)->format('d-m-Y') : '-' }}
                </td>
            </tr>

            <tr>
                <td>Application Type</td>
                <td>{{ $applicationType }}</td>
            </tr>

            <tr>
                <td>Date of First Issue</td>
                <td>
                    {{ !empty($applicant->issued_at) ? \Carbon\Carbon::parse($applicant->issued_at)->format('d-m-Y') : '-' }}
                </td>
            </tr>

            <tr>
                <td>Validity From</td>
                <td>
                    {{ !empty($applicant->issued_from) ? \Carbon\Carbon::parse($applicant->issued_from)->format('d-m-Y') : '-' }}
                </td>
            </tr>

            <tr>
                <td>Validity To</td>
                <td>
                    {{ !empty($applicant->expires_at) ? \Carbon\Carbon::parse($applicant->expires_at)->format('d-m-Y') : '-' }}
                </td>
            </tr>

            <tr>
                <td>Address</td>
                <td>{{ $applicant->applicants_address ?? '-' }}</td>
            </tr>

            <tr>
                <td>Certificate Status</td>
                <td>
                    <strong style="color: {{ $isActive ? 'green' : 'red' }}">
                        {{ $status }}
                    </strong>
                </td>
            </tr>
        </table>

        <!-- CERTIFICATE HISTORY -->
        <h3>Issued Certificates History</h3>

        <div style="overflow-x:auto;">
            <table class="history-table">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th>Certificate Number</th>
                        <th>Application Type</th>
                        <th>Date of Issue</th>
                        <th>Expires On</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($certificateList as $index => $certificate)
                        @php
                            $historyActive =
                                !empty($certificate->expires_at) &&
                                \Carbon\Carbon::parse($certificate->expires_at)
                                    ->startOfDay()
                                    ->greaterThanOrEqualTo(today());

                            $historyType = match ($certificate->appl_type) {
                                'N' => 'New',
                                'R' => 'Renewal',
                                'D' => 'Digitization',
                                default => 'Alteration',
                            };
                        @endphp

                        <tr>
                            <td>{{ $index + 1 }}</td>

                            <td>{{ $certificate->license_number }}</td>

                            <td>{{ $historyType }}</td>

                            <td>
                                {{ !empty($certificate->issued_at) ? \Carbon\Carbon::parse($certificate->issued_at)->format('d-m-Y') : '-' }}
                            </td>

                            <td>
                                {{ !empty($certificate->expires_at) ? \Carbon\Carbon::parse($certificate->expires_at)->format('d-m-Y') : '-' }}
                            </td>

                            <td>
                                <strong style="color: {{ $historyActive ? 'green' : 'red' }}">
                                    {{ $historyActive ? 'Active' : 'Inactive' }}
                                </strong>
                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="6">No certificate history available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="footer">
            <p><strong>TNELB | Tamil Nadu</strong></p>
            <p>This certificate verification information is provided by the Tamil Nadu Electrical Licencing Board.</p>
        </div>

    </div>

</body>

</html>
