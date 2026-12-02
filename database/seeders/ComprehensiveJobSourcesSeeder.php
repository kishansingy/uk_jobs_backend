<?php

namespace Database\Seeders;

use App\Models\JobSource;
use App\Models\Profession;
use Illuminate\Database\Seeder;

/**
 * Seeds a comprehensive set of NHS Jobs sources — one per keyword per profession.
 * Each source targets a specific job title so we get broad coverage without
 * needing to scrape hundreds of pages on a single generic keyword.
 *
 * Strategy:
 *  - 25 jobs/page × 20 pages = 500 jobs per source
 *  - Multiple keywords per profession = full coverage
 *  - fetch_interval_minutes = 1440 (once per day) to avoid hammering NHS Jobs
 */
class ComprehensiveJobSourcesSeeder extends Seeder
{
    public function run(): void
    {
        $professions = Profession::pluck('id', 'name');

        $sources = $this->buildSources($professions);

        $created = 0;
        $skipped = 0;

        foreach ($sources as $s) {
            // Use source_identifier as the unique key to avoid duplicates on re-run
            $exists = JobSource::where('source_identifier', $s['source_identifier'])->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            JobSource::create($s);
            $created++;
            $this->command->line("  + {$s['name']}");
        }

        $this->command->newLine();
        $this->command->info("Created: {$created}  |  Already existed: {$skipped}");
        $this->command->newLine();
        $this->command->warn('Run one profession at a time to avoid timeouts:');
        $this->command->line('  php artisan jobs:fetch-profession --profession=doctor');
        $this->command->line('  php artisan jobs:fetch-profession --list');
    }

    private function buildSources(object $professions): array
    {
        $s = [];

        // ── Doctor ─────────────────────────────────────────────────────────────
        $doc = $professions['Doctor'] ?? null;
        foreach ([
            ['General Practitioner (GP)', 'GP general practitioner', 20],
            ['Salaried GP',                'salaried GP',             15],
            ['Locum GP',                   'locum GP',                10],
            ['Consultant Physician',       'consultant physician',    20],
            ['Consultant Surgeon',         'consultant surgeon',      15],
            ['Consultant Psychiatrist',    'consultant psychiatrist', 15],
            ['Specialty Doctor',           'specialty doctor',        15],
            ['Clinical Fellow',            'clinical fellow',         15],
            ['Foundation Doctor',          'foundation doctor FY1 FY2', 10],
            ['Registrar',                  'registrar ST3 ST4 ST5',   15],
            ['Medical Officer',            'medical officer',         10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Doctor — {$label}", $kw, $pages, $doc);
        }

        // ── Nurse ──────────────────────────────────────────────────────────────
        $nurse = $professions['Nurse'] ?? null;
        foreach ([
            ['Registered Nurse',          'registered nurse',           20],
            ['Staff Nurse',               'staff nurse',                20],
            ['Senior Nurse / Ward Manager','senior nurse ward manager',  15],
            ['Clinical Nurse Specialist', 'clinical nurse specialist',  15],
            ['Community Nurse',           'community nurse district nursing', 15],
            ['Mental Health Nurse',       'mental health nurse RMN',    15],
            ['Theatre Nurse',             'theatre nurse scrub nurse',  10],
            ['Critical Care Nurse',       'ICU critical care nurse',    10],
            ['Paediatric Nurse',          'paediatric nurse children',  10],
            ['Practice Nurse',            'practice nurse GP surgery',  10],
            ['Nurse Practitioner',        'nurse practitioner ANP',     10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Nurse — {$label}", $kw, $pages, $nurse);
        }

        // ── Pharmacist ─────────────────────────────────────────────────────────
        $pharm = $professions['Pharmacist'] ?? null;
        foreach ([
            ['Pharmacist',          'pharmacist',                  15],
            ['Clinical Pharmacist', 'clinical pharmacist',         15],
            ['Community Pharmacist','community pharmacist',        10],
            ['Hospital Pharmacist', 'hospital pharmacist',         10],
            ['Lead Pharmacist',     'lead pharmacist senior',      10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Pharmacist — {$label}", $kw, $pages, $pharm);
        }

        // ── Physiotherapist ────────────────────────────────────────────────────
        $physio = $professions['Physiotherapist'] ?? null;
        foreach ([
            ['Physiotherapist',         'physiotherapist',              20],
            ['MSK Physiotherapist',     'musculoskeletal physiotherapist MSK', 15],
            ['Rotational Physiotherapist','rotational physiotherapist', 10],
            ['Respiratory Physio',      'respiratory physiotherapist',  10],
            ['Paediatric Physio',       'paediatric physiotherapist',   10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Physiotherapist — {$label}", $kw, $pages, $physio);
        }

        // ── Radiographer ───────────────────────────────────────────────────────
        $radio = $professions['Radiographer'] ?? null;
        foreach ([
            ['Diagnostic Radiographer',   'diagnostic radiographer',    15],
            ['Therapeutic Radiographer',  'therapeutic radiographer',   10],
            ['MRI Radiographer',          'MRI radiographer',           10],
            ['Sonographer',               'sonographer ultrasound',     10],
            ['CT Radiographer',           'CT radiographer',            10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Radiographer — {$label}", $kw, $pages, $radio);
        }

        // ── Occupational Therapist ─────────────────────────────────────────────
        $ot = $professions['Occupational Therapist'] ?? null;
        foreach ([
            ['Occupational Therapist',   'occupational therapist',      15],
            ['Community OT',             'community occupational therapist', 10],
            ['Mental Health OT',         'mental health occupational therapist', 10],
            ['Paediatric OT',            'paediatric occupational therapist',  10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Occupational Therapist — {$label}", $kw, $pages, $ot);
        }

        // ── Speech and Language Therapist ──────────────────────────────────────
        $salt = $professions['Speech and Language Therapist'] ?? null;
        foreach ([
            ['Speech & Language Therapist', 'speech language therapist SALT SLT', 15],
            ['Dysphagia Therapist',          'dysphagia speech therapist',         10],
            ['Paediatric SALT',              'paediatric speech language therapist', 10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Speech and Language Therapist — {$label}", $kw, $pages, $salt);
        }

        // ── Healthcare Assistant ───────────────────────────────────────────────
        $hca = $professions['Healthcare Assistant'] ?? null;
        foreach ([
            ['Healthcare Assistant',     'healthcare assistant HCA',    20],
            ['Clinical Support Worker',  'clinical support worker',     15],
            ['Care Assistant',           'care assistant nursing',      15],
            ['Therapy Assistant',        'therapy assistant rehab',     10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Healthcare Assistant — {$label}", $kw, $pages, $hca);
        }

        // ── Midwife ────────────────────────────────────────────────────────────
        $midwife = $professions['Midwife'] ?? null;
        foreach ([
            ['Midwife',          'midwife midwifery',         15],
            ['Community Midwife','community midwife',          10],
            ['Labour Ward Midwife','labour ward midwife',      10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Midwife — {$label}", $kw, $pages, $midwife);
        }

        // ── Biomedical Scientist ───────────────────────────────────────────────
        $bms = $professions['Biomedical Scientist'] ?? null;
        foreach ([
            ['Biomedical Scientist',     'biomedical scientist BMS',    15],
            ['Laboratory Scientist',     'laboratory scientist pathology', 10],
            ['Haematology Scientist',    'haematology biomedical scientist', 10],
            ['Microbiology Scientist',   'microbiology scientist',       10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Biomedical Scientist — {$label}", $kw, $pages, $bms);
        }

        // ── Other (Paramedic, Dentist, Psychologist) ───────────────────────────
        $other = $professions['Other'] ?? null;
        foreach ([
            ['Paramedic',              'paramedic',                   15],
            ['Advanced Paramedic',     'advanced paramedic practitioner', 10],
            ['Dentist',                'dentist dental surgeon',       15],
            ['Dental Nurse',           'dental nurse',                 15],
            ['Dental Therapist',       'dental therapist hygienist',   10],
            ['Psychologist',           'psychologist clinical counselling', 15],
            ['Dietitian',              'dietitian dietician',          10],
            ['Optometrist',            'optometrist',                  10],
            ['Podiatrist',             'podiatrist chiropodist',       10],
        ] as [$label, $kw, $pages]) {
            $s[] = $this->make("Other — {$label}", $kw, $pages, $other);
        }

        return $s;
    }

    private function make(string $name, string $keyword, int $maxPages, ?int $professionId): array
    {
        // Build a stable slug from the name for source_identifier
        $identifier = 'nhs-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        $identifier = trim($identifier, '-');

        return [
            'name'                  => $name,
            'type'                  => 'nhs_jobs',
            'base_url'              => 'https://www.jobs.nhs.uk/candidate/search/results',
            'source_identifier'     => $identifier,
            'profession_id'         => $professionId,
            'active'                => true,
            'authorised'            => true,
            'fetch_method'          => 'pull',
            'fetch_interval_minutes'=> 1440, // daily
            'configuration'         => [
                'keyword'   => $keyword,
                'location'  => '',
                'country'   => 'GB-ENG',
                'max_pages' => $maxPages,
            ],
        ];
    }
}
