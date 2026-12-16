
<!DOCTYPE html>
<html>
<head>
    <title>Contractor Licence Verification - TNELB</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 1100px;
            margin: auto;
            background: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
        }

        .header {
            text-align: center;
          
        }

        .header h2 {
            color: #174c35;
            margin: 5px;
        }

        .header p {
            margin: 5px;
        }

        .verified {
            color: #168344;
            font-weight: bold;
            font-size: 14px;
        }

        .section-title {
            background: #174c35;
            color: white;
            padding: 11px;
            margin-top: 25px;
            border-radius: 4px;
        }

        .details {
            width: 100%;
            border-collapse: collapse;
        }

        .details td {
            padding: 11px;
            border-bottom: 1px solid #eee;
        }

        .details td:first-child {
            width: 35%;
            font-weight: bold;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table.staff {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .staff th, .staff td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: center;
            white-space: nowrap;
        }

        .staff th {
            background: #edf2ef;
        }

        .no-data {
            text-align: center;
            padding: 15px;
            color: #777;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #ddd;
            color: #777;
            font-size: 13px;
        }

        .print-btn {
            background: #174c35;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            float: right;
        }

        .text-info{
            font-weight: 600;
            color: #2681f5;
        }
        .text-right{
            text-align: right;
        }

        .status-badge {
                display: inline-block;
                padding: 5px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: bold;
            }

            .status-badge.active {
                background: #d4edda;
                color: #155724;
            }

            .status-badge.inactive {
                background: #f8d7da;
                color: #721c24;
            }

        @media print {
            body {
                background: white;
                padding: 0;
            }

            .container {
                box-shadow: none;
            }

            .print-btn {
                display: none;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <button class="print-btn" style="display: none;" onclick="window.print()">Print</button>

    <div class="header">
        {{-- <h2>GOVERNMENT OF TAMIL NADU</h2> --}}
        <h2>ELECTRICAL LICENCING BOARD</h2>
        <p>Thiru.Vi.Ka. Industrial Estate, Guindy, Chennai - 600 032.</p>
{{-- ({{ strtoupper($appl_txt) }}) --}}
         <h3 class="section-title">Contractor Licence Details</h3>

       
    </div>

    

    <table class="details">
       

        <tr>
            <td>Licence Number</td>
            <td>{{ $applicant->license_number }} - 
                            @if($applicant->status == 'Active')
                                <span class="status-badge active">Active</span>
                            @else
                                <span class="status-badge inactive">Inactive</span>
                            @endif
                <span class="text text-info text-right"> Reason : {{ $applicant->approve_reason }}</span>
            </td>
        </tr>

          <tr>
            <td>Name of the Licence </td>
            <td>{{ strtoupper($grade_name_txt) }}</td>
        </tr>

        {{-- <tr>
            <td>Date of Issue</td>
            <td>{{ !empty($applicant->dateof_issue) ? format_date($applicant->dateof_issue) : '-' }}</td>
        </tr> --}}

        <tr>
            <td> @if($appltype == 'D')
                    Validity UpTo
                @else
                  Validity
                @endif
                
                
            
            </td>
            <td>
                @if($appltype == 'D')
                    {{ !empty($applicant->valid_to) ? format_date($applicant->valid_to) : '-' }}
                @else
                    {{ !empty($applicant->valid_from) ? format_date($applicant->valid_from) : '-' }}
                    To
                    {{ !empty($applicant->valid_to) ? format_date($applicant->valid_to) : '-' }}
                @endif
            </td>
        </tr>

        <tr>
            <td>Applicant Name</td>
            <td>{{ strtoupper($applicant->name ?? '-') }}</td>
        </tr>

        

        <tr>
            <td>Proprietor / Partner / Director</td>
            <td>
                @forelse($proprietors as $name)
                    {{ strtoupper($name) }}<br>
                @empty
                    -
                @endforelse
            </td>
        </tr>
    </table>


    {{-- QC STAFF --}}

    <h3 class="section-title">QC / QSC Staff Details</h3>

    <div class="table-responsive">
        <table class="staff">
            <thead>
                <tr>
                    <th>S.No</th>
                    <th>Staff Category</th>
                    <th>Certificate Number</th>
                    <th>Date of First Issue</th>
                    <th>Validity From</th>
                    <th>Validity To</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>
                @forelse($QCstaffDetails as $i => $staff)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ strtoupper($staff->staff_category) }}</td>
                        <td>{{ $staff->staff_cc_no ?? '-' }}</td>
                        <td>{{ !empty($staff->staff_cc_first_issue) ? format_date($staff->staff_cc_first_issue) : '-' }}</td>
                        <td>{{ !empty($staff->staff_cc_validity_from) ? format_date($staff->staff_cc_validity_from) : '-' }}</td>
                        <td>{{ !empty($staff->staff_cc_validity_to) ? format_date($staff->staff_cc_validity_to) : '-' }}</td>
                        <td>@if($staff->staff_status == 'A')
                                <span class="status-badge active">Active</span>
                            @else
                                <span class="status-badge inactive">Inactive</span>
                            @endif</td>

                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="no-data">No Staff Details Available</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Licence Details------------- --}}

    <h3 class="section-title">Licence History - {{ strtoupper($applicant->license_number ?? '-') }}</h3>

    <div class="table-responsive">
        <table class="staff">
            <thead>
                <tr>
                    <th>S.No</th>
                    <th>Application ID</th>
                    <th>Date of First Issue</th>
                    <th>Validity From</th>
                    <th>Validity To</th>
                    <th>Status</th>
                    <th>Reason</th>
                </tr>
            </thead>

            <tbody>
                @forelse($licencehistory as $i => $licence)
                    <tr>
                        <td>{{ $i + 1 }}</td>

                        <td>{{ $licence->application_id ?? '-' }}</td>

                        <td>
                            {{ !empty($licence->dateof_issue) ? format_date($licence->dateof_issue) : '-' }}
                        </td>

                        <td>
                            {{ !empty($licence->valid_from) ? format_date($licence->valid_from) : '-' }}
                        </td>

                        <td>
                            {{ !empty($licence->valid_to) ? format_date($licence->valid_to) : '-' }}
                        </td>

                        <td>
                            @if($licence->status == 'Active')
                                <span class="status-badge active">Active</span>
                            @else
                                <span class="status-badge inactive">Inactive</span>
                            @endif
                        </td>
                        <td>
                          <span class="text text-info"> {{ $applicant->approve_reason ?? '-' }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="no-data">
                            No Licence History Available
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>


   
    <div class="footer">
        <p><strong>TNELB - Licence Verification | {{ date('d-m-Y') }}</strong></p>
        
        <p>
            This licence verification information is provided
            by the TamilNadu Electrical Licencing Board.
        </p>
       
    </div>
</div>

</body>
</html>
