# Data Statement: `simple-search` Evaluation & Frequency Resources

_Created: 2026-12-09 · Format: Bender & Friedman (2018)_

## 1. Curation Rationale
- **`simple-search/eval/gold.tsv`:** Curated query-to-headword evaluation set for Cologne Digital Sanskrit Lexicon (CDSL) `simple-search`, covering exact headwords, overgeneration-prone short stems (`manas`, `sana`, `kara`), folk-ASCII spellings (`shiva`, `vishnu`, `lakshmi`), precise diacritic/SLP1 inputs, zero-result nonsense queries, and `aspirational` lemmatization targets (`rama`, `gacchati`, `rAmasya`).
- **`simple-search/eval/fixtures.json`:** Frozen offline snapshots of live API responses for reproducible CI evaluation without hitting the Cologne server.
- **`simple-search/wf1/wf.txt`:** Corpus-grounded word-frequency ranking table derived from DCS (Digital Corpus of Sanskrit, 2026 merge), replacing the 2017 `wf0/wf.txt` baseline.

## 2. Language Variety
- Classical and Vedic Sanskrit (`sa`), represented in SLP1 (storage/internal), IAST, Devanagari, Harvard-Kyoto, ITRANS, Velthuis, and unaccented folk-ASCII.

## 3. Speaker / Annotator Demographic & Provenance
- Lexicon headwords originate from 19th–20th century Sanskrit–English/German/French dictionaries digitized by CDSL (University of Cologne).
- Evaluation queries and expected headwords were authored and adjudicated by CDSL/Sanskrit-Lexicon maintainers.

## 4. Known Limitations & Biases
- `gold.tsv` is weighted toward Monier-Williams (`dict=mw`) and high-frequency nouns/verbs; rare Vedic or technical philosophical compounds are underrepresented.
- `wf1/wf.txt` reflects DCS corpus genres (epics, kāvya, śāstra) and may under-rank purely lexical/grammarian headwords absent from DCS.
