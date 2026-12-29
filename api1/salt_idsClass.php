<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
?>
<?php
// salt_idsClass.php — Salt API "ids": batch fetch entries by id (a get-by-id, not a search).
// Mirrors Kosh ids(ids). Contract: doc/salt_ids.md
require_once(__DIR__ . '/salt_common.php');

class SaltIdsClass {
  public $json;

  public function __construct() {
    salt_apply_documented_defaults();               // input defaults to slp1, not Parm's global 'hk'
    $parm = new Parm();                             // dict from $_REQUEST['dict']
    $ids  = salt_multi_param('ids');                // repeated ids= (C-SALT multi-value)
    if (empty($ids)) {
      http_response_code(400);
      $this->json = json_encode(array('error' => "Missing or invalid parameter: 'ids'"));
      return;
    }
    $ids = array_slice(array_values(array_unique(array_filter($ids, 'is_string'))), 0, 100);
    $entries = array();
    foreach ($ids as $id) {
      foreach (salt_entries_for_id($parm, $id) as $e) { $entries[] = $e; }
    }
    $this->json = json_encode(array('data' => array('ids' => $entries)), JSON_UNESCAPED_UNICODE);
  }
}
?>
