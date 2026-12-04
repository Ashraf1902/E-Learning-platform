<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            // Empty / null means the quiz has no time limit.
            $table->unsignedInteger('duration_minutes')->nullable()->after('pass_score');
        });

        Schema::table('questions', function (Blueprint $table) {
            // Used by the "photo question" types (image_mcq / image_written).
            $table->string('image_path')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });
    }
};
