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
      Schema::create('tnelb_sms_tbl', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->integer('templ_id')->unique();
            $table->text('templ_msg');
            $table->char('status', 1)->default('A');
            $table->smallInteger('flag')->nullable();
            

            $table->timestamps();
        });
    }
// php artisan migrate --path=database\migrations\2026_11_25_114726_create_tnelb_sms_tbls_table.php
// php artisan migrate:rollback --path=database/migrations/2026_11_25_114726_create_tnelb_sms_tbls_table.php --step=1
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tnelb_sms_tbl');
    }
};
