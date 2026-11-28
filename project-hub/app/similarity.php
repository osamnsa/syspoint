<?php
/**
 * Duplicate detection for project topics: two independent signals.
 *
 *  wording — same words: stemmed TF-IDF cosine blended with character-trigram
 *            overlap on titles (catches plurals, typos, light rewording).
 *  meaning — same idea in different words: tokens are mapped to concept groups
 *            ("design/develop/build", "pupil/student", "web-based/online"…)
 *            before TF-IDF.
 *
 * Candidate retrieval happens in SQL (FULLTEXT, with the query expanded to
 * synonyms) so this scales to a large archive; only a few hundred rows are
 * ever re-ranked here. Pure PHP, no external services.
 */
declare(strict_types=1);

const SIM_HIGH = 0.60;
const SIM_POSSIBLE = 0.40;

function sim_stop(): array
{
    static $s = null;
    return $s ??= array_flip(['a', 'an', 'the', 'of', 'and', 'for', 'in', 'on', 'to', 'with', 'using', 'based', 'study', 'case', 'analysis',
        'via', 'its', 'their', 'is', 'are', 'be', 'by', 'at', 'from', 'into', 'as', 'or', 'this', 'that', 'which', 'towards', 'toward', 'within', 'among']);
}

function sim_concepts(): array
{
    static $map = null, $groups = null;
    if ($map === null) {
        $groups = [
            'design develop development implement implementation build construct construction create creation produce engineer engineering',
            'system application app software platform tool program solution package',
            'web website online internet webbased portal',
            'mobile android ios smartphone phone handheld',
            'management manage administration administer handling handle',
            'information data record records database repository archive',
            'student pupil learner undergraduate scholar',
            'school university college institution campus academic polytechnic',
            'automate automated automatic automation computerize computerized digitize digital electronic',
            'monitor monitoring track tracking supervise surveillance',
            'security secure protection protect safety authentication encryption',
            'predict prediction forecast forecasting estimate estimation projection',
            'detect detection identify identification recognise recognition recognize classify classification',
            'evaluate evaluation assess assessment appraise appraisal examine review',
            'impact effect influence consequence',
            'improve improvement enhance enhancement optimise optimize optimization optimisation boost',
            'hospital clinic clinical healthcare health patient medical',
            'bank banking financial finance fintech payment payments',
            'energy power electricity electrical solar',
            'farm farming agriculture agricultural crop crops agribusiness',
            'learning education educational teaching training elearning',
            'attendance register registration enrolment enrollment',
            'inventory stock warehouse supply logistics',
            'market marketing sales retail commerce ecommerce shop',
            'employee staff worker personnel workforce',
            'performance productivity efficiency',
            'waste refuse garbage rubbish',
            'water sanitation hygiene',
            'concrete cement mortar',
            'machine ml ai artificial intelligent intelligence neural deep',
        ];
        $map = [];
        foreach ($groups as $i => $g) foreach (explode(' ', $g) as $w) $map[$w] = $i;
    }
    return ['map' => $map, 'groups' => $groups];
}

function sim_stem(string $w): string
{
    foreach (['ization', 'isation', 'ations', 'ation', 'ments', 'ment', 'ness', 'ings', 'ing', 'ies', 'ied', 'ers', 'er', 'ed', 'es', 'ly', 's'] as $suf) {
        if (str_ends_with($w, $suf) && strlen($w) - strlen($suf) >= 3) {
            $w = substr($w, 0, -strlen($suf));
            return in_array($suf, ['ies', 'ied'], true) ? $w . 'y' : $w;
        }
    }
    return $w;
}

function sim_tokens(string $text): array
{
    preg_match_all('/[a-z0-9]+/', strtolower($text), $m);
    $stop = sim_stop();
    return array_values(array_filter($m[0], static fn($w) => strlen($w) >= 2 && !isset($stop[$w])));
}

function sim_word_terms(string $text): array { return array_map('sim_stem', sim_tokens($text)); }

function sim_concept_terms(string $text): array
{
    $map = sim_concepts()['map'];
    return array_map(static fn($w) => isset($map[$w]) ? 'c' . $map[$w] : (isset($map[sim_stem($w)]) ? 'c' . $map[sim_stem($w)] : sim_stem($w)), sim_tokens($text));
}

/** Exact-duplicate fingerprint: same words in any order/plurality => same hash. */
function sim_fingerprint(string $title): string
{
    $t = array_unique(sim_word_terms($title));
    sort($t);
    return sha1(implode(' ', $t));
}

/** Boolean-mode FULLTEXT query: each word, its stem prefix and its concept synonyms (all optional). */
function sim_fulltext_query(string $text, array $extra = []): string
{
    $groups = sim_concepts();
    $terms = [];
    foreach (sim_tokens($text) as $w) {
        if (strlen($w) >= 3) $terms[] = $w;
        $s = sim_stem($w);
        if (strlen($s) >= 3) $terms[] = $s . '*';
        $key = $groups['map'][$w] ?? $groups['map'][$s] ?? null;
        if ($key !== null) foreach (explode(' ', $groups['groups'][$key]) as $syn) if (strlen($syn) >= 3) $terms[] = $syn;
    }
    foreach ($extra as $w) if (preg_match('/^[a-z0-9]{3,}$/', (string) $w)) $terms[] = $w;   // LLM-suggested words (already tokenised)
    return implode(' ', array_slice(array_unique($terms), 0, 120));   // words only: no operator can be injected
}

function sim_tfidf_cos(array $q, array $docs): array
{
    $n = count($docs) + 1;
    $df = [];
    foreach (array_merge($docs, [$q]) as $d) foreach (array_unique($d) as $t) $df[$t] = ($df[$t] ?? 0) + 1;
    $vec = static function (array $terms) use ($df, $n): array {
        $v = [];
        foreach (array_count_values($terms) as $t => $c) $v[$t] = (1 + log($c)) * (log(($n + 1) / ($df[$t] + 0.5)) + 1);
        return $v;
    };
    $norm = static fn(array $v) => sqrt(array_sum(array_map(static fn($x) => $x * $x, $v)));
    $qv = $vec($q);
    $qn = $norm($qv);
    $out = [];
    foreach ($docs as $d) {
        $dv = $vec($d);
        $dot = 0.0;
        foreach ($qv as $t => $x) $dot += $x * ($dv[$t] ?? 0);
        $dn = $norm($dv);
        $out[] = ($qn && $dn) ? $dot / ($qn * $dn) : 0.0;
    }
    return $out;
}

function sim_trigrams(string $s): array
{
    $s = preg_replace('/[^a-z0-9 ]/', '', strtolower($s));
    $stop = sim_stop();
    $s = '  ' . implode(' ', array_filter(explode(' ', $s), static fn($w) => $w !== '' && !isset($stop[$w]))) . ' ';
    $g = [];
    for ($i = 0, $l = strlen($s) - 2; $i < $l; $i++) $g[substr($s, $i, 3)] = true;
    return $g;
}

function sim_jaccard(array $a, array $b): float
{
    if (!$a || !$b) return 0.0;
    $i = count(array_intersect_key($a, $b));
    return $i / (count($a) + count($b) - $i);
}

function sim_doc(array $t): string
{
    $title = (string) ($t['title'] ?? '');
    return "$title $title $title " . ($t['keywords'] ?? '') . ' ' . ($t['abstract'] ?? '');   // title counts triple
}

/**
 * Rank candidate topics against a new one.
 * @return array[] candidates + wording, meaning, score (0..1), band (high|possible|low), best first.
 */
function sim_rank(array $query, array $candidates, int $limit = 8, float $min = 0.2): array
{
    if (!$candidates) return [];
    $qd = sim_doc($query);
    $docs = array_map('sim_doc', $candidates);
    $wc = sim_tfidf_cos(sim_word_terms($qd), array_map('sim_word_terms', $docs));
    $mc = sim_tfidf_cos(sim_concept_terms($qd), array_map('sim_concept_terms', $docs));
    $qt = sim_trigrams((string) $query['title']);

    $out = [];
    foreach ($candidates as $i => $c) {
        $tri = sim_jaccard($qt, sim_trigrams((string) $c['title']));
        $wording = $tri < 0.9 ? min(1.0, 0.7 * $wc[$i] + 0.3 * $tri) : max($wc[$i], $tri);
        $meaning = max($mc[$i], $wording);
        $score = 0.4 * $wording + 0.6 * $meaning;
        if ($score < $min) continue;
        $out[] = $c + ['wording' => round($wording, 3), 'meaning' => round($meaning, 3), 'score' => round($score, 3),
            'band' => $score >= SIM_HIGH ? 'high' : ($score >= SIM_POSSIBLE ? 'possible' : 'low')];
    }
    usort($out, static fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($out, 0, $limit);
}
