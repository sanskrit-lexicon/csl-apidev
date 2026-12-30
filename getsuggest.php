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
//getsuggest.php
header("Access-Control-Allow-Origin: *");
header('Cache-Control: public, max-age=3600, stale-while-revalidate=86400');
header('content-type: application/json; charset=utf-8');
require_once('getsuggestClass.php');
require_once(__DIR__ . '/jsonp_callback_guard.php');
function getsuggestCall() {
 try {
  $temp = new GetsuggestClass();
 } catch (Throwable $e) {
  // H3636 A10: data anomalies now throw; serve a truthful 500 envelope.
  http_response_code(500);
  error_log('getsuggest error: ' . $e->getMessage());
  echo json_encode(array('status' => 500, 'error' => 'internal error'));
  return;
 }
 $json = $temp->json;
 // H3636 A19: the "$key??" lone marker is the class's not-found shape;
 // keep the body unchanged but serve a truthful 404.
 if (count($temp->matches) === 1 && preg_match('/\?\?$/u',(string)$temp->matches[0])) {
  http_response_code(404);
 }
 /* Next for JSONP
  Ref: //www.geekality.net/2010/06/27/php-how-to-easily-provide-json-and-jsonp/
 */
  if (isset($_GET['callback'])) {
   // Shared whitelist+reply guard (H4212).
   jsonp_reply($_GET['callback'], $json);
  }else {
   echo $json;
  }
}
getsuggestCall();
?>
