<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('contact_number', 30)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->text('residential_address')->nullable();
            $table->date('birth_date')->nullable();
            $table->enum('sex', ['male', 'female'])->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn(['contact_number', 'contact_email', 'residential_address', 'birth_date', 'sex']);
        });
    }
};
