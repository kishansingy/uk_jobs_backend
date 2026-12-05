<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table) {
            // Preferred UK region/city for job search (e.g. "London", "Manchester", "Any")
            $table->string('job_location_preference', 100)
                  ->nullable()
                  ->after('uk_location_preference');

            // Registration IP for location tracking (optional, stored for admin insight)
            $table->string('registration_ip', 45)
                  ->nullable()
                  ->after('job_location_preference');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->dropColumn(['job_location_preference', 'registration_ip']);
        });
    }
};
