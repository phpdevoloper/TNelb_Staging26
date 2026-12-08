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
       Schema::create('user_login_trial_tbl', function (Blueprint $table) {
            $table->id();

            $table->string('mobile', 10)->unique();
            $table->date('dob');

            // Store hashed OTP, not plain OTP
            $table->string('otp', 64)->nullable();

            $table->unsignedInteger('failed_attempts')->default(0);

            $table->timestamp('otp_expires_at')->nullable();
            $table->timestamp('blocked_until')->nullable();
            $table->timestamp('verified_at')->nullable();

            $table->timestamps();
        });
    }

    // php artisan migrate --path=database\migrations\2026_11_27_125539_create_user_login_trial_tbl.php

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_login_trial_tbl');
    }
};
