<?php

namespace App\Services\Jobs;

use App\Contracts\AiProviderInterface;
use App\Enums\ClassificationMethod;
use App\Models\Job;
use App\Models\Profession;
use App\Models\Specialty;

class JobClassificationService
{
    private float $confidenceThreshold;

    public function __construct(private AiProviderInterface $ai)
    {
        $this->confidenceThreshold = (float) config('ai.classification_confidence_threshold', 0.75);
    }

    public function classify(Job $job): void
    {
        // 1. Try deterministic rules first (fast, no API call)
        $result = $this->classifyDeterministic($job);

        // 2. Fall back to AI only if deterministic confidence is too low
        if ($result['confidence'] < $this->confidenceThreshold) {
            $result = $this->classifyWithAi($job);
        }

        $job->update([
            'profession_id'             => $result['profession_id'],
            'specialty_id'              => $result['specialty_id'],
            'band'                      => $result['band'] ?? $job->band,
            'classification_method'     => $result['method'],
            'classification_confidence' => $result['confidence'],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Deterministic classifier
    //
    // Strategy: score every profession by counting how many of its keywords
    // appear in the job title + description. The profession with the highest
    // raw hit count wins, provided at least ONE keyword matched.
    //
    // Title matches are weighted 3× — a keyword in the title is far more
    // diagnostic than one buried in a long description.
    // ─────────────────────────────────────────────────────────────────────────
    private function classifyDeterministic(Job $job): array
    {
        $title = strtolower($job->title);
        $desc  = strtolower((string) $job->description);
        $band  = $this->extractBand($title . ' ' . $desc);

        $professions = Profession::where('active', true)->get();

        $bestScore      = 0;
        $bestProfession = null;

        foreach ($professions as $profession) {
            $keywords = $this->getProfessionKeywords($profession->slug);
            $score    = 0;

            foreach ($keywords as $keyword) {
                $inTitle = str_contains($title, $keyword);
                $inDesc  = str_contains($desc,  $keyword);

                if ($inTitle) $score += 3;   // title hit is worth 3×
                elseif ($inDesc) $score += 1;
            }

            if ($score > $bestScore) {
                $bestScore      = $score;
                $bestProfession = $profession;
            }
        }

        if ($bestScore === 0 || $bestProfession === null) {
            return [
                'profession_id' => null,
                'specialty_id'  => null,
                'band'          => $band,
                'method'        => ClassificationMethod::Deterministic->value,
                'confidence'    => 0.0,
            ];
        }

        // Convert raw score to a 0-1 confidence.
        // A single title hit (score=3) → ~0.75 confidence.
        // Multiple title hits cap at 0.97.
        $confidence = min(0.97, 0.60 + ($bestScore * 0.06));

        $specialty = $this->detectSpecialty($title . ' ' . $desc, $bestProfession->id);

        return [
            'profession_id' => $bestProfession->id,
            'specialty_id'  => $specialty?->id,
            'band'          => $band,
            'method'        => ClassificationMethod::Deterministic->value,
            'confidence'    => $confidence,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Keyword dictionary
    //
    // Rules:
    //  - Use lowercase, single-word or short phrases only
    //  - Include common abbreviations and NHS-specific shorthand
    //  - Prefer terms that are UNIQUE to that profession to avoid false hits
    //  - Dental terms are deliberately separated from Doctor because
    //    "dental nurse" ≠ "nurse" and "dental practitioner" ≠ "doctor"
    // ─────────────────────────────────────────────────────────────────────────
    private function getProfessionKeywords(string $slug): array
    {
        return match($slug) {

            // ── Doctor / Physician ──────────────────────────────────────────
            'doctor' => [
                // Titles
                'general practitioner', 'gp', 'physician', 'doctor',
                'consultant', 'registrar', 'junior doctor', 'medical officer',
                'clinical fellow', 'specialty doctor', 'associate specialist',
                'foundation doctor', 'fy1', 'fy2', 'st1', 'st2', 'st3', 'st4',
                'st5', 'st6', 'st7', 'st8', 'spr', 'locum doctor',
                'medical director', 'clinical director', 'clinical lead',
                'clinical research fellow', 'research fellow', 'post cct fellow',
                'training programme director', 'associate head of school',
                'clinical senior lecturer', 'clinical lecturer',
                // Specialties/roles that always map to doctor
                'anaesthetic', 'anaesthesiologist', 'cardiologist', 'dermatologist',
                'gastroenterologist', 'geriatrician', 'gynaecologist', 'haematologist',
                'intensivist', 'nephrologist', 'neurologist', 'obstetrician',
                'oncologist', 'ophthalmologist', 'paediatrician', 'pathologist',
                'psychiatrist', 'radiologist', 'respiratory physician', 'rheumatologist',
                'surgeon', 'urologist', 'vascular', 'endocrinologist',
                'neonatologist', 'hepatologist', 'immunologist', 'microbiologist',
                'palliative', 'forensic physician', 'sexual offence examiner',
                'periodontist', 'orthodontist', 'oral surgeon', 'maxillofacial',
                'rhinology', 'ent', 'plastic surgeon', 'plastic surgery',
                // Common abbreviations in titles
                'arrs gp', 'salaried gp', 'locum gp', 'gp partner',
                'medical practitioner', 'physician associate',
            ],

            // ── Nurse ───────────────────────────────────────────────────────
            'nurse' => [
                // Core
                'nurse', 'nursing', 'rnm', 'registered nurse', 'rn',
                'staff nurse', 'ward nurse', 'senior nurse', 'lead nurse',
                'charge nurse', 'ward manager', 'sister',
                // Specialist nurse roles
                'clinical nurse specialist', 'cns', 'nurse practitioner',
                'advanced nurse', 'nurse consultant', 'community nurse',
                'district nurse', 'health visitor', 'practice nurse',
                'school nurse', 'mental health nurse', 'learning disability nurse',
                'theatre nurse', 'scrub nurse', 'recovery nurse',
                'neonatal nurse', 'paediatric nurse', 'icu nurse', 'ccu nurse',
                'oncology nurse', 'palliative care nurse', 'triage nurse',
                'nurse manager', 'matron', 'deputy matron',
                // Practitioners that are nurse-led
                'nurse associate', 'nursing associate', 'anaesthetic practitioner',
                'theatre practitioner', 'advanced clinical practitioner',
                'advanced practitioner', 'clinical practitioner',
                'primary care practitioner', 'mental health practitioner',
                'camhs practitioner', 'senior clinician', 'senior practitioner',
                // Abbreviations
                'rscn', 'rnld', 'rmn', 'nqn', 'newly qualified nurse',
            ],

            // ── Pharmacist ──────────────────────────────────────────────────
            'pharmacist' => [
                'pharmacist', 'pharmacy', 'dispensing', 'clinical pharmacist',
                'lead pharmacist', 'senior pharmacist', 'pharmacy technician',
                'medicines management', 'medicines optimisation',
                'prescribing pharmacist', 'oncology pharmacist',
                'antimicrobial pharmacist', 'gphc',
            ],

            // ── Physiotherapist ─────────────────────────────────────────────
            'physiotherapist' => [
                'physiotherapist', 'physiotherapy', 'physio',
                'musculoskeletal physiotherapist', 'msk physiotherapist',
                'respiratory physiotherapist', 'neurological physiotherapist',
                'paediatric physiotherapist', 'sports physiotherapist',
                'rotational physiotherapist',
            ],

            // ── Radiographer ────────────────────────────────────────────────
            'radiographer' => [
                'radiographer', 'radiography', 'diagnostic radiographer',
                'therapeutic radiographer', 'sonographer', 'ultrasound',
                'mri radiographer', 'ct radiographer', 'imaging',
                'interventional radiographer', 'nuclear medicine',
            ],

            // ── Occupational Therapist ──────────────────────────────────────
            'occupational-therapist' => [
                'occupational therapist', 'occupational therapy', ' ot ',
                'paediatric ot', 'mental health ot', 'community ot',
                'hand therapist', 'vocational rehabilitation',
            ],

            // ── Speech and Language Therapist ───────────────────────────────
            'speech-and-language-therapist' => [
                'speech and language', 'speech therapist', 'speech-language',
                'salt', 'slt', 'dysphagia', 'stammering', 'voice therapist',
                'communication therapist', 'speech & language',
            ],

            // ── Healthcare Assistant ─────────────────────────────────────────
            'healthcare-assistant' => [
                'healthcare assistant', 'hca', 'clinical support worker',
                'care assistant', 'nursing assistant', 'ward assistant',
                'support worker', 'therapy assistant', 'rehab assistant',
                'patient care assistant', 'wellbeing assistant', 'activities assistant',
            ],

            // ── Midwife ──────────────────────────────────────────────────────
            'midwife' => [
                'midwife', 'midwifery', 'midwives', 'community midwife',
                'independent midwife', 'student midwife', 'nmc midwife',
                'labour ward midwife', 'antenatal midwife', 'postnatal midwife',
            ],

            // ── Biomedical Scientist ─────────────────────────────────────────
            'biomedical-scientist' => [
                'biomedical scientist', 'biomedical science', 'bms',
                'laboratory', 'haematology scientist', 'biochemistry scientist',
                'microbiology scientist', 'cellular pathology',
                'transfusion scientist', 'immunology scientist',
                'clinical scientist', 'histopathology', 'cytology',
                'blood sciences', 'pathology',
            ],

            // ── Other / Catch-all ────────────────────────────────────────────
            'other' => [
                // Psychology / therapy
                'psychologist', 'counsellor', 'counselor', 'therapist',
                'neurodiversity therapist', 'cognitive behavioural',
                // Paramedic / emergency
                'paramedic', 'emergency medical technician', 'emt',
                'emergency care practitioner',
                // Dietetics / nutrition
                'dietitian', 'dietician', 'nutritionist',
                // Allied health
                'optometrist', 'orthoptist', 'podiatrist', 'chiropodist',
                'prosthetist', 'orthotist', 'art therapist', 'music therapist',
                'drama therapist', 'clinical physiologist', 'cardiac physiologist',
                'renal technologist', 'perfusionist', 'genetic counsellor',
                'ophthalmic', 'vision science',
                // Dental (separate from doctor)
                'dental nurse', 'dental', 'dentist', 'dental therapist',
                'dental hygienist', 'dental practitioner', 'dental sales',
                // Healthcare management / admin (non-clinical but in NHS)
                'receptionist', 'administrator', 'administration', 'coordinator',
                'manager', 'director', 'analyst', 'officer', 'apprentice',
                'payroll', 'workforce', 'rota', 'operations', 'programme lead',
                'senior bi analyst', 'health informatics', 'medical photographer',
                'innovation', 'research assistant', 'research fellow',
            ],

            default => [str_replace('-', ' ', $slug)],
        };
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Specialty detector — tries to match specialty names from the DB
    // against the full text using simple substring matching.
    // ─────────────────────────────────────────────────────────────────────────
    private function detectSpecialty(string $text, int $professionId): ?Specialty
    {
        return Specialty::where('profession_id', $professionId)
            ->get()
            ->first(fn($s) => str_contains($text, strtolower($s->name)));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Band extractor — looks for NHS AfC band references in text
    // ─────────────────────────────────────────────────────────────────────────
    private function extractBand(string $text): ?string
    {
        // "Band 6", "band6", "AfC Band 7", "Band A", "Band B"
        if (preg_match('/\bband\s*([2-9]|[ab])\b/i', $text, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/\bafc\s*band\s*([2-9])\b/i', $text, $m)) {
            return $m[1];
        }
        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AI fallback — only called when deterministic confidence < threshold
    // ─────────────────────────────────────────────────────────────────────────
    private function classifyWithAi(Job $job): array
    {
        $professionNames = Profession::where('active', true)->pluck('name')->join(', ');

        $prompt = <<<PROMPT
You are classifying a UK healthcare job vacancy.

Job Title: {$job->title}
Organisation: {$job->organisation}
Description (first 1000 chars): {$job->description}

Available professions: {$professionNames}

Respond with JSON containing:
- profession: string (exact profession name from list, or null)
- specialty: string (medical specialty if identifiable, or null)
- band: string (NHS AfC band number like "5", "6", "7", or null)
- confidence: float (0.0 to 1.0)

Base decisions only on the job content. Do not invent information.
PROMPT;

        try {
            $result     = $this->ai->completeJson($prompt);
            $profession = Profession::where('name', $result['profession'] ?? '')->first();
            $specialty  = null;

            if ($profession && ! empty($result['specialty'])) {
                $specialty = Specialty::where('profession_id', $profession->id)
                    ->where('name', 'like', '%' . ($result['specialty']) . '%')
                    ->first();
            }

            return [
                'profession_id' => $profession?->id,
                'specialty_id'  => $specialty?->id,
                'band'          => $result['band'] ?? null,
                'method'        => ClassificationMethod::Ai->value,
                'confidence'    => (float) ($result['confidence'] ?? 0.5),
            ];
        } catch (\Throwable) {
            return [
                'profession_id' => null,
                'specialty_id'  => null,
                'band'          => null,
                'method'        => ClassificationMethod::Ai->value,
                'confidence'    => 0.0,
            ];
        }
    }
}
