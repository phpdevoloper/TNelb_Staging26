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
     public function up(): void
    {
        Schema::table('user_login_trial_tbl', function (Blueprint $table) {
            $table->dropUnique('user_login_trial_tbl_mobile_unique');

            // Mobile can have multiple history records.
            $table->index('mobile', 'user_login_trial_tbl_mobile_index');
        });
    }

    public function down(): void
    {
        Schema::table('user_login_trial_tbl', function (Blueprint $table) {
            $table->dropIndex('user_login_trial_tbl_mobile_index');

            // This can fail if duplicate mobile records already exist.
            $table->unique('mobile', 'user_login_trial_tbl_mobile_unique');
        });
    }

   // php artisan migrate --path=database\migrations\2026_11_27_185842_remove_unique_mobile_from_user_login_trial_tbl.php
};
