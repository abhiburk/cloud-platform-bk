<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usage_records', fn (Blueprint $t) => $t->string('delivery_error', 1000)->nullable());
    }

    public function down(): void
    {
        Schema::table('usage_records', fn (Blueprint $t) => $t->dropColumn('delivery_error'));
    }
};
