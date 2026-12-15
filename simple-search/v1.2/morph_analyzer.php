<?php
/**
 * Morphology / lemmatization port for simple-search Stream A (Vidyut).
 * Keeps Simple_Search decoupled from the Vidyut CLI/sidecar so offline
 * tests and environments without Vidyut use NullMorphAnalyzer.
 */

interface MorphAnalyzerInterface {
 /**
  * Return candidate SLP1 lemmas for an inflected or sandhi-joined query.
  *
  * @return string[]
  */
 public function analyze(string $query, string $input): array;
}

class NullMorphAnalyzer implements MorphAnalyzerInterface {
 public function analyze(string $query, string $input): array {
  return array();
 }
}

class VidyutAnalyzer implements MorphAnalyzerInterface {
 private $sidecarUrl;
 private $timeoutSec;

 public function __construct(?string $sidecarUrl = null, float $timeoutSec = 0.25) {
  $this->sidecarUrl = $sidecarUrl ?: (getenv('VIDYUT_SIDECAR_URL') ?: '');
  $this->timeoutSec = $timeoutSec;
 }

 public function analyze(string $query, string $input): array {
  if ($this->sidecarUrl === '' || $query === '') {
   return array();
  }
  $url = rtrim($this->sidecarUrl, '/') . '/analyze?' . http_build_query([
   'query' => $query,
   'input' => $input,
  ]);
  $ctx = stream_context_create([
   'http' => ['timeout' => $this->timeoutSec, 'ignore_errors' => true],
  ]);
  $raw = @file_get_contents($url, false, $ctx);
  if ($raw === false) {
   return array();
  }
  $decoded = json_decode($raw, true);
  if (!is_array($decoded) || !isset($decoded['lemmas']) || !is_array($decoded['lemmas'])) {
   return array();
  }
  return array_values(array_filter(array_map('strval', $decoded['lemmas']), function ($s) {
   return $s !== '';
  }));
 }
}
