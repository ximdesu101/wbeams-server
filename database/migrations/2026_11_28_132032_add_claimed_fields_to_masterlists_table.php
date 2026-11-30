<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('masterlists', function (Blueprint $table) {
            $table->timestamp('claimed_at')->nullable()->after('address');
            $table->foreignId('registered_recipient_id')
                ->nullable()
                ->after('claimed_at')
                ->constrained('recipients')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('masterlists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_recipient_id');
            $table->dropColumn('claimed_at');
        });
    }
};
