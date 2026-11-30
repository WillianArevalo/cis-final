<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('grade_notes') && ! Schema::hasTable('grade_notes_legacy')) {
            Schema::rename('grade_notes', 'grade_notes_legacy');
        }

        if (! Schema::hasTable('grade_reports')) {
            Schema::create('grade_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
                $table->unsignedTinyInteger('start_month');
                $table->unsignedTinyInteger('end_month');
                $table->unsignedSmallInteger('year');
                $table->string('photo');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('grade_notes')) {
            Schema::create('grade_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('grade_report_id')->constrained()->cascadeOnDelete();
                $table->string('subject');
                $table->decimal('grade', 4, 2);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('grade_notes_legacy')) {
            $legacy = DB::table('grade_notes_legacy')->orderBy('id')->get();

            foreach ($legacy as $note) {
                $date = $note->created_at ? \Illuminate\Support\Carbon::parse($note->created_at) : now();
                $month = (int) $date->month;

                $reportId = DB::table('grade_reports')->insertGetId([
                    'scholarship_id' => $note->scholarship_id,
                    'start_month' => $month,
                    'end_month' => $month,
                    'year' => (int) $date->year,
                    'photo' => $note->photo,
                    'created_at' => $note->created_at,
                    'updated_at' => $note->updated_at,
                ]);

                DB::table('grade_notes')->insert([
                    'grade_report_id' => $reportId,
                    'subject' => $note->subject,
                    'grade' => $note->grade,
                    'created_at' => $note->created_at,
                    'updated_at' => $note->updated_at,
                ]);
            }

            Schema::drop('grade_notes_legacy');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_notes');
        Schema::dropIfExists('grade_reports');

        Schema::create('grade_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->decimal('grade', 4, 2);
            $table->string('photo');
            $table->timestamps();
        });
    }
};
