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

// 4. End-to-end HTTP contract check via php -S (getword.php, getword_batch.php, servepdf.php)
$sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($sock !== false) {
 $addr = stream_socket_get_name($sock, false);
 fclose($sock);
 $port = explode(':', $addr)[1];
 $root = realpath(__DIR__ . '/..');
 $cmd = sprintf('php -S 127.0.0.1:%d -t %s', (int)$port, escapeshellarg($root));
 $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
 $proc = proc_open($cmd, $spec, $pipes);
 if (is_resource($proc)) {
  try {
   $ready = false;
   for ($i = 0; $i < 30; $i++) {
    $conn = @fsockopen('127.0.0.1', (int)$port, $e1, $e2, 0.2);
    if ($conn !== false) {
     fclose($conn);
     $ready = true;
     break;
    }
    usleep(100000);
   }
   if (!$ready) {
    fwrite(STDERR, "FAIL: php -S did not become ready\n");
    $failures++;
   } else {
    $httpGet = function ($path) use ($port) {
     $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
     $body = @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
     $status = 0;
     if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
      $status = (int)$m[1];
     }
     return [$status, (string)$body];
    };

    [$s1, $b1] = $httpGet('/getword.php?dict=mw');
    if ($s1 !== 400) {
     fwrite(STDERR, "FAIL: GET /getword.php?dict=mw expected HTTP 400, got $s1\n");
     $failures++;
    }
    [$s2, $b2] = $httpGet('/servepdf.php');
    if ($s2 !== 400) {
     fwrite(STDERR, "FAIL: GET /servepdf.php expected HTTP 400, got $s2\n");
     $failures++;
    }
    [$s3, $b3] = $httpGet('/getword_batch.php?dict=mw&keys=rAma,guru&input=hk&output=deva');
    $decoded = json_decode($b3, true);
    if ($s3 !== 200 || !is_array($decoded) || count($decoded) !== 2) {
     fwrite(STDERR, "FAIL: GET /getword_batch.php expected HTTP 200 + 2-item JSON, got $s3\n");
     $failures++;
    }
   }
  } finally {
   foreach ($pipes as $p) {
    if (is_resource($p)) { fclose($p); }
   }
   proc_terminate($proc);
   proc_close($proc);
  }
 }
}

if ($failures > 0) {
 fwrite(STDERR, "endpoint_contract_check: $failures failure(s)\n");
 exit(1);
}

echo "endpoint_contract_check: all Parm, SQLite3 pragma, and og_meta checks passed\n";
