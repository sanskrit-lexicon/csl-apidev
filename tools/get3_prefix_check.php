<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
// Dal::get3 prefix lookup: same first match as the old full-scan query, and
// the query uses the index on key.  Usage: php tools/get3_prefix_check.php
$tmp = sys_get_temp_dir() . '/get3_check_' . getmypid();
mkdir($tmp);
// stubs for Dal's two includes
file_put_contents("$tmp/dictinfo.php", '<?php class DictInfo { public $sqlitedir;
 public function __construct($d) { $this->sqlitedir = __DIR__; } }');
file_put_contents("$tmp/dbgprint.php", '<?php function dbgprint($f,$s) {}');
copy(__DIR__ . '/../dal.php', "$tmp/dal.php");

$db = new PDO("sqlite:$tmp/t.sqlite");
$db->exec('CREATE TABLE t (key VARCHAR(100) NOT NULL, lnum DECIMAL(10,2) NOT NULL, data TEXT NOT NULL)');
$db->exec('CREATE INDEX datum on t(key)');
mt_srand(1);
$al = 'aAkKrRmM';
$ins = $db->prepare('insert into t values (?,?,?)');
$keys = array();
$db->beginTransaction();
for ($i = 0; $i < 3000; $i++) {
  $key = '';
  for ($j = mt_rand(1,6); $j > 0; $j--) $key .= $al[mt_rand(0, strlen($al)-1)];
  $keys[$key] = true;
  // lnum repeats and is not in insertion order
  $ins->execute(array($key, mt_rand(1,900), "d$i"));
}
$db->commit();

// dal.php's relative requires search the working directory first: run from
// $tmp so the stubs win over the real files at the repo root.
$cwd = getcwd();
chdir($tmp);
require "$tmp/dal.php";
chdir($cwd);
$dal = new Dal('t');
$patterns = array('z', 'a%', 'k_', '%', 'aaaaaaaaaa');
foreach (array_keys($keys) as $k) {
  for ($n = 1; $n <= strlen($k); $n++) $patterns[] = substr($k,0,$n);
}
$patterns = array_unique(array_map('strval', $patterns));
$fail = 0;
foreach ($patterns as $p) {
  $starts = function($rec) use ($p) { return substr($rec[0],0,strlen($p)) == $p; };
  // old behavior: case-insensitive LIKE, then the caller's prefix filter
  $old = $db->prepare('select * from t where key LIKE ? order by lnum,rowid');
  $old->execute(array($p . '%'));
  $want = array();
  foreach ($old as $m) {
    $rec = array($m['key'],$m['lnum'],$m['data']);
    if ($starts($rec)) { $want = array($rec); break; }
  }
  if ($dal->get3($p, $starts) !== $want) { echo "FAIL first match differs for '$p'\n"; $fail = 1; }
}
$all = $dal->get3('k');
if (!$all) { echo "FAIL get3('k') returned nothing\n"; $fail = 1; }
foreach ($all as $rec) {
  if ($rec[0][0] !== 'k') { echo "FAIL get3('k') returned {$rec[0]}\n"; $fail = 1; break; }
}
$plan = $dal->file_db->query("explain query plan select * from t where key LIKE 'ka%' order by lnum,rowid")->fetchAll();
if (strpos($plan[0]['detail'], 'INDEX datum (key>') === false) {
  echo "FAIL index on key not used: {$plan[0]['detail']}\n"; $fail = 1;
}
$dal->close(); $dal = null; $db = null; $old = null; $ins = null;
array_map('unlink', glob("$tmp/*"));
rmdir($tmp);
echo $fail ? "get3 check FAIL\n" : 'get3 check OK (' . count($patterns) . " prefixes)\n";
exit($fail);
