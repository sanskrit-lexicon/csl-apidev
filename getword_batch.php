<?php
require_once(__DIR__ . '/security_headers.php');
// Exclude WARNING messages also, to solve Peter Scharf Mac version.
// H4227 A1 (H3487 audit): report everything; notices/warnings go to the
// error log, never the response body. The old blanket suppression hid real
// defects; display_errors=0 preserves the original 'Peter Scharf Mac'
// concern (no diagnostics in output).
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
?>
<?php
/* getword_batch.php
   Additive batch endpoint (doc/roadmap_lookup.md D2/Wave1, closes the
   429-throttling driver: dalglob1.php fires one getword.php fetch per
   homonym key in parallel). Parameters: dict, keys (comma-separated),
   input, output, accent. Returns a JSON array of {key,status,html},
   built by looping the existing GetwordClass once per key -- so
   getword.php / getwordClass.php stay byte-identical for current
   consumers.
*/
header("Access-Control-Allow-Origin: *");
header('content-type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600, stale-while-revalidate=86400');
require_once('getwordClass.php');

function getword_batch_call(bool $emit = true) {
 // A comma-separated 'keys' list is this endpoint's only new surface vs
 // getword.php, so cap it defensively -- callers needing more should
 // issue another batch, not overload a single request.
 $max_keys = 200;
 $keysParam = (isset($_REQUEST['keys']) && is_string($_REQUEST['keys'])) ? substr($_REQUEST['keys'], 0, 8192) : '';
 $keys = array_filter(array_map('trim', explode(',', $keysParam)), function($k) {
  return $k !== '';
 });
 $keys = array_slice(array_values(array_unique($keys)), 0, $max_keys);

 // Build Parm once for the batch and clone per key via withKey()
 // instead of mutating $_REQUEST['key'] in the loop.
 $baseParms = new Parm();
 // Intent: suppress the per-fragment <link href='css/basic.css'> that
 // getwordDisplay() emits, since the lookup page links css/basic.css
 // once itself. NOTE (verified live 03-07-2026): this currently has NO
 // effect -- GetwordClass::getwordDisplay() unconditionally overwrites
 // $linkcss based on $this->basicOption right after checking dispcss,
 // and Parm() always sets basicOption=false, so the <link> always comes
 // through regardless of this parameter. Left set for forward
 // compatibility if that dead branch is ever fixed; the operative fix
 // today is the client-side path rewrite in lookup.js (same technique
 // sample/dalglob1.php already uses for the same reason).
 $baseParms->dispcss = 'no';

 $batchDal = new Dal($baseParms->dict);

 $parmsList = array();
 $slp1Keys = array();
 foreach ($keys as $key) {
  $p = $baseParms->withKey($key);
  $parmsList[$key] = $p;
  if (!$p->keyMissing && $p->key !== '') {
   $slp1Keys[] = $p->key;
  }
 }
 $prefetchedBySlp1 = $batchDal->get1_mwalt_batch($slp1Keys);

 $results = array();
 foreach ($keys as $key) {
  try {
   $p = $parmsList[$key];
   $prefetched = (!$p->keyMissing && isset($prefetchedBySlp1[$p->key])) ? $prefetchedBySlp1[$p->key] : null;
   $temp = new GetwordClass(true, $p, $batchDal, $prefetched);
   $results[] = array(
    'key' => $key,
    'status' => $temp->status ? 200 : 404,
    'html' => $temp->table1,
   );
  } catch (Throwable $e) {
   // H4212: H3636 A10/A12 made record-level data anomalies throw; a batch
   // endpoint must degrade PER KEY (a 500 row) instead of letting one
   // malformed record fatal the whole response into broken JSON.
   error_log('getword_batch error: ' . $e->getMessage());
   $results[] = array(
    'key' => $key,
    'status' => 500,
    'html' => '',
    'error' => 'internal server error',
   );
  }
 }
 $batchDal->close();

 $json = json_encode($results);
 if ($emit) {
  echo $json;
 }
 return $results;
}
if (isset($_SERVER['SCRIPT_FILENAME']) && basename((string)$_SERVER['SCRIPT_FILENAME']) === 'getword_batch.php') {
 getword_batch_call();
}
?>
