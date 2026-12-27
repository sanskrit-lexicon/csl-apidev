- **Simple search reads accented letters (sanskrit-lexicon/COLOGNE#156, 27-12-2026):** a letter
  with a built-in accent (`á`, `ê`) was dropped from the word, so `agní` did not find `agni`.
  The accent is now ignored, and `â`, `î`, `û` are read as long vowels (`râma`). v1.1 and v1.2.
