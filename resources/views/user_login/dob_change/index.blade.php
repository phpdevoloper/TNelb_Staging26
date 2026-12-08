@include('include.header')
<!-- About section -->

<style>
    hr {
        margin-top: 2px;
        margin-bottom: 5px;
        border: 0;
        border-top: 1px solid rgba(0, 0, 0, .1);
    }

    .form-group {
        margin-bottom: 0px;
    }

    #success {
        background: green;
    }

    #error {
        background: red;
    }

    #warning {
        background: coral;
    }

    #info {
        background: cornflowerblue;
    }

    #question {
        background: grey;
    }

    /* .swal2-popup.swal2-modal.swal2-show {
        width: 100%;
    } */

    .swal2-popup li {
        font-size: 15px;
        margin-bottom: 8px;
    }


    .swal2-popup li {
        font-size: 15px;
        margin-bottom: 8px;
    }

    .swal2-popup li ul {
        margin-left: 15px;
    }

    #license_date_change .is-invalid {
        border-color: #dc3545;
    }

    #license_date_change .field-error {
        display: block;
        min-height: 18px;
        font-size: 13px;
        margin-top: 4px;
    }
</style>

<section class="">
    <div class="container">
        <ul id="breadcrumb">
            <li><a href="{{ route('dashboard') }}"><span class="fa fa-home"> </span> Dashboard</a></li>
            <li><a href="#"><span class=" fa fa-info-circle"> </span> License Date Change</a></li>

        </ul>
    </div>
</section>
<section class="apply-form">
    <div class="auto-container">
        <div class="wrapper-box">
            <div class="row">
           


                <div class="col-lg-12 col-12">
                    <div class="apply-card apply-card-info" data-select2-id="14">
                        <div class="apply-card-header" style="background-color: #70c6ef  !important;">
                            <div class="row">
                                <div class="col-6 col-lg-8">
                                    <h5 class="card-title_apply text-black text-left"> Register Date of birth change 
                                    </h5>
                                </div>



                            </div>

                        </div>
                        <div class="apply-card-body">

                            <form id="dob_change_update" enctype="multipart/form-data">
                                @csrf

                                <div class="row align-items-center">

                                    <div class="col-md-4 mb-3">
                                        <label for="license_number" class="form-label">select User</label>

                                        <select class="form-control" name="user_name" id="user_name">
                                            <option value="">Select User Detail</option>

                                            @foreach ($registers as $lic)
                                                <option value="{{ $lic->mobile }}"
                                                    >
                                                    {{ $lic->mobile }} || {{ $lic->first_name }} {{ $lic->last_name }} 
                                                </option>
                                            @endforeach
                                        </select>

                                        <span class="error text-danger field-error" id="user_name_error"></span>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label for="expiry" class="form-label">Date of Birth</label>

                                        <input type="date" class="form-control" name="dob" id="dob">

                                        <span class="error text-danger field-error" id="dob_error"></span>
                                    </div>

                                </div>

                                <div class="text-center mt-4">
                                    <button type="submit" class="btn btn-success px-4 py-2">
                                        Save D.O.B
                                    </button>
                                </div>
                            </form>

                        </div>
                    </div>
                </div>

                
            </div>
        </div>
    </div>
</section>

<div id="draftModal" class="overlay-bg" style="display: none;">
    <div class="otp-modal">
        <h5>Your Application Details Saved Successfully</h5>
        <br>
        <button onclick="closeDraftModal()">OK</button>
    </div>
</div>

</div>

<footer class="main-footer">

    @include('include.footer')
    <script>
   
$(document).ready(function () {

    // Fetch existing DOB when user is selected
    $('#user_name').on('change', function () {

        let user_name = $(this).val();

        $('#dob').val('');

        if (user_name === '') {
            return;
        }

        $.ajax({
            url: "{{ route('get.user.dob') }}",
            type: "GET",
            data: {
                user_name: user_name
            },
            success: function (response) {

                if (response.success) {
                    $('#dob').val(response.dob);
                } else {
                    alert(response.message);
                }
            },
            error: function (xhr) {
                console.log(xhr.responseText);
                alert('Unable to fetch Date of Birth');
            }
        });

    });


    // Update DOB when form is submitted
    $('#dob_change_update').on('submit', function (e) {

        e.preventDefault();

        let formData = new FormData(this);

        $.ajax({
            url: "{{ route('update.user.dob') }}",
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,

            success: function (response) {

                if (response.success) {
                    alert(response.message);
                }

            },

            error: function (xhr) {

                if (xhr.status === 422) {

                    let errors = xhr.responseJSON.errors;

                    $('.field-error').text('');

                    $.each(errors, function (key, value) {

                        $('#' + key + '_error').text(value[0]);

                    });

                } else {
                    console.log(xhr.responseText);
                    alert('Unable to update Date of Birth');
                }

            }
        });

    });

});

</script>
