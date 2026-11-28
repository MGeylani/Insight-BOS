<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('head_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Cross-department teams with a leader. Assigning a team to a task adds its members.
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['team_id', 'user_id']);
        });

        // The HR record of a person (one per user). The job title is information only: it grants nothing.
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('employee_no', 20)->nullable()->unique();
            $table->string('job_title', 120)->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employment_type', 16)->default('full_time'); // full_time | part_time | freelancer | intern
            $table->string('status', 16)->default('active'); // active | onboarding | offboarding | left
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('end_reason', 255)->nullable();
            $table->string('work_location', 120)->nullable();
            $table->string('personal_email', 160)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->string('emergency_phone', 40)->nullable();
            $table->json('skills')->nullable();
            $table->text('notes')->nullable();
            // Pay (visible with hr.view_salaries only). Payroll comes later and reads these.
            $table->string('pay_type', 16)->default('monthly'); // monthly | hourly | per_task
            $table->decimal('base_salary', 14, 2)->nullable(); // monthly, or the rate per hour / task
            $table->decimal('allowances', 14, 2)->nullable();
            $table->string('pay_currency', 3)->default('USD');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // Onboarding / offboarding checklists created from a template (config/hr.php).
        Schema::create('hr_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // onboarding | offboarding
            $table->string('title', 160);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_checklist_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('owner', 16)->default('hr'); // hr | manager | employee | it | finance
            $table->date('due_date')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Employee numbers EMP-0001 never reset with the year.
        if (! DB::table('number_sequences')->where('type', 'employee')->exists()) {
            DB::table('number_sequences')->insert([
                'type' => 'employee', 'label' => 'أرقام الموظفين', 'prefix' => 'EMP', 'padding' => 4, 'yearly_reset' => false,
                'last_number' => 0, 'current_year' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['hr_checklist_items', 'hr_checklists', 'employees', 'team_members', 'teams', 'departments'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('number_sequences')->where('type', 'employee')->where('last_number', 0)->delete();
    }
};
