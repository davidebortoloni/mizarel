<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How much text Mizarel gives each person's agent, per day and per tool: the base of the token estimate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('tool', 40);
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedBigInteger('chars')->default(0);
            $table->unique(['user_id', 'day', 'tool']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_usage');
    }
};
