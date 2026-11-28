<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('system_settings')->insert([
            ['key' => 'site_name', 'value' => 'Wbeams-SJC', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'site_email', 'value' => 'Wbeams@gmail.com', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'site_contact_number', 'value' => '09123456789', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'maintenance_mode', 'value' => '0', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'session_timeout', 'value' => '60', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'max_login_attempts', 'value' => '5', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'login_lockout_seconds', 'value' => '60', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
