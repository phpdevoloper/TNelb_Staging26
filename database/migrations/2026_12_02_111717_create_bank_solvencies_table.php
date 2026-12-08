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
        Schema::create('mst_bank_solvency', function (Blueprint $table) {
            $table->id();
            $table->integer('amount');
            $table->string('updated_by',20);
            $table->string('ipaddress',20);
            $table->smallInteger('status');

            $table->string('form_name',20)->nullable();
            $table->string('lic_name',20)->nullable();
            $table->string('appl_type',20)->nullable();
            $table->timestamps();
        });
    }
// php artisan migrate --path=database\migrations\2026_12_02_111717_create_bank_solvencies_table.php
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bank_solvencies');
    }
};
