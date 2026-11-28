<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The company's working week, dated: a change applies from its date, past days keep the old rules.
        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('effective_from')->unique();
            $table->json('work_days'); // 0 = Sunday … 6 = Saturday
            $table->string('start_time', 5); // HH:MM
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
            $table->index(['starts_on', 'ends_on']);
        });

        // Places people work from: shared (office, studio) or one person's (home). Check-ins are compared with them.
        Schema::create('work_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = for everyone
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('radius_m')->default(300);
            $table->timestamps();
        });

        Schema::table('attendance_sessions', function (Blueprint $t) {
            foreach (['in', 'out'] as $p) {
                $t->decimal("{$p}_lat", 10, 7)->nullable();
                $t->decimal("{$p}_lng", 10, 7)->nullable();
                $t->unsignedInteger("{$p}_accuracy")->nullable(); // metres, as the device reported it
                $t->string("{$p}_place", 120)->nullable(); // nearest work place at that moment
                $t->unsignedInteger("{$p}_distance_m")->nullable();
                $t->boolean("{$p}_place_ok")->nullable(); // within that place's radius
            }
        });

        // Leave policy: yearly or monthly (non-cumulative) allowance, counted in days or hours.
        Schema::table('leave_types', function (Blueprint $t) {
            $t->string('period', 16)->default('yearly')->after('kind'); // yearly | monthly
            $t->string('unit', 8)->default('day')->after('period'); // day | hour
            $t->boolean('counts_lateness')->default(false)->after('is_paid'); // lateness can be deducted from it (setting)
        });
        Schema::table('leave_requests', function (Blueprint $t) {
            $t->string('start_time', 5)->nullable()->after('half_day');
            $t->string('end_time', 5)->nullable()->after('start_time');
            $t->unsignedInteger('minutes')->nullable()->after('days'); // hourly permissions
        });

        Schema::table('users', fn (Blueprint $t) => $t->timestamp('privacy_ack_at')->nullable());

        // First schedule: the agency's week (Sunday–Thursday, 09:00–17:00), keeping any start/grace already set.
        $get = fn ($k, $d) => ($v = DB::table('settings')->where('key', $k)->value('value')) !== null ? json_decode($v, true) : $d;
        DB::table('work_schedules')->insert([
            'effective_from' => '2020-01-01', 'work_days' => json_encode([0, 1, 2, 3, 4]),
            'start_time' => $get('hr.work_start', '09:00'), 'end_time' => '17:00', 'grace_minutes' => (int) $get('hr.late_grace', 15),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('privacy_ack_at'));
        Schema::table('leave_requests', fn (Blueprint $t) => $t->dropColumn(['start_time', 'end_time', 'minutes']));
        Schema::table('leave_types', fn (Blueprint $t) => $t->dropColumn(['period', 'unit', 'counts_lateness']));
        Schema::table('attendance_sessions', function (Blueprint $t) {
            foreach (['in', 'out'] as $p) {
                $t->dropColumn(["{$p}_lat", "{$p}_lng", "{$p}_accuracy", "{$p}_place", "{$p}_distance_m", "{$p}_place_ok"]);
            }
        });
        foreach (['work_locations', 'holidays', 'work_schedules'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
