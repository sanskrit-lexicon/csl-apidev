<?php
/* dal.php  Apr 28, 2015 Multidictionary access to sqlite Databases
 June 4, 2015 - use pywork/html/Xhtml.sqlite
 May 10, 2015 - also allow use of web/sqlite/X.sqlite
 June 29, 2018. Recode as a class.
*/
require_once('dictinfo.php');
require_once('dbgprint.php');
class Dal {
 public $dict;
 public $dictinfo;
 public $sqlitefile;
 public $file_db, $file_db_xml,$status;
 public $dbg=false;
 public $dbname; 
 public $tabname;  # name of table in sqlitefile. 
 public $tabid;    # name of 'id' key used by getgeneral
 // 01-28-2020
 public $keydoc_file, $keydoc_db,$keydoc_tabname,$keydoc_tabid;
 public $devFlag; // development version if True.
 // dbname is assumed to be for auxiliary sqlite data, such as
 // abbreviations  xab.sqlite, xath.sqlite -- new Dal('mw','mwab')
 // Not yet implemented.  Would need to modify dictinfo for filenames also.
 // 
 public function __construct($dict,$dbname=null) {
  $this->dict=strtolower($dict);
  // The dict is used as a SQL table identifier, which cannot be supplied as a
  // bound parameter. Restrict it to a safe charset so a hostile 'dict' value
  // cannot be injected into the table name. Anything else => no usable db.
  if (!preg_match('/^[a-z0-9_]+$/',$this->dict)) {
   $this->dict = '';
  }
  $this->dbname = $dbname;
  $this->dictinfo = ($this->dict !== '') ? new DictInfo($this->dict) : new DictInfo('');
  $sqlitedir = ($this->dict !== '' && (!property_exists($this->dictinfo, 'dictstatus') || $this->dictinfo->dictstatus === 200)) ? $this->dictinfo->sqlitedir : '';
  if (isset($_REQUEST['dev']) && ($_REQUEST['dev'] == 'yes')) {
   $this->devFlag = True;
  }else {
   $this->devFlag = False;
  }
  if ($sqlitedir === '') {
   $this->sqlitefile = '';
   $this->tabname = $this->dict;
   $this->tabid = 'key';
   $this->status = false;
   $this->file_db = null;
   return;
  }
  if ($dbname == null) {
   $this->sqlitefile = "$sqlitedir/{$this->dict}.sqlite";
   $this->tabname = $this->dict;
   $this->tabid = 'key';
   dbgprint($this->dbg,"Dal construct. sqlitefile={$this->sqlitefile}, tabname={$this->tabname}\n");
   // 01-28-2020
   $this->keydoc_file = "$sqlitedir/keydoc.sqlite";
   $this->keydoc_tabname = 'keydoc';
   $this->keydoc_tabid = 'key';
  }else if ($dbname == "ab") {
   $this->tabname = $this->dict . "ab";
   $this->sqlitefile = "$sqlitedir/{$this->tabname}.sqlite";
   $this->tabid = 'id';
  }else if ($dbname == "bib") {  // author file for pwg, pw
   $this->tabname = $this->dict . "bib";
   $this->sqlitefile = "$sqlitedir/{$this->tabname}.sqlite";
   $this->tabid = 'id';
  }else if ($dbname == "authtooltips") {  // author file for mw,ap90,ben
   $this->tabname = $this->dict . "authtooltips";
   $this->sqlitefile = "$sqlitedir/{$this->tabname}.sqlite";
   $this->tabid = 'key';
  }else { // unknown $dbname
   $this->file_db = null;
   $this->status=false;
   return;
  }
  // connection to sqlitefile
  $dbg=false;
  if ($this->sqlitefile && file_exists($this->sqlitefile)) {
  try {
   $this->file_db = new PDO('sqlite:' .$this->sqlitefile);
   $this->file_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
   $this->file_db->exec('PRAGMA query_only = ON; PRAGMA temp_store = MEMORY; PRAGMA cache_size = -16000; PRAGMA mmap_size = 67108864;');
   dbgprint($dbg,"dal.php: opened " . $this->sqlitefile . "\n");
   $this->status=true;
   $this->file_db_xml = $this->file_db;
   //dbgprint(true,"dal.php. opened {$this->sqlitefile}\n");
  } catch (PDOException $e) {
   $this->file_db = null;
   $this->file_db_xml = $this->file_db;  
   dbgprint($dbg,"dal.php: Cannot open " . $this->sqlitefile . "\n");
   $this->status=false;
  }
 } else {
   $this->file_db = null;
   $this->file_db_xml = null;
   #dbgprint($dbg,"dal.php: Cannot open " . $this->sqlitefile . "\n");
   $this->status=false;
 }
  // connection to keydoc file
  //$dbg=false;
  if ($this->keydoc_file && file_exists($this->keydoc_file) && $this->devFlag) {
  try {
   $this->keydoc_db = new PDO('sqlite:' .$this->keydoc_file);
   $this->keydoc_db->exec('PRAGMA query_only = ON;');
   $this->keydoc_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
   dbgprint($dbg,"dal.php: opened " . $this->keydoc_file . "\n");
   #$this->status=true;
  } catch (PDOException $e) {
   $this->keydoc_db = null;
   dbgprint($dbg,"dal.php: Cannot open " . $this->keydoc_file . "\n");
   #$this->status=false; // 01-28-2020  currently, keydoc is optional
  }
 } else {
   $this->keydoc_db = null;
   dbgprint($dbg,"dal.php: File does not exist. Cannot open " . $this->keydoc_file . "\n");
   #$this->status=false; // 01-28-2020  currently, keydoc is optional
 }
 }
 public function close() {
  if ($this->file_db) {
   $this->file_db = null;  //ref: //php.net/manual/en/pdo.connections.php
  }
  if ($this->keydoc_db) {
   $this->keydoc_db = null;  //ref: //php.net/manual/en/pdo.connections.php
  }
  if ($this->file_db_xml) { // not sure of usage here
   $this->file_db_xml = null;  
  }
 }
 public function get($sql,$params=array()) {
  $ansarr = array();
  if (!$this->file_db) {
   //"file_db is null for $this->sqlitefile.
   return $ansarr;
  }
  // Always go through a prepared statement so callers can bind values safely.
  try {
   $stmt = $this->file_db->prepare($sql);
   $stmt->execute($params);
  } catch (PDOException $e) {
   return $ansarr;
  }
  foreach($stmt as $m) {
   $rec = array($m['key'],$m['lnum'],$m['data']);
   $ansarr[]=$rec;
  }
  return $ansarr;
 }
 public function get_xml($sql,$params=array()) {
  $ansarr = array();
  if (!$this->file_db_xml) {
   dbgprint($this->dbg, "file_db_xml is null. sqlitefile={$this->sqlitefile}\n");
   return $ansarr;
  }
  try {
   $stmt = $this->file_db_xml->prepare($sql);
   $stmt->execute($params);
  } catch (PDOException $e) {
   return $ansarr;
  }
  foreach($stmt as $m) {
   $rec = array($m['key'],$m['lnum'],$m['data']);
   $ansarr[]=$rec;
  }
  return $ansarr;
 }
 public function get1($key) {
  // Returns associative array for the records in dictionary with this key
  $sql = "select * from {$this->dict} where key=:key order by lnum";
  return $this->get($sql,array(':key'=>$key));
 }
 /**
  * Batch version of get1(): returns array<string, array> keyed by headword.
  */
 public function get1_batch(array $keys) {
  $byKey = array();
  $unique = array_values(array_unique(array_filter($keys, function($k) {
   return is_string($k) && $k !== '';
  })));
  if (empty($unique) || !$this->file_db) {
   return $byKey;
  }
  foreach ($unique as $k) {
   $byKey[$k] = array();
  }
  foreach (array_chunk($unique, 500) as $chunk) {
   $placeholders = implode(',', array_fill(0, count($chunk), '?'));
   $sql = "select * from {$this->dict} where key IN ($placeholders) order by lnum";
   $rows = $this->get($sql, $chunk);
   foreach ($rows as $rec) {
    $byKey[$rec[0]][] = $rec;
   }
  }
  return $byKey;
 }
 public function get1_xml($key) {
  // Returns associative array for the records in dictionary with this key
  $sql = "select * from {$this->dict} where key=:key order by lnum";
  dbgprint($this->dbg, "get1_xml, sql=$sql\n");
  return $this->get_xml($sql,array(':key'=>$key));
 }

 public function get2($L1,$L2) {
  //  Used in listhier
  // returns an array of records, one for each L-value in the range
  // $L1 <= $L <= $L2
  // each record is an array with three elements: key,lnum,data
  // $L1,$L2 are numeric lnum bounds; cast to float so they cannot inject SQL.
  $L1 = (float)$L1; $L2 = (float)$L2;
  $sql="select * from {$this->dict} where  $L1 <= lnum and lnum <= $L2  order by lnum";
  return $this->get($sql);
 }
 private function escape_like($key) {
  return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string)$key);
 }
 public function get3($key,$accept=null) {
  // returns an array of records, which start like $key (case-sensitive).
  // With $accept, returns only the first record for which $accept($rec) is
  // true, and stops reading there.
  if (!$this->file_db) {
   return array();
  }
  // Without this pragma LIKE cannot use the index on key: full table scan.
  $this->file_db->query("PRAGMA case_sensitive_like=true;");
  $sql = "select * from {$this->dict} where key LIKE :pat ESCAPE '\\' order by lnum,rowid";
  $params = array(':pat'=>$this->escape_like($key) . '%');
  if ($accept === null) {
   return $this->get($sql,$params);
  }
  try {
   $stmt = $this->file_db->prepare($sql);
   $stmt->execute($params);
   foreach($stmt as $m) {
    $rec = array($m['key'],$m['lnum'],$m['data']);
    if ($accept($rec)) {
     return array($rec);
    }
   }
  } catch (PDOException $e) {
   // same contract as get(): return empty, but log the cause
   error_log("Dal::get3 SQL failure on {$this->sqlitefile}: " . $e->getMessage());
  }
  return array();
 }

 public function get3a_keydoc($key,$max) {
  // returns an array of records, which start like $key
  // Setting a pragma must for case_sensitive
  $dbg=False;
  $db = $this->keydoc_db;
  if ($db == null) {return array();}
  $pragma="PRAGMA case_sensitive_like=true;";
  $db->query($pragma);
  $max = max(1, (int)$max); // LIMIT cannot be a bound parameter; force positive integer
  $sql = " select * from {$this->keydoc_tabname} where {$this->keydoc_tabid} LIKE :pat ESCAPE '\\' LIMIT $max";
  dbgprint($dbg,"get3a_keydoc: sql=$sql\n");
 $stmt = $db->prepare($sql);
 $stmt->execute(array(':pat'=>$this->escape_like($key) . '%'));
 $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
 dbgprint($dbg,"get3a_keydoc $key->" . count($rows) . "\n");
 $keys = array();
 foreach($rows as $m) {
  // expect th
  // $m[1] is a string.  A comma-separated list of keys
  $newkeys = explode(",",$m['data']);
  dbgprint($dbg,"{$m['key']} -> {$m['data']}\n");
  foreach($newkeys as $newkey) {
   $keys[] = $newkey;
  }
 }
 // Now, access xxx.sqlite for each key
 $arr = array();
 foreach($keys as $key1) {

  $sql = " select * from {$this->dict} where key=:key order by lnum;" ;
  $ans1 = $this->get($sql,array(':key'=>$key1));
  dbgprint($dbg,"get3a_keydoc($key1) ans1 has " . count($ans1) . "results\n");
  if (count($ans1) > 0) {
   $rec = $ans1[0];
   $lnum = floatval($rec[1]);
   $lnum1 = $lnum * 1000.0;
   $sortkey = intval($lnum1);
   $arr[$sortkey] = $ans1[0];
   dbgprint($dbg,"get3a_keydoc($key): $sortkey\n");
  }
 }
 ksort($arr);
 $ansarr = array();
 $nrecs = 0;
 foreach($arr as $x=>$rec) {
  $ansarr[] = $rec;
  $nrecs = $nrecs + 1;
  if ($nrecs >= $max) {
   break;
  }
 }
 
 return $ansarr;
 }

 public function get3a($key,$max) {
  // returns an array of records, which start like $key
  // Setting a pragma for case_sensitive
  $dbg=False;
  if ($this->keydoc_db != null) {
   dbgprint($dbg,"get3a: using get3a_keydoc\n");
   return $this->get3a_keydoc($key,$max);
  }
  dbgprint($dbg,"get3a: keydoc not available\n");
  
  $db = $this->file_db;
  if (!$db) { return array(); }
  $pragma="PRAGMA case_sensitive_like=true;";
  $db->query($pragma);
  $max = max(1, (int)$max); // LIMIT cannot be a bound parameter; force positive integer
  $sql = " select * from {$this->dict} where key LIKE :pat ESCAPE '\\' order by lnum LIMIT $max";
  return $this->get($sql,array(':pat'=>$this->escape_like($key) . '%'));
 }
 public function prev_get3a($key,$max) {
  // returns an array of records, which start like $key
  // Setting a pragma must for case_sensitive
  if (!$this->file_db) { return array(); }
  $pragma="PRAGMA case_sensitive_like=true;";
  $this->file_db->query($pragma);
  $max = max(1, (int)$max); // LIMIT cannot be a bound parameter; force positive integer
  $sql = " select * from {$this->dict} where key LIKE :pat ESCAPE '\\' order by lnum LIMIT $max";
  return $this->get($sql,array(':pat'=>$this->escape_like($key) . '%'));
 }

 public function get3b($key,$max) {
 /*
 returns an array of records, where 'key' is like $key
 The wildcards for sqlite are: 
   (ref=https://www.sqlitetutorial.net/sqlite-like/)
 The percent sign % wildcard matches any sequence of zero or more characters.
 The underscore _ wildcard matches any single character.
 Setting a pragma for case_sensitive
*/
  if (!$this->file_db) { return array(); }
  $pragma="PRAGMA case_sensitive_like=true;";
  $this->file_db->query($pragma);
  $max = max(1, (int)$max); // LIMIT cannot be a bound parameter; force positive integer
  // $key may already contain % / _ wildcards supplied by the caller.
  $sql = " select * from {$this->dict} where key LIKE :pat order by lnum LIMIT $max";
  return $this->get($sql,array(':pat'=>$key));
 }

 public function get3c($key,$max) {
 /*
 returns an array of records, where 'key' is like $key
 The wildcards for sqlite are: 
   (ref=https://www.sqlitetutorial.net/sqlite-like/)
 The percent sign % wildcard matches any sequence of zero or more characters.
 The underscore _ wildcard matches any single character.
 Setting a pragma for case_sensitive
 get3c differs from get3a by:
   select distinct key
*/
  $pragma="PRAGMA case_sensitive_like=true;";
  $this->file_db->query($pragma);
  $max = (int)$max; // LIMIT cannot be a bound parameter; force integer
  # $sql = " select distinct key from {$this->dict} where key LIKE '$key%' order by lnum LIMIT $max";
  $sql = " select distinct key from {$this->dict} where key LIKE :pat LIMIT $max";
  return $this->get3c_helper($sql,array(':pat'=>$key . '%'));
 }
 public function get3c_helper($sql,$params=array()) {
  $ansarr = array();
  if (!$this->file_db) {
   //"file_db is null for $this->sqlitefile.
   return $ansarr;
  }
  try {
   $stmt = $this->file_db->prepare($sql);
   $stmt->execute($params);
  } catch (PDOException $e) {
   return $ansarr;
  }

  foreach($stmt as $m) {
   #$rec = array($m['key'],$m['lnum'],$m['data']);
   $ansarr[]=$m['key'];
  }
  return $ansarr;

 }

 public function get4a($lnum0,$max) {
  //  Used in listhier
  // in mw, with L=99930.1, $lnum0 appears as if L=99930.1000000001
  // To guard against this, we round lnum0 to 3 decimal places.
  //  [This is consistent with the schema definition]
  // Cannot pass null to round (php 8.1.10).
  if ($lnum0 == null) {
   $lnum1 = 0;
  } else {
   $lnum1 = round($lnum0,3);
  }
  $max = (int)$max; // LIMIT cannot be a bound parameter; force integer
  $sql = "select * from {$this->dict} where (lnum < '$lnum1') order by lnum DESC LIMIT $max";
  return $this->get($sql);
 }
 public function get4b($lnum0,$max) {
  //  Used in listhier
  // in mw, with L=99930.1, $lnum0 appears as if L=99930.1000000001
  // To guard against this, we round lnum0 to 3 decimal places.
  //  [This is consistent with the schema definition]
  // Cannot pass null to round (php 8.1.10).
  if ($lnum0 == null) {
   $lnum1 = 0;
  } else {
   $lnum1 = round($lnum0,3);
  }
  $max = (int)$max; // LIMIT cannot be a bound parameter; force integer
  $sql = "select * from {$this->dict} where ('$lnum1' < lnum) order by lnum LIMIT $max";
  return $this->get($sql);
 }
 /* Alternate test version for mw
   Jul 19, 2015
 */
public function get1_keydoc_keys($key) {
 // 01-28-2020.  using keydoc.sqlite database and xxx.sqlite
 $dbg=False;
  $pragma="PRAGMA case_sensitive_like=true;";
  $this->keydoc_db->query($pragma);
  $sql = " select data from {$this->keydoc_tabname} where {$this->keydoc_tabid}=:key;";
 $stmt = $this->keydoc_db->prepare($sql);
 $stmt->execute(array(':key'=>$key));
 $result = $stmt->fetchAll(PDO::FETCH_NUM);
 // $result is an array; expect it to be of length = 0 or 1
 $keys = array();
 foreach($result as $m) {
  // expect th
  // $m is a string.  A comma-separated list of keys
  $newkeys = explode(",",$m[0]);
  foreach($newkeys as $newkey) {
   $keys[] = $newkey;
  }
 }
return $keys;
}
public function get1_keydoc($key) {
 $keys = $this->get1_keydoc_keys($key);
 if (empty($keys)) {
  return array();
 }
 $recsByKey = $this->get1_batch($keys);
 return $this->assemble_keydoc_recs($keys, $recsByKey);
}
protected function assemble_keydoc_recs(array $subkeys, array $recsByKey) {
 $dbg = False;
 $recs = array();
 $nrecs = 0;
 foreach ($subkeys as $k) {
  $recs1 = isset($recsByKey[$k]) ? $recsByKey[$k] : array();
  foreach ($recs1 as $rec) {
   $data = $rec[2];
   if (preg_match('/<alt>/', $data)) {
    continue;
   }
   $lnum = floatval($rec[1]);
   $lnum1 = $lnum * 1000.0;
   $sortkey = intval($lnum1);
   $recs[$sortkey] = $rec;
   $nrecs = $nrecs + 1;
  }
 }
 dbgprint($dbg, "nrecs=$nrecs\n");
 ksort($recs);
 return array_values($recs);
}
public function get1_mwalt_batch(array $keys) {
 $unique = array_values(array_unique(array_filter($keys, function($k) {
  return is_string($k) && $k !== '';
 })));
 $out = array();
 if (empty($unique)) {
  return $out;
 }
 if ($this->keydoc_db) {
  $pragma = "PRAGMA case_sensitive_like=true;";
  $this->keydoc_db->query($pragma);
  $subkeysByInput = array();
  $allSubkeys = array();
  foreach (array_chunk($unique, 500) as $chunk) {
   $placeholders = implode(',', array_fill(0, count($chunk), '?'));
   $sql = "select {$this->keydoc_tabid}, data from {$this->keydoc_tabname} where {$this->keydoc_tabid} IN ($placeholders);";
   $stmt = $this->keydoc_db->prepare($sql);
   $stmt->execute($chunk);
   foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
    $inKey = $row[0];
    $parts = array_filter(explode(',', $row[1]), function($p) { return $p !== ''; });
    if (!isset($subkeysByInput[$inKey])) {
     $subkeysByInput[$inKey] = array();
    }
    foreach ($parts as $p) {
     $subkeysByInput[$inKey][] = $p;
     $allSubkeys[] = $p;
    }
   }
  }
  $recsBySubkey = $this->get1_batch($allSubkeys);
  foreach ($unique as $k) {
   $subs = isset($subkeysByInput[$k]) ? $subkeysByInput[$k] : array();
   $out[$k] = empty($subs) ? array() : $this->assemble_keydoc_recs($subs, $recsBySubkey);
  }
 } else {
  $prefetched = $this->get1_batch($unique);
  foreach ($unique as $k) {
   $recs = isset($prefetched[$k]) ? $prefetched[$k] : array();
   $out[$k] = $this->get1_mwalt_prev($k, $recs);
  }
 }
 // Inflected-citation fallback, same as get1_mwalt() (#229 follow-up):
 // batch callers querying stems against SKD-style keys get the same
 // variant retry on exact miss, so one server pull covers both paths.
 foreach ($unique as $k) {
  if (!empty($out[$k])) {
   continue;
  }
  foreach (self::inflected_key_variants($k) as $variant) {
   $recs = $this->get1_mwalt($variant);
   if (!empty($recs)) {
    $out[$k] = $recs;
    break;
   }
  }
 }
 return $out;
}
public function get1_mwalt($key) {
 // Exact lookup first; on a miss, retry inflected citation-form variants.
 // Dictionaries like SKD/VCP store inflected headwords in the key column
 // (agniH, not agni — see getsuggest output), while callers query stems;
 // servepdf key lookup then found no page ("page 0000 not found in SKD",
 // issue #229). Variants are tried only after an exact miss, so dicts with
 // bare-stem keys (MW) are unaffected.
 $recs = $this->get1_mwalt_exact($key);
 if (!empty($recs)) {
  return $recs;
 }
 foreach (self::inflected_key_variants($key) as $variant) {
  $recs = $this->get1_mwalt_exact($variant);
  if (!empty($recs)) {
   return $recs;
  }
 }
 return $recs;
}
public static function inflected_key_variants($key) {
 $variants = array($key . 'H', $key . 'm');
 if ($key !== '' && substr($key, -1) === 'M') {
  $variants[] = substr($key, 0, -1) . 'H';
 }
 return array_values(array_unique(array_diff($variants, array($key))));
}
private function get1_mwalt_exact($key) {
 // 05-03-2018. Based on dal_get1_mwalt.php of apidev
 // This code initially copied from mw/web/webtc/dal_sqlite.php
 // and adjusted for use within Dal class.
 // 01-28-2020.  replaced
$dbg=False;
if ($this->keydoc_db) { // use keydoc if it is available
 return $this->get1_keydoc($key);
}else {
 return $this->get1_mwalt_prev($key);
}
}
public function get1_mwalt_prev($key, $prefetchedRecs = null) {
$dbg=False;
# first step is to call the original dal_mw1_get1
$recs = ($prefetchedRecs !== null) ? $prefetchedRecs : $this->get1($key);
$nrecs = count($recs);
// 07-15-2018. When no recs found, return $recs
if ($nrecs == 0) {
 return $recs;
}
// Step 1: fill in forward gaps in $recs
$newitems=array();
for($i=0;$i<$nrecs-1;$i++) {
 $item0 = $recs[$i];  // key,lnum,data
 $item1 = $recs[$i+1];
 $newitems[] = $item0;
 $lnum1 = $item1[1];
 while(True) {
  $lnum0 = $item0[1];
  $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
  $item00 = $item0[0];
  dbgprint($dbg,"Chk 1: $lnum0, $hcode0, $item00\n");
  $temprecs = $this->get4b($lnum0,1);
  if(count($temprecs) != 1) { // only at last record in database
   break;
  }
  $rec = $temprecs[0]; // key,lnum,data
  $lnum = $rec[1];
  if ($lnum == $lnum1) {
   break;
  }
  $hcode = $this->dal_mw1_hcode($rec[2]);
  if (strlen($hcode) != 3) { //is $hcode like HnA, HnB, HnC ?
   break;
  }
  if(substr($hcode0,0,2) != substr($hcode,0,2)) {
   break;
  }
  // We have another rocord
  $newitems[] = $rec;
  $item0 = $rec;
 } // while True
} // for($i)
// Add the last record of $dispItems
$item0 = $recs[$nrecs-1];
$newitems[] = $item0;
if ($dbg) {
 $lnum0 = $item0[1];
 $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
 $item00 = $item0[0];
 dbgprint($dbg,"Chk 1-LAST: $lnum0, $hcode0, $item00\n");
}
// Add any records after last record of $dispItems
 while(True) {
  $lnum0 = $item0[1];
  $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
  $this->get4b($lnum0,1);
  $temprecs = $this->get4b($lnum0,1);
  if(count($temprecs) != 1) { // only at last record in database
   break;
  }
  $rec = $temprecs[0]; // key,lnum,data
  $lnum = $rec[1];
  if ($lnum == $lnum1) {
   break;
  }
  $hcode = $this->dal_mw1_hcode($rec[2]);
  if (strlen($hcode) != 3) { //is $hcode like HnA, HnB, HnC ?
   break;
  }
  if(substr($hcode0,0,2) != substr($hcode,0,2)) {
   break;
  }
  // We have another rocord
  $newitems[] = $rec;
  $item0 = $rec;
  if ($dbg) {
   $lnum0 = $item0[1];
   $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
   $item00 = $item0[0];
   dbgprint($dbg,"Chk 1-extra: $lnum0, $hcode0, $item00\n");
  }
 } // end while
// reset $recs as $newitems
$recs = $newitems;
$nrecs = count($recs);
// Step 2. fill in backward gaps in $recs
//    Similar to Step 1, but backwards
$newitems = array();
for($i=$nrecs-1;$i>0;$i--) {
 $item0 = $recs[$i];  // key,lnum,data
 $item1 = $recs[$i-1];
 $newitems[] = $item0;
 $lnum1 = $item1[1];
 while(True) {
  $lnum0 = $item0[1];
  $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
  dbgprint($dbg,"Chk 2: $lnum0, $hcode0, $item00\n");
  $item00 = $item0[0];
  $temprecs = $this->get4a($lnum0,1);
  if(count($temprecs) != 1) { // only at last record in database
   break;
  }
  $rec = $temprecs[0]; // key,lnum,data
  $lnum = $rec[1];
  if ($lnum == $lnum1) {
   break;
  }
  $hcode = $this->dal_mw1_hcode($rec[2]);
  if (strlen($hcode0) != 3) { //is $hcode0 like HnA, HnB, HnC ?
   break;
  }
  if(substr($hcode0,0,2) != substr($hcode,0,2)) {
   break;
  }
  // We have another rocord
  $newitems[] = $rec;
  if ($lnum0 == $lnum) {
    break;  // 2017-07-24  ? why needed
  }
  $item0 = $rec;
 } // while True
} // end step 2
// Add the first record 
$item0 = $recs[0];
$newitems[] = $item0;
// Get ones occurring Before first record 
if ($dbg) {
 $lnum0 = $item0[1];
 $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
 $item00 = $item0[0];
 dbgprint($dbg,"Chk 2-LAST: $lnum0, $hcode0, $item00\n");
}

 while(True){
  $lnum0 = $item0[1];
  $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
  $item00 = $item0[0];
  dbgprint($dbg,"Chk 2a: $lnum0, $hcode0, $item00\n");
  $temprecs = $this->get4a($lnum0,1);
  if(count($temprecs) != 1) { // only at last record in database
   break;
  }
  $rec = $temprecs[0]; // key,lnum,data
  $lnum = $rec[1];
  /* why skip this ?
  if ($lnum == $lnum1) {
   break;
  }
  */
  $hcode = $this->dal_mw1_hcode($rec[2]);
  if (strlen($hcode0) != 3) { //is $hcode like HnA, HnB, HnC ?
   break;
  }
  if(substr($hcode0,0,2) != substr($hcode,0,2)) {
   break;
  }
  // We have another rocord
  $newitems[] = $rec;
  /*
  if ($lnum0 == $lnum) {
    break;  // 2017-07-24  ? why needed
  }
  */
  $item0 = $rec;
  if ($dbg) {
   $lnum0 = $item0[1];
   $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx
   $item00 = $item0[0];
   dbgprint($dbg,"Chk 2-extra: $lnum0, $hcode0, $item00\n");
  }
 }
// newitems is 'backwards' lnum order. Get it back in forward lnum order
$nitems = count($newitems);
$newitems1=$newitems;
$newitems=array();
for($i=$nitems-1;$i>=0;$i--) {
 $newitems[]=$newitems1[$i];
 if ($dbg) {
  $item0 = $newitems1[$i];
  $lnum0 = $item0[1];
  $hcode0 = $this->dal_mw1_hcode($item0[2]); // data = <Hx>{rest} ==> Hx  
  $item00 = $item0[0];
  dbgprint($dbg,"Chk 3: $lnum0, $hcode0, $item00\n");
 }
}
 $ans=$newitems;
 return $ans;
}

public function dal_mw1_hcode($data){
 if (preg_match('/^<(H.*?)>/',$data,$matches)) {
  return $matches[1];
 }else {
  return ""; // should not happen
 }
} 
public function getgeneral($key,$table) {
  if (!$this->file_db) {
   //"file_db is null for $this->sqlitefile.
   return array();
  }
#$sql = "select * from $table where id='$key'";
// $table is a SQL identifier (cannot be bound); restrict to a safe charset.
if (!preg_match('/^[A-Za-z0-9_]+$/',$table)) { return array(); }
$sql = "select * from $table where {$this->tabid}=:key";
$stmt = $this->file_db->prepare($sql);
$stmt->execute(array(':key'=>$key));
$ansarr = array();
foreach($stmt as $m) {
 $ansarr[] = $m;
}
return $ansarr;
}
}
?>
