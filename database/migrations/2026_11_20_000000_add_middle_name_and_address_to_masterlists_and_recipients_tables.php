<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masterlists', function (Blueprint $table) {
            $table->string('middle_name')->nullable()->after('first_name');
            $table->json('address')->nullable()->after('last_name');
        });

        Schema::table('recipients', function (Blueprint $table) {
            $table->string('middle_name')->nullable()->after('first_name');
            $table->json('address')->nullable()->after('last_name');
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropColumn(['address', 'middle_name']);
        });

        Schema::table('masterlists', function (Blueprint $table) {
            $table->dropColumn(['address', 'middle_name']);
        });
    }
};
