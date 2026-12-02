<?php

namespace Database\Seeders;

use App\Models\CandidateProfile;
use App\Models\Profession;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StudentUserSeeder extends Seeder
{
    /**
     * Seed five demo student/candidate users, one per profession category.
     *
     * Credentials are printed to the console so the team can log in immediately.
     * All use the same password: "Student@1234"
     */
    public function run(): void
    {
        $students = [
            [
                'name'        => 'Alice Nurse',
                'email'       => 'student.nurse@demo.test',
                'profession'  => 'Nurse',
                'specialty'   => 'Adult Nursing',
                'country'     => 'Philippines',
                'experience'  => '3-5 years',
                'band'        => 'Band 5',
            ],
            [
                'name'        => 'Dr Ben Doctor',
                'email'       => 'student.doctor@demo.test',
                'profession'  => 'Doctor',
                'specialty'   => 'General Practice',
                'country'     => 'India',
                'experience'  => '5-10 years',
                'band'        => 'Band 7',
            ],
            [
                'name'        => 'Carol Physio',
                'email'       => 'student.physio@demo.test',
                'profession'  => 'Physiotherapist',
                'specialty'   => 'Musculoskeletal',
                'country'     => 'South Africa',
                'experience'  => '1-3 years',
                'band'        => 'Band 6',
            ],
            [
                'name'        => 'David Pharma',
                'email'       => 'student.pharmacist@demo.test',
                'profession'  => 'Pharmacist',
                'specialty'   => 'Clinical Pharmacy',
                'country'     => 'Nigeria',
                'experience'  => '3-5 years',
                'band'        => 'Band 7',
            ],
            [
                'name'        => 'Emma HCA',
                'email'       => 'student.hca@demo.test',
                'profession'  => 'Healthcare Assistant',
                'specialty'   => 'Ward Based',
                'country'     => 'Ireland',
                'experience'  => 'Under 1 year',
                'band'        => 'Band 2',
            ],
        ];

        $password = 'Student@1234';

        foreach ($students as $data) {
            $profession = Profession::where('name', $data['profession'])->first();
            $specialty  = $profession
                ? Specialty::where('profession_id', $profession->id)
                           ->where('name', $data['specialty'])
                           ->first()
                : null;

            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name'                 => $data['name'],
                    'password'             => Hash::make($password),
                    'email_verified_at'    => now(),
                    'onboarding_completed' => true,
                    'country'              => $data['country'],
                    'active'               => true,
                ]
            );

            // Assign the standard candidate role
            if (! $user->hasRole('free-user')) {
                $user->assignRole('free-user');
            }

            // Create or update candidate profile
            CandidateProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'profession_id'          => $profession?->id,
                    'specialty_id'           => $specialty?->id,
                    'current_country'        => $data['country'],
                    'uk_location_preference' => 'London',
                    'experience_years'       => $data['experience'],
                    'nhs_band_preference'    => $data['band'],
                    'sponsorship_required'   => ! in_array($data['country'], ['Ireland']),
                    'onboarding_completed_at'=> now(),
                ]
            );

            $this->command->info(sprintf(
                '  ✓  %-30s  %s  [%s — %s]',
                $data['email'],
                $password,
                $data['profession'],
                $data['specialty']
            ));
        }

        $this->command->newLine();
        $this->command->warn('These are demo accounts — do NOT use in production.');
    }
}
