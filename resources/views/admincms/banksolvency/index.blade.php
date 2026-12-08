@include('admincms.include.top')
@include('admincms.include.header')
@include('admincms.include.navbar')
<style>
    h4,
    h5 {
        color: #000;
    }

    .modal-title {
        color: #000;
    }

    table th {
        text-align: center;
    }


    .switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 34px;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        -webkit-transition: .4s;
        transition: .4s;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 26px;
        width: 26px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        -webkit-transition: .4s;
        transition: .4s;
    }

    input:checked+.slider {
        background-color: #2196F3;
    }

    input:focus+.slider {
        box-shadow: 0 0 1px #2196F3;
    }

    input:checked+.slider:before {
        -webkit-transform: translateX(26px);
        -ms-transform: translateX(26px);
        transform: translateX(26px);
    }

    /* Rounded sliders */
    .slider.round {
        border-radius: 34px;
    }

    .slider.round:before {
        border-radius: 50%;
    }
</style>
<div id="content" class="main-content">
    <div class="layout-px-spacing">

        <div class="middle-content container-xxl p-0">
            <!--  BEGIN BREADCRUMBS  -->
            <div class="secondary-nav">
                <div class="breadcrumbs-container" data-page-heading="Analytics">
                    <header class="header navbar navbar-expand-sm">
                        <a href="#" class="btn-toggle sidebarCollapse" data-placement="bottom">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-menu">
                                <line x1="3" y1="12" x2="21" y2="12"></line>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                                <line x1="3" y1="18" x2="21" y2="18"></line>
                            </svg>
                        </a>
                        <div class="d-flex breadcrumb-content">
                            <div class="page-header">

                                <div class="page-title">
                                </div>

                                <nav class="breadcrumb-style-one" aria-label="breadcrumb">
                                    <ol class="breadcrumb">
                                        <li class="breadcrumb-item"><a href="#">Content Management System for TNELB</a></li>

                                    </ol>
                                </nav>

                            </div>
                        </div>

                    </header>
                </div>
            </div>
            <!--  END BREADCRUMBS  -->

            <div class="row layout-top-spacing dashboard">
               

                <div id="tableCustomBasic" class="col-lg-12 col-12 layout-spacing">
                    <div class="statbox widget  box-shadow ">
                        <div class="widget-header">
                            <div class="row mt-2">
                                <div class="col-xl-12 col-md-12 col-sm-12 col-12">
                                    <h4 class="text-dark card-title">Master Bank Solvency Management Console </h4>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>


            </div>


                <div class="row pad-10">

                    <div id="flLoginForm" class="col-lg-12 layout-spacing">
                        <div class="statbox widget ">
                          
                            <div class="widget-content widget-content-area">
                                <form class="row g-3 pd-20" id="bankSolvencyForm">
                                    <div class="col-md-6">
                                        <label for="inputEmail4" class="form-label f-w-bold">Bank Solvency Amount For All Licence</label>
                                        
                                        <input type="hidden" name="updated_by" value="Super Admin">

                                            <input type="text"
                                                id="banksolvency"
                                                class="form-control"
                                                name="banksolvency"
                                                inputmode="decimal"
                                                maxlength="15"
                                                pattern="[0-9]+(\.[0-9]{1,2})?"
                                                placeholder="Enter amount"
                                                value="{{ $banksolvency->amount ?? '' }}"
                                                oninput="this.value = this.value.replace(/[^0-9.]/g, '').replace(/(\..*)\./g, '$1').slice(0, 15);">

                                    </div>
                                    
                                 
                                    
                                    <div class="col-12">
                                        <button type="button" class="btn btn-light _effect--ripple waves-effect waves-light">Cancel</button>
                                        <button type="submit" class="btn btn-primary _effect--ripple waves-effect waves-light">Update</button>
                                    </div>
                                </form>


                            </div>
                        </div>
                    </div>

                </div>


            </div>

        </div>

    </div>


@include('admincms.include.footer');
