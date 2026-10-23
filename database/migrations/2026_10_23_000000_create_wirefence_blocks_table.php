<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per address: what gave it away the last time, how many times it has been blocked
     * and until when. The cache answers each request; this is the record behind it.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('wirefence_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->unique();
            $table->string('signal', 32);
            $table->string('component')->nullable();
            $table->string('target')->nullable();
            $table->unsignedInteger('strikes')->default(1);
            $table->timestamp('blocked_until')->index();
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('wirefence_blocks');
    }
};
