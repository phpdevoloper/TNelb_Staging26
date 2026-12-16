
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>TNELB Certificate Verification</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f3f6fa;
            margin: 0;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 650px;
            margin: 25px auto;
            background: #fff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 3px 15px rgba(0, 0, 0, 0.08);
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #dce4ee;
            padding-bottom: 15px;
            margin-bottom: 25px;
        }

        .header h2 {
            color: #003366;
            font-size: 22px;
            margin: 0;
        }

        .header p {
            color: #777;
            margin: 8px 0 0;
        }

        .applicant-photo {
            text-align: center;
            margin: 20px 0;
        }

        .applicant-photo img {
            width: 135px;
            height: 155px;
            object-fit: cover;
            border: 3px solid #dce4ee;
            border-radius: 8px;
        }

        .applicant-name {
            text-align: center;
            font-size: 23px;
            font-weight: bold;
            color: #003366;
            margin: 15px 0 25px;
        }


        .status span {
                display: inline-block;
                padding: 5px 7px;
                border-radius: 25px;
                font-size: 13px;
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

        .details-table {
            width: 100%;
            border-collapse: collapse;
        }

        .details-table td {
            padding: 13px 10px;
            border-bottom: 1px solid #eee;
            vertical-align: top;
            line-height: 1.5;
        }

        .details-table td:first-child {
            width: 42%;
            font-weight: bold;
            color: #444;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            
            color: #777;
            font-size: 13px;
        }

        @media(max-width: 600px) {
            body {
                padding: 8px;
            }

            .container {
                padding: 18px 12px;
                margin: 10px auto;
            }

            .details-table td {
                padding: 10px 5px;
                font-size: 13px;
            }

            .applicant-name {
                font-size: 20px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <h2>ELECTRICAL LICENCING BOARD</h2>
         <p>Thiru.Vi.Ka. Industrial Estate, Guindy, Chennai - 600 032.</p>
    </div>

    <!-- APPLICANT PHOTO -->
   <div class="applicant-photo">

            @if(!empty($photoPath))
                <img src="{{ $photoPath }}"
                    alt="Applicant Photo"
                    style="width:150px; height:180px; object-fit:cover;"
                    onerror="this.style.display='none';">
            @else
                <div style="color:#888; padding:35px;">
                    Applicant Photo Not Available
                </div>
            @endif

        </div>


    <!-- CERTIFICATE DETAILS -->
    <table class="details-table">

         <tr>
            <td>Name </td>
            <td>
                {{ $applicant->name ?? '-' }}
            </td>
        </tr>

        <tr>
            <td>Date of Birth</td>
            <td>
                {{ !empty($applicant->d_o_b)
                    ? \Carbon\Carbon::parse($applicant->d_o_b)->format('d-m-Y')
                    : '-' }}
            </td>
        </tr>

        <tr>
            <td>Certificate Number</td>
            <td class="status">{{ $applicant->license_number ?? '-' }} <span class="{{ $isActive ? 'active' : 'inactive' }}">
            {{ $status }}
        </span></td>
        </tr>

        <tr>
            <td>Application Type</td>
            <td>{{ $applicationType ?? '-' }}</td>
        </tr>

        {{-- <tr>
            <td>Date of First Issue</td>
            <td>
                {{ !empty($applicant->issued_at)
                    ? \Carbon\Carbon::parse($applicant->issued_at)->format('d-m-Y')
                    : '-' }}
            </td>
        </tr> --}}

        <tr>
            <td>Validity</td>
            <td>
                {{ !empty($applicant->issued_from)
                    ? \Carbon\Carbon::parse($applicant->issued_from)->format('d-m-Y')
                    : '-' }}

                <strong> To </strong>

                {{ !empty($applicant->expires_at)
                    ? \Carbon\Carbon::parse($applicant->expires_at)->format('d-m-Y')
                    : '-' }}
            </td>
        </tr>

        <tr>
            <td>Employment Details</td>

           <td>
            @if(($employment_details->emp_type ?? '') != 'electrical_contractor')
                {{ strtoupper(str_replace('_', ' ', $employment_details->emp_type ?? '-')) }}
                {{ strtoupper(str_replace('_', ' ', $employment_details->org_name ?? '-')) }}
            @else
                {{ strtoupper(str_replace('_', ' ', $employment_details->emp_type ?? '-')) }}
                {{ strtoupper(str_replace('_', ' ', $employment_details->emp_cate ?? '-')) }}
            @endif
        </td>
            
        </tr>

      

    </table>

    <div class="footer">
         <p><strong>TNELB -  Certificate Verification | {{ date('d-m-Y') }}</strong></p>
        <p>
            This certificate verification information is provided
            by the TamilNadu Electrical Licencing Board.
        </p>
       
    </div>

</div>

</body>
</html>
