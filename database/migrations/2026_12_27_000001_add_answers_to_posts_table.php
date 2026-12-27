<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('filamentblog.tables.prefix') . 'posts', function (Blueprint $table) {
            $table->text('short_answer')->nullable();
            $table->json('faq')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config('filamentblog.tables.prefix') . 'posts', function (Blueprint $table) {
            $table->dropColumn(['short_answer', 'faq']);
        });
    }
};
