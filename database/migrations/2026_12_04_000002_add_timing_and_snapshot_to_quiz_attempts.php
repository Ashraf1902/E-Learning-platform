<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unsignedInteger('attempt_number')->default(1)->after('student_id');
            $table->timestamp('started_at')->nullable()->after('completed_at');
            $table->json('answer_snapshot')->nullable()->after('answers');
        });

        // Backfill the new columns for every historical attempt. Duplicate
        // attempts from the old double-submit bug get sequential numbers so
        // the unique index below can be added safely.
        $rows = DB::table('quiz_attempts')->orderBy('id')->get();
        $counters = [];

        foreach ($rows as $row) {
            $key = $row->quiz_id . ':' . $row->student_id;
            $counters[$key] = ($counters[$key] ?? 0) + 1;

            DB::table('quiz_attempts')->where('id', $row->id)->update([
                'attempt_number' => $counters[$key],
                'started_at'     => $row->completed_at ?? $row->created_at,
            ]);
        }

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unique(
                ['quiz_id', 'student_id', 'attempt_number'],
                'quiz_attempts_quiz_student_attempt_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropUnique('quiz_attempts_quiz_student_attempt_unique');
            $table->dropColumn(['attempt_number', 'started_at', 'answer_snapshot']);
        });
    }
};
