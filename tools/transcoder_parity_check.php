<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
/**
 * Round-trip and XML-vs-compiled-cache parity check for utilities/transcoder.php.
 * Covers slp1, iast/roman, deva, hk, velthuis, and itrans.
 */

require_once __DIR__ . '/../utilities/transcoder.php';

$samplesSlp1 = [
 'rAma',
 'guru',
 'saMskftam',
 'aMSu',
 'kRSNa',
 'jYAna',
 'tattvam',
 'udAharaRa',
 'vAgISa',
 'oMkAra',
];

$roundTripSchemes = ['roman', 'deva', 'hk', 'itrans'];
$failures = 0;

// 1. Verify round-trip slp1 -> scheme -> slp1 using compiled cache
foreach ($roundTripSchemes as $scheme) {
 foreach ($samplesSlp1 as $word) {
  $encoded = transcoder_processString($word, 'slp1', $scheme);
  $decoded = transcoder_processString($encoded, $scheme, 'slp1');
  if ($decoded !== $word) {
   fwrite(STDERR, "ROUNDTRIP FAIL [$scheme]: $word -> $encoded -> $decoded\n");
   $failures++;
  }
 }
}

// 2. Verify velthuis -> slp1 (input-only table; no slp1_velthuis.xml exists)
$velthuisPairs = [
 'raama' => 'rAma',
 'k.r.s.na' => 'kfzRa',
 'sa.msk.rtam' => 'saMskftam',
 'j~naana' => 'jYAna',
];
foreach ($velthuisPairs as $vel => $expectedSlp1) {
 $got = transcoder_processString($vel, 'velthuis', 'slp1');
 if ($got !== $expectedSlp1) {
  fwrite(STDERR, "VELTHUIS FAIL: $vel -> $got (expected $expectedSlp1)\n");
  $failures++;
 }
}

// 3. Verify compiled cache output is byte-identical to direct XML parse
$pairsToVerify = [
 ['slp1', 'roman'], ['roman', 'slp1'],
 ['slp1', 'deva'],  ['deva', 'slp1'],
 ['slp1', 'hk'],    ['hk', 'slp1'],
 ['slp1', 'itrans'],['itrans', 'slp1'],
 ['velthuis', 'slp1'],
];

$transcoderDir = realpath(__DIR__ . '/../utilities/transcoder');
foreach ($pairsToVerify as [$from, $to]) {
 $fromto = $from . '_' . $to;
 $xmlPath = $transcoderDir . '/' . $fromto . '.xml';
 $cachePath = $transcoderDir . '/cache/' . $fromto . '.php';
 if (!file_exists($cachePath)) {
  fwrite(STDERR, "CACHE MISSING: $cachePath\n");
  $failures++;
  continue;
 }
 $fromXml = transcoder_parse_xml($xmlPath, $fromto);
 $fromCache = include $cachePath;
 if ($fromCache !== $fromXml) {
  fwrite(STDERR, "PARITY FAIL: compiled cache $fromto.php !== XML parse\n");
  $failures++;
 }
}

if ($failures > 0) {
 fwrite(STDERR, "transcoder_parity_check: $failures failure(s)\n");
 exit(1);
}

echo "transcoder_parity_check: all round-trip and cache-vs-XML checks passed\n";
