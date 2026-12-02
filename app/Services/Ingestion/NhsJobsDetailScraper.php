<?php

namespace App\Services\Ingestion;

use App\Models\Job;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Fetches and parses the full detail page for a single NHS Jobs vacancy.
 *
 * Uses the stable ID attributes discovered from the NHS Jobs advert HTML:
 *   #job_overview          → job summary
 *   #job_description       → main duties
 *   #about_organisation    → about us
 *   #job_description_large → full job responsibilities (can appear twice — take first)
 *   #negotiable_salary     → salary text
 *   #skill_category_N      → person spec category headings
 *   #essential_skill_N_criteria_N / #desirable_skill_N_criteria_N → spec items
 *
 * Results are persisted back to the Job row so subsequent opens are instant.
 */
class NhsJobsDetailScraper
{
    private const HEADERS = [
        'User-Agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'en-GB,en;q=0.9',
    ];

    public function enrich(Job $job): Job
    {
        if (empty($job->source_url)) {
            return $job;
        }

        try {
            $html    = $this->fetchHtml($job->source_url);
            $crawler = new Crawler($html);
            $data    = $this->parse($crawler);

            $updates = [];

            if (! empty($data['description']) && strlen($data['description']) > strlen((string) $job->description)) {
                $updates['description'] = $data['description'];
            }
            if (! empty($data['requirements']) && empty($job->requirements)) {
                $updates['requirements'] = $data['requirements'];
            }
            if (! empty($data['qualifications']) && empty($job->qualifications)) {
                $updates['qualifications'] = $data['qualifications'];
            }
            if (! empty($data['sponsorship_information']) && empty($job->sponsorship_information)) {
                $updates['sponsorship_information'] = $data['sponsorship_information'];
            }
            if (! empty($data['salary_text']) && empty($job->salary_text)) {
                $updates['salary_text'] = $data['salary_text'];
            }

            if (! empty($updates)) {
                $job->update($updates);
                $job->refresh();
            }
        } catch (\Throwable $e) {
            Log::warning("NhsJobsDetailScraper: failed to enrich job #{$job->id} — {$e->getMessage()}");
        }

        return $job;
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function fetchHtml(string $url): string
    {
        $response = Http::withHeaders(self::HEADERS)
            ->timeout(15)
            ->get($url);

        if ($response->failed()) {
            throw new \RuntimeException("HTTP {$response->status()} fetching {$url}");
        }

        return $response->body();
    }

    private function parse(Crawler $crawler): array
    {
        return [
            'description'            => $this->parseDescription($crawler),
            'requirements'           => $this->parsePersonSpec($crawler),
            'qualifications'         => $this->parseQualifications($crawler),
            'sponsorship_information'=> $this->parseSponsorshipInfo($crawler),
            'salary_text'            => $this->text($crawler, '#negotiable_salary'),
        ];
    }

    // ── Description ───────────────────────────────────────────────────────────
    // Combines: Job summary + Main duties + About the organisation + Job responsibilities

    private function parseDescription(Crawler $crawler): string
    {
        $parts = [];

        $summary = $this->text($crawler, '#job_overview');
        if ($summary) {
            $parts[] = "Job Summary\n" . str_repeat('─', 40) . "\n" . $summary;
        }

        $duties = $this->text($crawler, '#job_description');
        if ($duties) {
            $parts[] = "Main Duties\n" . str_repeat('─', 40) . "\n" . $duties;
        }

        $about = $this->text($crawler, '#about_organisation');
        if ($about) {
            $parts[] = "About the Organisation\n" . str_repeat('─', 40) . "\n" . $about;
        }

        // #job_description_large appears twice in the DOM (desktop + mobile copy).
        // filter()->first() gives us just one.
        $large = $crawler->filter('#job_description_large');
        if ($large->count()) {
            $t = $this->cleanText($large->first()->text(''));
            if ($t && $t !== $duties) {
                $parts[] = "Job Responsibilities\n" . str_repeat('─', 40) . "\n" . $t;
            }
        }

        return implode("\n\n", array_filter($parts));
    }

    // ── Person specification ──────────────────────────────────────────────────
    // NHS Jobs renders each criterion as #essential_skill_N_criteria_M
    // and #desirable_skill_N_criteria_M under a heading #skill_category_N

    private function parsePersonSpec(Crawler $crawler): string
    {
        $sections = [];

        // Find all skill_category headings (numbered 1, 2, 3 …)
        // They appear twice (desktop + mobile) — collect unique text only
        $seen = [];
        $crawler->filter('[id^="skill_category_"]')->each(function (Crawler $heading) use (&$sections, &$seen, $crawler) {
            $catNum  = preg_replace('/\D/', '', $heading->attr('id'));
            $catText = trim($heading->text(''));

            if (isset($seen[$catText])) return;
            $seen[$catText] = true;

            $essential  = [];
            $desirable  = [];

            // Collect all essential criteria for this category
            $i = 1;
            while (true) {
                $node = $crawler->filter("#essential_skill_{$catNum}_criteria_{$i}");
                if (! $node->count()) break;
                $t = trim($node->text(''));
                if ($t) $essential[] = "• {$t}";
                $i++;
            }

            // Collect all desirable criteria
            $i = 1;
            while (true) {
                $node = $crawler->filter("#desirable_skill_{$catNum}_criteria_{$i}");
                if (! $node->count()) break;
                $t = trim($node->text(''));
                if ($t) $desirable[] = "◦ {$t}";
                $i++;
            }

            if ($essential || $desirable) {
                $block = $catText . "\n";
                if ($essential) {
                    $block .= "Essential:\n" . implode("\n", $essential);
                }
                if ($desirable) {
                    $block .= "\nDesirable:\n" . implode("\n", $desirable);
                }
                $sections[] = $block;
            }
        });

        return implode("\n\n", $sections);
    }

    // ── Qualifications ────────────────────────────────────────────────────────
    // Extract just the Qualifications category from the person spec

    private function parseQualifications(Crawler $crawler): string
    {
        $result = '';
        $seen   = false;

        $crawler->filter('[id^="skill_category_"]')->each(function (Crawler $heading) use (&$result, &$seen, $crawler) {
            if ($seen) return;

            $catText = strtolower(trim($heading->text('')));
            if (! str_contains($catText, 'qualification')) return;

            $seen   = true;
            $catNum = preg_replace('/\D/', '', $heading->attr('id'));
            $lines  = [];

            $i = 1;
            while (true) {
                $node = $crawler->filter("#essential_skill_{$catNum}_criteria_{$i}");
                if (! $node->count()) break;
                $t = trim($node->text(''));
                if ($t) $lines[] = "• {$t}";
                $i++;
            }
            $i = 1;
            while (true) {
                $node = $crawler->filter("#desirable_skill_{$catNum}_criteria_{$i}");
                if (! $node->count()) break;
                $t = trim($node->text(''));
                if ($t) $lines[] = "◦ {$t} (desirable)";
                $i++;
            }

            $result = implode("\n", $lines);
        });

        return $result;
    }

    // ── Sponsorship ───────────────────────────────────────────────────────────

    private function parseSponsorshipInfo(Crawler $crawler): string
    {
        // Look for DBS / UK registration section
        $dbs = $crawler->filter('#dbs-container');
        if ($dbs->count()) {
            $t = $this->cleanText($dbs->first()->text(''));
            if ($t) return $t;
        }

        // Fallback: scan for "visa" or "sponsor" keywords near headings
        $found = '';
        $crawler->filter('h3, strong')->each(function (Crawler $n) use (&$found) {
            if ($found) return;
            $text = strtolower($n->text(''));
            if (str_contains($text, 'sponsor') || str_contains($text, 'visa')) {
                $node    = $n->getNode(0);
                $sibling = $node->nextSibling;
                $content = '';
                $steps   = 0;
                while ($sibling && $steps < 5) {
                    if ($sibling instanceof \DOMElement) {
                        if (in_array(strtolower($sibling->tagName), ['h2', 'h3'])) break;
                        $content .= ' ' . trim($sibling->textContent);
                    }
                    $sibling = $sibling->nextSibling;
                    $steps++;
                }
                $t = trim($content);
                if ($t) $found = $t;
            }
        });

        return $found;
    }

    // ── Utilities ─────────────────────────────────────────────────────────────

    /** Get clean text from the first matching element. */
    private function text(Crawler $crawler, string $selector): string
    {
        $node = $crawler->filter($selector);
        if (! $node->count()) return '';
        return $this->cleanText($node->first()->text(''));
    }

    /** Normalise whitespace while preserving paragraph breaks. */
    private function cleanText(string $raw): string
    {
        // Collapse multiple spaces/tabs on each line
        $lines = explode("\n", $raw);
        $lines = array_map(fn($l) => trim(preg_replace('/[ \t]+/', ' ', $l)), $lines);

        // Collapse 3+ blank lines to 2
        $text = implode("\n", $lines);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
