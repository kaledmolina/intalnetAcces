<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('cascade');
            $table->string('sede', 64)->nullable();
            $table->date('date');
            $table->string('name', 120);
            $table->timestamps();

            $table->index(['date', 'sede']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
