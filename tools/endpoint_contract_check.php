<?php
/**
 * Runtime contract checks for core csl-apidev PHP modules (no live server required):
 *   1. Parm::withKey() parity and $_REQUEST immutability
 *   2. SQLite3 read-only pragma behavior matching dal.php / dalglobClass.php
 *   3. og_meta_page() / og_meta_site() tag emission and XSS escaping
 */

require_once __DIR__ . '/../parm.php';
require_once __DIR__ . '/../og_meta.php';

$failures = 0;

// 1. Parm::withKey() contract
$_REQUEST = ['dict' => 'mw', 'input' => 'hk', 'output' => 'deva'];
$base = new Parm();
$base->dispcss = 'no';
if ($base->keyMissing !== true) {
 fwrite(STDERR, "FAIL: Parm without key should set keyMissing=true\n");
 $failures++;
}
$p1 = $base->withKey('rAma');
$p2 = $base->withKey(null);
if ($p1->key !== 'rAma' || $p1->keyMissing !== false) {
 fwrite(STDERR, "FAIL: Parm::withKey('rAma') did not populate key\n");
 $failures++;
}
if ($p2->keyMissing !== true || $p2->key !== '') {
 fwrite(STDERR, "FAIL: Parm::withKey(null) should reset keyMissing=true\n");
 $failures++;
}
if (isset($_REQUEST['key'])) {
 fwrite(STDERR, "FAIL: Parm::withKey() mutated \$_REQUEST['key']\n");
 $failures++;
}
$_REQUEST['key'] = 'rAma';
$_REQUEST['dispcss'] = 'no';
$ref = new Parm();
foreach (['keyin', 'keyin1', 'key', 'keyMissing', 'dispcss', 'dict', 'filter', 'filterin'] as $field) {
 if ($p1->$field !== $ref->$field) {
  fwrite(STDERR, "FAIL: Parm::withKey() field '$field' mismatch\n");
  $failures++;
 }
}

// 2. SQLite3 read-only PRAGMA contract (matches dal.php / dalglobClass.php)
if (class_exists('SQLite3')) {
 $db = new SQLite3(':memory:');
 $db->exec('CREATE TABLE mw (key TEXT, lnum REAL, data TEXT);');
 $db->exec("INSERT INTO mw VALUES ('rAma', 1.0, '<H1><key1>rAma</key1></H1>');");
 $ok = @$db->exec('PRAGMA query_only = ON; PRAGMA temp_store = MEMORY; PRAGMA cache_size = -16000; PRAGMA mmap_size = 67108864;');
 if ($ok === false) {
  fwrite(STDERR, "FAIL: SQLite3 read-only pragmas failed\n");
  $failures++;
 }
 $stmt = $db->prepare('SELECT key, lnum, data FROM mw WHERE key = :k');
 $stmt->bindValue(':k', 'rAma', SQLITE3_TEXT);
 $res = $stmt->execute();
 $row = $res ? $res->fetchArray(SQLITE3_NUM) : false;
 if (!$row || $row[0] !== 'rAma') {
  fwrite(STDERR, "FAIL: SQLite3 parameterized read failed under query_only=ON\n");
  $failures++;
 }
 $writeOk = @$db->exec("INSERT INTO mw VALUES ('guru', 2.0, '<H1/>');");
 if ($writeOk !== false) {
  fwrite(STDERR, "FAIL: SQLite3 write succeeded despite PRAGMA query_only = ON\n");
  $failures++;
 }
 $db->close();
}

// 3. og_meta.php contract & escaping
$_SERVER['HTTP_HOST'] = 'www.sanskrit-lexicon.uni-koeln.de';
$_SERVER['REQUEST_URI'] = '/scans/awork/apidev/listview.php?dict=mw';
$pageMeta = og_meta_page('mw', 'List display');
$siteMeta = og_meta_site('List display');
foreach (['og:title', 'og:description', 'og:image', 'twitter:card'] as $tag) {
 if (strpos($pageMeta, $tag) === false || strpos($siteMeta, $tag) === false) {
  fwrite(STDERR, "FAIL: og_meta missing $tag\n");
  $failures++;
 }
}
$escaped = og_meta_block('<script>x</script>', 'desc', 'https://example.org/?a=1&b=2');
if (strpos($escaped, '<script>') !== false) {
 fwrite(STDERR, "FAIL: og_meta_block did not escape HTML\n");
 $failures++;
}

if ($failures > 0) {
 fwrite(STDERR, "endpoint_contract_check: $failures failure(s)\n");
 exit(1);
}

echo "endpoint_contract_check: all Parm, SQLite3 pragma, and og_meta checks passed\n";
