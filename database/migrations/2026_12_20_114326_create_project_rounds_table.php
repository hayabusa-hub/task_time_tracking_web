<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_rounds', function (Blueprint $table) {
            $table->date('work_date');
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('rounded_minutes');
            $table->primary(['work_date', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_rounds');
    }
};
