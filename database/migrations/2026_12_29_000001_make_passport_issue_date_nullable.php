<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applicants', fn (Blueprint $table) => $table->date('passport_issue_date')->nullable()->change());
    }

    // No down(): applications saved without the date could not go back to NOT NULL.
};
