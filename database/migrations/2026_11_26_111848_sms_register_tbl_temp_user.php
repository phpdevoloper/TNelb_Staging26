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
        Schema::create('sms_register_tbl_temp_user', function (Blueprint $table) {
            $table->id();
            $table->string('mobile', 10)->index();
            $table->string('otp', 6);
            $table->timestamp('otp_expiry');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('blocked_until')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    // php artisan migrate --path=database\migrations\2026_11_26_111848_sms_register_tbl_temp_user.php

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
};
