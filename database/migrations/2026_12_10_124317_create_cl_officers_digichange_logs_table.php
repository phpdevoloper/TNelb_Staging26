<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('cl_officers_digichange_logs', function (Blueprint $table) {
            $table->id();
            $table->string('application_id', 255);
            $table->string('license_number', 255)->nullable();
            $table->date('old_valid_from');
            $table->date('old_date_ofissue');
            $table->date('old_valid_to');
            $table->date('dateof_issue');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('lic_status', 5);
            $table->string('license_type', 100);
            $table->smallInteger('processed_by');

            $table->char('appl_type', 5)->nullable();
            $table->timestamps();
        });
    }
// php artisan migrate --path=database\migrations\2026_12_10_124317_create_cl_officers_digichange_logs_table.php
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('cl_officers_digichange_logs');
    }
};
