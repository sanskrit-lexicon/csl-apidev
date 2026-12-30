<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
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

    // 5. Full HTML-rendering check when temporary mw.sqlite fixture can be staged
    $di = new DictInfo('mw');
    $sqliteDir = $di->webpath . '/sqlite';
    $sqliteFile = $sqliteDir . '/mw.sqlite';
    $parentBase = dirname(__DIR__, 2);
    $createdMwRoot = null;
    if (!file_exists($sqliteFile) && is_writable($parentBase)) {
     $mwRoot = $parentBase . '/mw';
     if (!is_dir($mwRoot)) {
      $createdMwRoot = $mwRoot;
     }
     if (@mkdir($sqliteDir, 0755, true) || is_dir($sqliteDir)) {
      $mwDb = new SQLite3($sqliteFile);
      $mwDb->exec('CREATE TABLE mw (key TEXT, lnum REAL, data TEXT);');
      $mwDb->exec("INSERT INTO mw VALUES ('rAma', 1.0, '<H1><h><key1>rAma</key1><key2>rAma</key2></h><body><s>rAma</s></body><tail><L>1</L><pc>1,1</pc></tail></H1>');");
      $mwDb->exec("INSERT INTO mw VALUES ('guru', 2.0, '<H1><h><key1>guru</key1><key2>guru</key2></h><body><s>guru</s></body><tail><L>2</L><pc>2,1</pc></tail></H1>');");
      $mwDb->close();

      try {
       [$s4, $b4] = $httpGet('/getword.php?dict=mw&key=rAma&input=hk&output=deva');
       if ($s4 !== 200 || strpos($b4, 'राम') === false) {
        fwrite(STDERR, "FAIL: GET /getword.php with mw.sqlite fixture expected HTTP 200 + Devanagari राम, got $s4\n");
        $failures++;
       }
       [$s5, $b5] = $httpGet('/getword_batch.php?dict=mw&keys=rAma,guru&input=hk&output=deva');
       $batch5 = json_decode($b5, true);
       if (
        $s5 !== 200 || !is_array($batch5) || count($batch5) !== 2
        || $batch5[0]['status'] !== 200 || strpos($batch5[0]['html'], 'राम') === false
        || $batch5[1]['status'] !== 200 || strpos($batch5[1]['html'], 'गुरु') === false
       ) {
        fwrite(STDERR, "FAIL: GET /getword_batch.php with mw.sqlite fixture expected 2x status 200 + Devanagari HTML\n");
        $failures++;
       }
      } finally {
       @unlink($sqliteFile);
       if ($createdMwRoot !== null) {
        @rmdir($sqliteDir);
        @rmdir($di->webpath);
        @rmdir($createdMwRoot);
       }
      }
     }
    }

    // 5b. SKD servepdf fixture (issue #229): SKD stores inflected keys
    //     (agniH); a stem query (agni) must resolve through the full
    //     servepdf path (Dal fallback -> pageinfo -> pdffiles image).
    $diSkd = new DictInfo('skd');
    $sqliteDirSkd = $diSkd->webpath . '/sqlite';
    $sqliteFileSkd = $sqliteDirSkd . '/skd.sqlite';
    $pdffilesSkd = $diSkd->webpath . '/webtc/pdffiles.txt';
    $createdSkdRoot = null;
    if (!file_exists($sqliteFileSkd) && is_writable($parentBase)) {
     $skdRoot = $parentBase . '/skd';
     if (!is_dir($skdRoot)) {
      $createdSkdRoot = $skdRoot;
     }
     if (@mkdir($sqliteDirSkd, 0755, true) && @mkdir($diSkd->webpath . '/webtc', 0755, true)) {
      $skdDb = new SQLite3($sqliteFileSkd);
      $skdDb->exec('CREATE TABLE skd (key TEXT, lnum REAL, data TEXT);');
      $skdDb->exec("INSERT INTO skd VALUES ('agniH', 1.0, '<H1><h><key1>agniH</key1><key2>agniH</key2></h><body><s>agniH</s></body><tail><L>1</L><pc>1,1</pc></tail></H1>');");
      $skdDb->close();
      file_put_contents($pdffilesSkd, "1:skd0001.pdf\n");
      try {
       [$s6, $b6] = $httpGet('/servepdf.php?dict=SKD&key=agni&input=slp1');
       if ($s6 !== 200 || strpos($b6, 'skd0001.pdf') === false || strpos($b6, 'page 0000') !== false) {
        fwrite(STDERR, "FAIL: servepdf SKD stem query with skd.sqlite fixture expected HTTP 200 + skd0001.pdf (issue #229), got $s6\n");
        $failures++;
       }
       [$s7, $b7] = $httpGet('/getword.php?dict=SKD&key=agni&input=slp1&output=deva');
       if ($s7 !== 200 || strpos($b7, 'not found') !== false || strlen($b7) < 200) {
        fwrite(STDERR, "FAIL: getword SKD stem query with skd.sqlite fixture expected HTTP 200 entry, got $s7\n");
        $failures++;
       }
      } finally {
       @unlink($sqliteFileSkd);
       @unlink($pdffilesSkd);
       if ($createdSkdRoot !== null) {
        @rmdir($diSkd->webpath . '/webtc');
        @rmdir($sqliteDirSkd);
        @rmdir($diSkd->webpath);
        @rmdir($createdSkdRoot);
       }
      }
     }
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

// 6. Dal inflected-citation fallback (issue #229: SKD keys are inflected
//    forms like agniH; stem queries must still resolve via get1_mwalt)
require_once __DIR__ . '/../dal.php';
if (Dal::inflected_key_variants('agni') !== array('agniH', 'agnim')) {
 fwrite(STDERR, "FAIL: Dal::inflected_key_variants('agni')\n");
 $failures++;
}
if (!in_array('aMsraH', Dal::inflected_key_variants('aMsraM'), true)) {
 fwrite(STDERR, "FAIL: Dal::inflected_key_variants('aMsraM') should contain aMsraH\n");
 $failures++;
}
$dalRef = new ReflectionClass('Dal');
$dal229 = $dalRef->newInstanceWithoutConstructor();
$dal229->dict = 'skd';
$dal229->tabname = 'skd';
$dal229->keydoc_db = null;
$dal229->file_db = new PDO('sqlite::memory:');
$dal229->file_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$dal229->file_db->exec('CREATE TABLE skd (key TEXT, lnum REAL, data TEXT);');
$dal229->file_db->exec("INSERT INTO skd VALUES ('agniH', 1.0, '<H1><h><key1>agniH</key1></h></H1>');");
$dal229->file_db->exec("INSERT INTO skd VALUES ('rAma', 2.0, '<H1><h><key1>rAma</key1></h></H1>');");
$recs229 = $dal229->get1_mwalt('agni');
if (count($recs229) !== 1 || $recs229[0][0] !== 'agniH') {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt('agni') should fall back to agniH (issue #229)\n");
 $failures++;
}
$recs229 = $dal229->get1_mwalt('rAma');
if (count($recs229) !== 1 || $recs229[0][0] !== 'rAma') {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt('rAma') exact hit broken\n");
 $failures++;
}
if ($dal229->get1_mwalt('zzz') !== array()) {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt('zzz') should be empty\n");
 $failures++;
}
$batch229 = $dal229->get1_mwalt_batch(array('agni', 'rAma', 'zzz'));
if (!isset($batch229['agni'][0]) || $batch229['agni'][0][0] !== 'agniH') {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt_batch('agni') should fall back to agniH\n");
 $failures++;
}
if (!isset($batch229['rAma'][0]) || $batch229['rAma'][0][0] !== 'rAma') {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt_batch('rAma') exact hit broken\n");
 $failures++;
}
if (($batch229['zzz'] ?? null) !== array()) {
 fwrite(STDERR, "FAIL: Dal::get1_mwalt_batch('zzz') should be empty\n");
 $failures++;
}

if ($failures > 0) {
 fwrite(STDERR, "endpoint_contract_check: $failures failure(s)\n");
 exit(1);
}

echo "endpoint_contract_check: all Parm, SQLite3 pragma, and og_meta checks passed\n";
