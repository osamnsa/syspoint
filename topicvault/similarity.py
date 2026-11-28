"""Duplicate detection for project topics.

Two independent signals are computed and reported separately:

* wording  - same/similar words. TF-IDF cosine over stemmed tokens, blended
             with character-trigram overlap on the titles (catches typos,
             plurals and reworded titles).
* meaning  - same idea, different words. Tokens are mapped to concept groups
             (e.g. "design", "develop", "implement", "build" -> one concept;
             "online", "web-based", "internet" -> another) before TF-IDF.
             An optional embedding model can be plugged in (see
             `set_embedder`) and is blended in when available.

Everything is pure Python so it runs on cheap hosting with no downloads.
"""
import math
import re
from collections import Counter

STOP = set("""a an and are as at be by for from has have in into is it its of on or that the
their this to was were which with using use used based study analysis case towards toward
via within among between during implementation""".split()) - {"implementation"}
STOP |= {"a", "an", "the", "of", "and", "for", "in", "on", "to", "with", "using", "based",
         "study", "case", "analysis", "via", "its", "their", "is", "are", "be", "by", "at",
         "from", "into", "as", "or", "this", "that", "which", "towards", "toward"}

# Groups of words that mean (roughly) the same thing in project topics.
CONCEPTS = [
    "design develop development implement implementation build construct construction create creation produce engineer engineering",
    "system application app software platform tool program solution package",
    "web website online internet webbased portal",
    "mobile android ios smartphone phone handheld",
    "management manage administration administer handling handle",
    "information data record records database repository archive",
    "student pupil learner undergraduate scholar",
    "school university college institution campus academic polytechnic",
    "automate automated automatic automation computerize computerized digitize digital electronic",
    "monitor monitoring track tracking supervise surveillance",
    "security secure protection protect safety authentication encryption",
    "predict prediction forecast forecasting estimate estimation projection",
    "detect detection identify identification recognise recognition recognize classify classification",
    "evaluate evaluation assess assessment appraise appraisal examine review",
    "impact effect influence consequence",
    "improve improvement enhance enhancement optimise optimize optimization optimisation boost",
    "hospital clinic clinical healthcare health patient medical",
    "bank banking financial finance fintech payment payments",
    "energy power electricity electrical solar",
    "farm farming agriculture agricultural crop crops agribusiness",
    "learning education educational teaching training elearning",
    "attendance register registration enrolment enrollment",
    "inventory stock warehouse supply logistics",
    "market marketing sales retail commerce ecommerce shop",
    "employee staff worker personnel workforce",
    "performance productivity efficiency",
    "waste refuse garbage rubbish",
    "water sanitation hygiene",
    "concrete cement mortar",
    "machine ml ai artificial intelligent intelligence neural deep",
]
_CONCEPT_OF = {}
for i, group in enumerate(CONCEPTS):
    for w in group.split():
        _CONCEPT_OF[w] = f"c{i}"

_embedder = None


def set_embedder(fn):
    """fn(list[str]) -> list[list[float]]. Optional; blended into 'meaning'."""
    global _embedder
    _embedder = fn


def stem(w):
    for suf in ("ization", "isation", "ations", "ation", "ments", "ment", "ness", "ings",
                "ing", "ies", "ied", "ers", "er", "ed", "es", "ly", "s"):
        if w.endswith(suf) and len(w) - len(suf) >= 3:
            w = w[: -len(suf)]
            if suf in ("ies", "ied"):
                w += "y"
            break
    return w


def tokens(text):
    out = []
    for w in re.findall(r"[a-z0-9]+", (text or "").lower()):
        if w in STOP or len(w) < 2:
            continue
        out.append(w)
    return out


def word_terms(text):
    return [stem(w) for w in tokens(text)]


def concept_terms(text):
    out = []
    for w in tokens(text):
        out.append(_CONCEPT_OF.get(w) or _CONCEPT_OF.get(stem(w)) or stem(w))
    return out


def _tfidf_cos(query_terms, docs_terms):
    """Cosine of query vs each doc using idf computed over docs+query."""
    n = len(docs_terms) + 1
    df = Counter()
    for t in docs_terms + [query_terms]:
        df.update(set(t))
    idf = {t: math.log((n + 1) / (c + 0.5)) + 1 for t, c in df.items()}

    def vec(ts):
        c = Counter(ts)
        return {t: (1 + math.log(v)) * idf[t] for t, v in c.items()}

    def cos(a, b):
        dot = sum(v * b.get(t, 0) for t, v in a.items())
        na = math.sqrt(sum(v * v for v in a.values()))
        nb = math.sqrt(sum(v * v for v in b.values()))
        return dot / (na * nb) if na and nb else 0.0

    q = vec(query_terms)
    return [cos(q, vec(d)) for d in docs_terms]


def _trigrams(s):
    s = re.sub(r"[^a-z0-9 ]", "", (s or "").lower())
    s = " ".join(w for w in s.split() if w not in STOP)
    s = f"  {s} "
    return {s[i:i + 3] for i in range(len(s) - 2)}


def _jaccard(a, b):
    return len(a & b) / len(a | b) if a and b else 0.0


def _cos_dense(a, b):
    dot = sum(x * y for x, y in zip(a, b))
    na = math.sqrt(sum(x * x for x in a))
    nb = math.sqrt(sum(y * y for y in b))
    return dot / (na * nb) if na and nb else 0.0


def _text(p):
    # Title counts triple: it is the strongest statement of what a project is.
    t = p.get("title") or ""
    return f"{t} {t} {t} {p.get('keywords') or ''} {p.get('abstract') or ''}"


def find_similar(title, abstract, keywords, candidates, limit=8, min_score=0.2):
    """Rank `candidates` (dicts with id,title,abstract,keywords) against a new topic.

    Returns list of dicts: candidate + wording, meaning, score (0-1), level.
    """
    q = {"title": title, "abstract": abstract, "keywords": keywords}
    if not candidates:
        return []
    qtext = _text(q)
    docs = [_text(c) for c in candidates]

    wording_cos = _tfidf_cos(word_terms(qtext), [word_terms(d) for d in docs])
    meaning_cos = _tfidf_cos(concept_terms(qtext), [concept_terms(d) for d in docs])
    if _embedder:
        vecs = _embedder([qtext] + docs)
        meaning_cos = [0.5 * m + 0.5 * max(0.0, _cos_dense(vecs[0], v))
                       for m, v in zip(meaning_cos, vecs[1:])]
    qtri = _trigrams(title)

    results = []
    for c, w, m in zip(candidates, wording_cos, meaning_cos):
        tri = _jaccard(qtri, _trigrams(c["title"]))
        wording = min(1.0, 0.7 * w + 0.3 * tri) if tri < 0.9 else max(w, tri)
        meaning = max(m, wording)  # same words imply same meaning
        score = 0.4 * wording + 0.6 * meaning
        if score < min_score:
            continue
        level = "high" if score >= 0.6 else "possible" if score >= 0.4 else "low"
        results.append({**c, "wording": round(wording, 3), "meaning": round(meaning, 3),
                        "score": round(score, 3), "level": level})
    results.sort(key=lambda r: -r["score"])
    return results[:limit]
