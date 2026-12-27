- **Simple search finds words with vowels in hiatus (issue #38, 27-12-2026):** the
  input `prauga` was read only as `prOga`, so headwords such as `prauga` and `titau`
  were never found. `au` and `ai` are now also tried as two vowels, and `gh` as
  `g` + `h` (`prAghAra`), in v1.1 and v1.2.
