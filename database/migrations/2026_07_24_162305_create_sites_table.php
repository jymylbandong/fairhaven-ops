<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('address');
            $table->string('suburb');
            $table->timestamps();

            $table->unique(['client_id', 'address', 'suburb']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sites');
    }
};
