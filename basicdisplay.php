<?php
// H4227 A1 (H3487 audit): report everything; notices/warnings go to the
// error log, never the response body. The old blanket suppression hid real
// defects; display_errors=0 preserves the original 'Peter Scharf Mac'
// concern (no diagnostics in output).
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
?>
<?php
/*
// web/webtc/basicdisplay.php
// The main function basicDisplay constructs an HTML table from
// an array of data elements.
// Each of the  data elements is a string which is valid XML.
// The XML is processed using the XML Parser routines (see PHP documentation)
// This XML string is further assumed to be in UTF-8 encoding.
// July 2, 2018 - begin universal version of BasicDisplay.  Objective is
// for this to work for all Cologne dictionaries.
// Aug 7, 2020.  Restructure under assumption that input to
// constructor is either a string or an array of strings.
// Nov 20, 2023. abch, nmmb
*/
require_once("dbgprint.php");
require_once("parm.php");
class BasicDisplay {
 public $parentEl;
 public $row;
 public $row1;
 public $row1x;
 public $pagecol;
 public $dbg;
 public $inSanskrit;
 public $inkey2;
 public $table;
 public $dict;
 public $sdata; // class to use for Sanskrit
 public $filterin; // transcoding for output
 public $key; // the original key being searched for
 public $basicOption,$serve;
 public $getParms,$status,$html;
 public $mwx; // whitney/westergaard links
public function __construct($key,$string_or_array,$filterin,$dict) {
 
 $this->key = $key;
 $this->dict = $dict;
 $this->filterin = $filterin;
 $this->getParms = new Parm();
 $this->basicOption = $this->getParms->basicOption;
 $this->serve = $this->getHrefPage_serve();
 
 $this->pagecol="";
 $this->dbg=false;
 $this->inSanskrit=false;
 if ($filterin == "deva") {
 /* use $filterin to generate the class to use for Sanskrit (<s>) text 
    This let's us use siddhanta font for Devanagari.
    $this->sdata is used later.
 */
  $this->sdata = "sdata_siddhanta"; // consistent with font.css
 }else if (($filterin == 'roman')&&($this->dict == 'mw')) {
  $this->sdata = "sdata_italic_iast";
 } else {
  $this->sdata = "sdata"; // default.
 }
 $sdata = $this->sdata;

 // The constructed html is in public variable $table.
 // $this->table is the instance variable
 // H1523: escape key for HTML (init_inputs_key strips <> but not quotes/&).
 $key_html = $this->htmlspecial($key);
 if (in_array($this->dict,array('ae','mwe','bor'))) {
  // no transliteration of $key for English headword
  $this->table = "<h1>&nbsp;$key_html</h1>\n";
 }else {
  $this->table = "<h1 class='$sdata'>&nbsp;<SA>$key_html</SA></h1>\n";
 }
 $this->table .= "<table class='display'>\n";

 if (is_string($string_or_array)) {
  $matches = array($string_or_array);
 }else if (is_array($string_or_array)) {
  if (count($string_or_array) == 0) {
   $matches = array();
  }else {
   // take only first item
   $matches = array($string_or_array[0]);
  }
 }else {
  $matches = array();
 }
 
 $ntot = count($matches);  // either 0 or 1.
 // Associative array. keys are:
 // status 
 // mw whitney/westergaard links -- currently requires dict == mw
 // 
 $this->status = true;
 $this->mwx = "";
 $this->row = "";
 $this->row1 = "";
 $this->html = "";
 $i = 0;
 while($i<$ntot) {
  $linein=$matches[$i];
  // a line of data from xxx.xml, after adjustments by basicadjust.php
  $line=$linein;
  
  dbgprint($this->dbg,"basicdisplay: line[$i+1]=$line\n");
  $line=trim($line);
  $l0=strlen($line);
  $this->row = "";
  $this->row1 = "";
  $this->row1x = "";
  if ($dict == 'mw') {
   $row1x = $this->mw_extra_line($line);
   $this->row1x = $row1x;
  }else if ($dict == 'mci') {
   $row1x =  $this->mci_extra_line($line);
   $this->row1x = $row1x;
  }else {
   $row1x = "";
  }
  $this->inSanskrit=false;
  $this->inkey2 = false;
  // initialize parser
  $p = xml_parser_create('UTF-8');
  xml_set_element_handler($p,array($this,'sthndl'),array($this,'endhndl'));
  xml_set_character_data_handler($p,array($this,'chrhndl'));
  xml_parser_set_option($p,XML_OPTION_CASE_FOLDING,FALSE);
  
  dbgprint($this->dbg,"chk 1\n");
  // parse
  if (!xml_parse($p,$line)) {
   // Respect the debug flag: previously this forced dbgprint(true,...) on
   // every malformed entry, which silently appended the raw record to the
   // repo-root dbg_apidev.txt log in production. Keep diagnostics behind $dbg.
   dbgprint($this->dbg,"basicdisplay.php: xml parse error\nline=$line\n");
   $row = $line;
   $this->status = false;
   // User-facing fallback: don't leak the internal filename, and don't blank
   // the entry — show its text with markup stripped so a single bad record
   // degrades gracefully instead of breaking the display.
   $this->html = "<p>" . htmlspecialchars(strip_tags($line)) . "</p>";
   return;
  }
  dbgprint($this->dbg,"chk 2\n");
  if (PHP_VERSION_ID < 80000) { xml_parser_free($p); }
  dbgprint($this->dbg,"chk 3\n");
  $this->table .= "<tr>";
  $this->table .= "<td>";
  // $style = "background-color:beige";
  $style = ""; // none  
  // Since style is "", the use of $style below has no impact on display
  // in browser.
  $row1a = "";
  if ($this->dict == 'mw') {
   /* adjust $this->row */
   $this->mw_row_key_adjust($line);
   $row1a = "";
   if ($this->row1 != "") {
    $row1a = "<span style='$style'>{$this->row1}</span>";
   }
   if ($row1x != "") {
    $row1a = "$row1a<br/>\n$row1x";
   }
   if ($row1a != "") {
    $this->table .= "$row1a<br/>\n{$this->row}\n";
   }else {
    $this->table .= "{$this->row}\n";
   }
   /* Summary for MW. Note that row1 is NEVER the empty string
    row1x can be empty (usual) or not-empty (Whitney, Westergaard links)
    if row1x is not empty, then
      table = row1 <br> row1x <br> row
    if row1x is empty, then
      table = row1 <br> row
   */
  } else {
   $row1a = "<span style='$style'>{$this->row1}</span>";
   $this->table .= "$row1a\n<br/>{$this->row}\n";
   /* table = row1 + <br> + row */
  }
  /*  row1, row
  */
  $this->table .= "</td>";
  // This is so that there will be no need for a horizontal scroll. 12-14-2017
  $this->table .= "<td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</td>";
  $this->table .= "</tr>";
  $i++;
 }
 $this->table .= "</table>\n";
 // dbgprint(true,"basicdisplay: table=\n{$this->table}\n");
}

 public function getline_key1($line) {
  if (preg_match('|<key1>(.*?)</key1>|',$line,$matches)) {
   $key1 = $matches[1];
   return $key1;
  }else {
   return $this->key;
  }
 }
 public function mw_row_key_adjust($line){
  $keyline = $this->getline_key1($line);
  if ($keyline == $this->key) {
   return; // no adjustment
  }
  //Do something to visually distinguish (exclude) this line.
  // modify $this->row
  $row = $this->row;
  $style = "background-color:rgb(235,235,235)"; # 235
  $this->row = "<span style='$style'>$row</span>";
  return;  // not implemented
 }
 public function sthndl_div($attribs) {
  // 07-05-2018. This function is still dictionary specific
  // 07-06-2023. Change indent code for gra (see also endhdl function
   $n=$attribs['n'];
   if ($this->dict == 'gra') {
    if ($n == 'H') {$indent = "1.0em";}
    else if ($n == 'P') {$indent = "2.0em"; }
    else if ($n == 'P1') {$indent = "3.0em";}
    else {$indent = "";}
    $style="padding-left:$indent;";
    return "<div style='$style'>";
   }else if ($this->dict == 'bur') {
   // 07-13-2023
    if ($n == '2') {
     $indent = "1.0em";
    } else if ($n == '3') {
     $indent = "2.0em";
    } else {
     $indent = "0.1em";
    }
    $style="padding-left:$indent;";
    return "<div style='$style'>";
   }else if ($this->dict == 'stc') {
    if ($n == 'P') {
     $indent = "1.5em"; 
    }else {
     $indent = "0.1em";
    }
    $style="padding-left:$indent;";
    return "<div style='$style'>";    
   }else if ($this->dict == 'pwg') {
     if ($n == '1') {$indent = "1.0em";}
     else if ($n == '2') {$indent = "2.0em"; }
     else if ($n == '3') {$indent = "3.0em";}
     else {$indent = "0.1em";}
     $style="padding-left:$indent;";
     return "<div style='$style'>";
   }else if ($this->dict == 'pw') {
    //  n = 1 (number div), n = 2 (English letter), n = 3 (Greek letter)
    //  n = p (prefixed form, in verbs
    if ($n == '1') {$indent = "1.5em";}
    else if ($n == '2') {$indent = "3.0em";}
    else if ($n == '3') {$indent = "4.5em";}
    else {$indent = "0.1em";}
    $style = "padding-left:$indent;";
    return "<div style='$style'>";
   }else if ($this->dict == 'ap') {
    // line break, and 
    // indent, whether 'n' is '2' or 'P' (only values allowed) 05-04-2017
    // also, n='3' 05-21-2017 
    //  Examples: n=2: akulAgamatantra
    //  n=P paRqitasvAmin
    //  n=3 agastyasaMhitA
    if ($n == '3') {
     $indent = "2.0em";
    } else if ($n == '2') {
     $indent = "1.0em";
    }else {
     $indent = "0.1em";
    }
    $style = "padding-left:$indent;";
    return "<div style='$style'>";
   }else if (in_array($this->dict,array('pd','bhs','mwe','mw72','sch','snp','vei'))) {
    //  n = lb (line break)
    //  But for 'sch', there is no n attribute  (so $n is null or undefined).
    // snp has n=lb, P, HI.  Currently all are rendered as line break.
    // vei has n=lb, P.  Both are rendered as line break.
    $ans = "<div>";
    return $ans;
   }else if (in_array($this->dict,array('wil','shs'))) {
    // line break, and 
    // indent, indent if 'n' is '2'
    // no indent if n='1' , 'E', 'lex' (for wil)
    //              n='1' , 'E', 'Poem' (for wil)
    if ($n == '2') {
     $indent="1.5em;";
    } else {
     $indent="0.1em";
    }
    $style = "padding-left:$indent;";
    return "<div style='$style'>";
   }else if (in_array($this->dict,array('gst','ieg','inm','mci'))) {
    if ($n == 'P') {$indent = "1.0em";}
    else {$indent = "0.1em"; }
    $style = "padding-left:$indent;";
    return "<div style='$style'>";
   }else if (in_array($this->dict,array('ben','pui'))) {
    // in ben, this div is an empty div. The display
    // should begin a new indented paragraph.
    // Example under dIkz and garj.
    if ($n == 'P') {$indent = "1.0em";}
    else {$indent = "0.1em";}
    $style = "padding-left:$indent;";
    return "<div style='$style'>";
   }else if (in_array($this->dict,array('skd','krm'))) {
    // for skd (only for n="F", 5 cases as of 8/23/2017)
    // Treat the same as "<F>"
    if ($n == "F") {
     $indent = "1.0em";
     $style = "padding-left:$indent;";
     return "<div style='$style' class='footnote'><b>Footnote</b> ";
    } else {
     return "<div>";
    }
   }else if ($this->dict == 'vcp') {
    // vcp needs further revision, by change to make_xml.py
    // <Picture> should not be changed to div
    if ($n == 'Picture') {
     $ans = "<div style='font-size:smaller;padding-left:1.0em;'>(Picture)";
    } else { //P, H, HI
     $ans = "<div>";
    }
    return $ans;  
   }else if ($this->dict == 'bop') {
    // n = "pfx".  Currently always a line break
    return "<div>";  
   }else if ($this->dict == 'bor') {
    // could be better.
    if ($n == "lb") {
     return "<div>";
    } else {
     return "<div style='display:inline;'>";
    } 
   }else if ($this->dict == 'pe') {
    // the div tag is empty for pe.
    if ($n == 'P') {
     // line break plus indent. 
     return "<br/>&nbsp;&nbsp;&nbsp;"; 
    }else if ($n == 'NI') {
     // two line breaks, no indent
     return "<br/><br/>"; 
    }else { 
     // $n == "lb" . line break, no indent
     return "<br/>"; 
    }
   } else if ($this->dict == 'pgn') {
    // the div tag is empty for pgn.
    if ($n == 'P') {
     // line break plus indent. 
     return "<br/>&nbsp;&nbsp;&nbsp;"; 
    }else { 
     // $n == "lb" . line break, no indent
     return "<br/>"; 
    }
   } else if ($this->dict == 'acc') {
     // line break, and 
     // indent, whether 'n' is '2' or 'P' (only values allowed) 05-04-2017
     // also, n='3' 05-21-2017 
     //  Examples: n=2: akulAgamatantra
     //  n=P paRqitasvAmin
     //  n=3 agastyasaMhitA
     if (($n == '2') || ($n=='P')) {
      return "<div style='padding-left:1.5em'>";
     }else {
      return "<div>";
     }
   } else if (in_array($this->dict,array("abch", "acph", "acsj", "nmmb"))) {
    if (isset($attribs['style'])) {
    $style=$this->htmlspecial($attribs['style']);
    $ans = "<div style='$style'>";
    } else {
     $ans = "<div>";
    } 
    return $ans;
   }else if ($this->dict == 'ap90') {
    // COLOGNE#254 (H1523): n="cont" = parenthetical continuation under a
    // compound subhead (e.g. —(tI) after —dUtaH → rAmadUtI). Deeper indent.
    // Other n values keep the historical empty-div line break.
    if ($n == 'cont') {
     return "<div style='margin-top:0.3em;padding-left:2.5em;'>";
    }
    return "<div style='margin-top:0.6em;'></div>";
   }else if ($this->dict == 'nybj') {
    // n="1" = meaning division (from [ka], [Ka], ... markers in nybj.txt)
    // show each meaning on its own line, slightly indented
    return "<div style='margin-top:0.4em;padding-left:1.0em;'>";
   }else { // default
    // currently applies to:
    // cae with <div n="p"/>
    // mw 
    // (ap90 handled above)
    return "<div style='margin-top:0.6em;'></div>";
  }
 }

 public function sthndl_elt_attribs($attribs,$elt) {
  // 11-20-2023  new function used for abch, nmmb.
  // But may have general use
  // H1523: escape attribute names/values for single-quoted HTML attrs.
  // Unescaped $val broke titles/attrs on ' and is an injection surface if
  // XML ever carried untrusted content into table/tr/td/th.
  $attrib_keys = array_keys($attribs);
  $ar = array();
  foreach($attrib_keys as $key) {
   if (!preg_match('/^[A-Za-z_][A-Za-z0-9_:-]*$/', $key)) {
    continue; // drop non-identifier attribute names
   }
   $val = $this->htmlspecial($attribs[$key]);
   array_push($ar," $key='$val'");
  }
  $a = join("",$ar);
  $ans = "<$elt$a>";
  if (false) {
   $keys = join(" ",$attrib_keys);
   echo "dbg: elt = $elt<br/>\n";
   foreach($ar as $x) {
    echo "   attrib: $x<br/>\n";
   }
   $ans1 = preg_replace('|<|','&lt;',$ans);
   echo "ans = $ans1<br/><br/>\n";
  }
  return $ans;
 }

 public function sthndl($xp,$el,$attribs) {
  // $el is one of the elements of the xml record.
  if (preg_match('/^H.+$/',$el)) {
   // In general, don't display 'H1'. But MW has different
   if ($this->dict == 'mw') {
    // For mw, do display
    // However, don't display HxA, HxB, HxC (? see 'agre')
    if (preg_match('|^H[1-4]$|',$el)) {
     $this->row1 .= "($el)";
    }
   }else {
    // for other dictionaries, don't display 
   }
  } else if ($el == "s")  {
   $this->inSanskrit = true;
  } else if ($el == "key2"){
   $this->inkey2 = true;
  } else if ($el == "b"){ 
   $this->row .= "<strong>"; 
  } else if ($el == "graverse") {
   $this->row .= "<span style='font-size:smaller; font-weight:100'>";
  } else if ($el == "gralink") {
    // H1523 + scheme allowlist: escape href and block javascript:/data:/vbscript:
    $href_raw = trim($attribs['href']);
    $href = $this->is_safe_url($href_raw) ? $this->htmlspecial($href_raw) : '#';
    $tooltip = $this->htmlspecial($attribs['n']);
    $style = 'text-decoration: none; border-bottom: 1px dotted #000;';
    $this->row .= "<a href='$href' title='$tooltip' style='$style' target='_rvlink'>";
  } else if ($el == "lanlink") {
    $href_raw = $attribs['href'];
    # A work around.  Instead of real url parameter ('&page=...'),
    # we have, in basicadjust, put '_page=...'.  change back to '&page'
    $href_raw = preg_replace('|_page|','&page',$href_raw);
    # next so line number will appear in url of displayed page.
    $href_raw = preg_replace('|_line|','&line',$href_raw);
    $href_raw = trim($href_raw);
    $href = $this->is_safe_url($href_raw) ? $this->htmlspecial($href_raw) : '#';
    $tooltip = $this->htmlspecial($attribs['n']);
    $target = $this->htmlspecial($attribs['target']);
    $this->row .= "<a href='$href' title='$tooltip' target='$target'>";
  } else if ($el == "lex"){ // m. f., etc.
   $this->row .= "<strong>"; 
  } else if ($el == "i"){
   $this->row .= "<i>"; 
  } else if ($el == "br"){
   $this->row .= "<br/>";   
  } else if ($el == "h"){
  } else if ($el == "body"){
  } else if ($el == "tail"){
  } else if ($el == "L"){
  } else if ($el == "L1"){
   // for MW only, work done elsewhere
   $this->row .= "<L1>";
  } else if ($el == "s1") {
   // currently only MW.  This has an 'slp1' attribute which could be
   // used to replace the IAST text with Devanagari. However currently
   // we just display the IAST text, so do nothing with this element
  } else if ($el == "etym") {
    $this->row .= "<i>";
  } else if ($el == "info") {
   // 10-05-2024
   if (in_array($this->dict,array('pwg'))) {
    $attrval = $attribs["n"];
    $x = '';  // text to add
    if (in_array($attrval,array("rev","sup"))) {
     if ($attrval == "rev") {
      $y = "revision";
     }else if ($attrval == "sup") {
      $y = "supplement";
     }
     $x = "<span style='color:red'> ($y)</span>";
    }
    $this->row .= $x;
   }
  } else if ($el == "pc"){
  } else if ($el == "to") { 
  } else if ($el == "ns") { 
  } else if ($el == "shortlong") { 
  } else if ($el == "srs") { 
  } else if ($el == "pcol") {
  } else if ($el == "nsi") { 
  } else if ($el == "pb"){
   if (in_array($this->dict,array("bur","stc","mw","pwg"))) {
    # do nothing
   }else {
    $this->row .= "<br/>";
   }
  } else if ($el == "key1"){
  } else if ($el == "hom"){ // handled wholly in chrhndl
  } else if ($el == "F"){
   $style = "font-weight:bold;";
   $this->row .= "<br/>[<span style='$style'>Footnote: </span><span>";
  } else if ($el == "symbol") {
  } else if ($el == "div") {
   $this->row .= $this->sthndl_div($attribs);
  } else if ($el == "alt") {
   // Alternate headword
   $style = "font-size:smaller";
   $this->row .= "<span style='$style'>(";
  } else if ($el == "hwtype") {
   // Ignore
  } else if ($el == "sup") {
   if (in_array($this->dict,array('gst','krm','mci'))) {
    $this->row .= '<sup style="font-weight:bold;">';
   } else {
    $this->row .= "<sup>";
   }
  } else if ($el == "lbinfo") {
    // empty tag.
  } else if ($el == "lang") {
    // nothing special here  Greek remains to be filled in
    // Depends on whether the text is filled in
    if (isset($attribs['n'])) {
     $n = $attribs['n'];
    }else {
     $n = "";
    }
    if (in_array($this->dict,array('pwg','mw','pw','wil','md','yat','mw72','snp','stc','gra','lan','inm','bur','bop','ben','sch'))) {
     // nothing to do.  Greek (and other) unicode has been provided.
    }else if ($this->dict == 'bhs') {
     // nothing to do. text in <lang>text</lang> is the name or abbreviation of
     // a language.
    }else {
     # put a placeholder where the greek, arabic, etc. needs to be provided.
     $n_esc = $this->htmlspecial($n);
     $this->row .= " ($n_esc) ";
    }
  } else if ($el == "lb") {
    $this->row .= "<br/>";
  } else if ($el == "C") {
   $n = $attribs['n'];
   if ($this->dict == "vcp") {
    // vcp specific
    if ($n == '1') {
     $this->row .= "<br/>";
    }
   }
   $n_esc = $this->htmlspecial($n);
   $this->row .= "<strong>(C$n_esc)</strong>"; // any dictionary
  } else if ($el == "edit"){ // vcp
    // no display
  } else if ($el == "ls") {
   if (isset($attribs['n'])) {
    $tooltip = $this->htmlspecial($attribs['n']);
    $this->row .= "<span class='ls' title='$tooltip'>";   
    #$this->row .= "<span class='ls' title=\"$tooltip\">";   
   }else {
    $this->row .= "&nbsp;<span class='ls'>";   
   }
  } else if ($el == "span") {
   // This could be generalized to do any attribute.
   $temp = "<span";
   if (isset($attribs['class'])) {
    $class = $this->htmlspecial($attribs['class']);
    $temp .= " class='$class'";
   }
   if (isset($attribs['style'])) {
    $style = $this->htmlspecial($attribs['style']);
    $temp .= " style='$style'";
   }
   if (isset($attribs['title'])) {
    $title = $this->htmlspecial($attribs['title']);
    $temp .= " title='$title'";
   }
   $temp .= ">";  // close the span
   $this->row .= $temp;
  } else if ($el == "lshead") {
   // pwg, pw
   $style = "color:blue; border-bottom: 1px dotted #000; text-decoration: none;";
   $style = "color:blue;";
   $this->row  .= "<span style='$style' class='ls'>";
  } else if ($el == "is") {
    //pwg, pw
   if (isset($attribs['n'])) {
    $tooltip = $this->htmlspecial($attribs['n']);
    $style = 'letter-spacing:2px; text-decoration: none; border-bottom: 1px dotted #000;';
    $spantext .= " title='$tooltip' style='$style'";
   }else {
    $style = 'letter-spacing:2px;';
    $spantext = "style='$style'";
   }
   $this->row .= "<span $spantext>"; 
   } else if (in_array($el,array("bot","zoo"))) {
    // 07-25-2023 allow tooltip at attribute n
    // 12-23-2023 treat zoo like bot
   if (isset($attribs['n'])) {
    $tooltip = $this->htmlspecial($attribs['n']);
    $style = 'color: brown; text-decoration: none; border-bottom: 1px dotted #000;';
    $spantext .= " title='$tooltip' style='$style'";
   }else {
    $style = 'color: brown;';
    $spantext = "style='$style'";
   }
   $this->row .= "<span $spantext>"; # this is more like the text
  } else if ($el == "bio") {
   $this->row .= "<span style='color: brown'>";
  } else if ($el == "sic") {
   // no rendering
  } else if ($el == "ab"){
    if (isset($attribs['n'])) {
     // local abbreviation <ab n="tooltip for X.">X.</ab>
     $tran = $this->htmlspecial($attribs['n']);
     // this style provides a 'dotted underline'
     $style = "border-bottom: 1px dotted #000; text-decoration: none;";
     $this->row .= "<span title='$tran' style='$style'>";
    }else {
     // <ab>X.</ab>  tooltip from dictionary abbreviations database
     $this->row .= "<span>";
    }
  } else if (in_array($el,array("table","tr","td","th"))) {
    $elt_with_attribs = $this->sthndl_elt_attribs($attribs,$el);
    $this->row .= $elt_with_attribs;
  } else if (in_array($el,array("hr"))) {
    // empty elements
    $elt_with_attribs = $this->sthndl_elt_attribs($attribs,$el);
    $this->row .= $elt_with_attribs;
  } else if ($el == "vlex"){ // no display
  } else if ($el == "mark"){ 
   // skd. n = H,P
   $n = $this->htmlspecial($attribs['n']);
   $this->row .= "<strong>($n) </strong>";
  // } else if ( ($el == "pic")&&($this->dict == "ben")) {
  } else if ($el == "pic") {
   $filename = basename($attribs['name']);
   if (preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
    $path = $this->htmlspecial("../../web/images/$filename");
    $this->row .= "<img src='$path'/>";
   }   
  } else if ($el == "note") {
   // no action currently. For krm.   
  } else if ($el == "Poem") {
   if ($this->dict == 'pe') {
    $style = "position:relative; left:3.0em;";
    $this->row .= "<br/><div style='$style'>";
   }else {
    // For krm.   
    $this->row .= "<br/>";    
   }
  } else if ($el == "type") {
    // displayed in chrhndl
  } else if ($el == "fr") {
   $this->row .= "<span style='color: brown;' title='French language'>";
  } else if ($el == "ger") {
   $this->row .= "<span style='color: brown;' title='German language'>";
  } else if ($el == "tib") {
   $this->row .= "<span style='color: brown;' title='Tibetan language'>";
  } else if ($el == "toch") {
   $this->row .= "<span style='color: brown;' title='Tocharian language'>";
  } else if ($el == "lat") {
   $this->row .= "<span style='color: brown;' title='Latin language'>";
  } else if ($el == "gk") {
   // 04-08-2024 different title for MW
   if (in_array($this->getParms->dict,array('mw'))) {
    $this->row .= "<span style='color: brown;' title='Greek script'>";
   } else {
    $this->row .= "<span style='color: brown;' title='Greek language'>";
   }
  } else if ($el == "arab") {
   if (isset($attribs['lang'])) {
    $lang = $this->htmlspecial($attribs['lang']);
    $this->row .= "<span style='color: brown;' title='Arabic script, $lang language'>";
   } else {
    $this->row .= "<span style='color: brown;' title='Arabic language'>";
   }
  } else if ($el == "rus") {
   $this->row .= "<span style='color: brown;' title='Russian language'>";
  } else if ($el == "mong") {
   $this->row .= "<span style='color: brown;' title='Mongolian language'>";
  } else {
    // $el unrecognized: only emit safe formatting/link tags with escaped attributes
   $safe_els = array('a','abbr','b','br','div','em','i','li','ol','p','small','span','strong','sub','sup','table','td','th','tr','u','ul');
   if (in_array(strtolower($el), $safe_els, true)) {
    $a = array();
    foreach($attribs as $key=>$value) {
     if (!preg_match('/^[A-Za-z][A-Za-z0-9:_-]*$/', $key)) {
      continue;
     }
     if (stripos($key, 'on') === 0) {
      continue;
     }
     if (strtolower($key) === 'href' && !$this->is_safe_url($value)) {
      continue;
     }
     $v_esc = $this->htmlspecial($value);
     $a[] = "$key='$v_esc'";
    }
    $astring = join(" ",$a);
    if ($astring !== "") {
     $this->row .= "<$el $astring>";
    } else {
     $this->row .= "<$el>";
    }
   } else {
    $el_esc = $this->htmlspecial($el);
    $this->row .= "&lt;$el_esc&gt;";
   }
  }

  $this->parentEl = $el;  // used by chrhndl
}

 public function endhndl($xp,$el) {
  $this->parentEl = "";
  if ($el == "s") {
   $this->inSanskrit = false;
  } else if ($el == "F") {
   $this->row .= "]</span>&nbsp;<br/>";
  } else if ($el == "b"){ 
   $this->row .= "</strong>"; 
  } else if ($el == "graverse") {
   $this->row .= "</span>";
  } else if ($el == "gralink") {
   $this->row .= "</a>";
  } else if ($el == "lanlink") {
   $this->row .= "</a>";
  } else if ($el == "lex"){
   $this->row .= "</strong>"; 
  } else if ($el == "i"){
   $this->row .= "</i>"; 
  } else if ($el == "pb"){
   if (in_array($this->dict,array("mw","bur","stc","abch","acph","acsj","pwg","nmmb"))) {
    # do nothing
   }else {
    $this->row .= "<br/>";
   }
  } else if ($el == "key2") {
   $this->inkey2 = false;
  } else if ($el == "symbol") {
  } else if ($el == "div") {
   // close the div 
   $this->row .= "</div>";
  } else if ($el == "alt") {
   // close the span, and introduce line break
   $this->row .= ")</span><br/>";
  } else if ($el == "sup") {
   $this->row .= "</sup>";
  } else if ($el == "ls") {
   $this->row .= "</span>&nbsp;";
  } else if ($el == "span") {
   $this->row .= "</span>";
  } else if ($el == "is") {
   $this->row .= "</span>";
  } else if (in_array($el,array("bot","zoo"))) {
   $this->row .= "</span>";
  } else if ($el == "bio") {
   $this->row .= "</span>";
  } else if ($el == "io") {
   $this->row .= "</span>";
  } else if ($el == "lshead") {
   $this->row .= "</span>";
  } else if ($el == "ab") {
   $this->row .= "</span>";
  } else if ($el == "etym") {
    $this->row .= "</i>";
  } else if (in_array($el,array('fr','ger','tib','toch','lat','gk','arab','rus','mong'))) {
   $this->row .= "</span>";   
  } else if ($el == "table"){
    $this->row .= " </table> ";
  } else if ($el == "tr"){
    $this->row .= " </tr> ";
  } else if ($el == "td"){
    $this->row .= " </td> ";
  } else if (in_array($el,array("br","lb"))) {
    // nothing
  } else if (in_array($el,array("L","key1","h","info","tail","pc",
                       "body"))) {
    // nothing 
  } else {
   $safe_els = array('a','abbr','b','br','div','em','i','li','ol','p','small','span','strong','sub','sup','table','td','th','tr','u','ul');
   if (in_array(strtolower($el), $safe_els, true)) {
    $this->row .= "</$el>";
   } else {
    $el_esc = $this->htmlspecial($el);
    $this->row .= "&lt;/$el_esc&gt;";
   }
 }
}

 public function chrhndl($xp,$data) {
  $sdata = $this->sdata;
  if ($this->inkey2) { // no action
  } else if ($this->parentEl == "key1"){ // nothing printed
  } else if ($this->parentEl == "key2"){ // nothing printed
  } else if ($this->parentEl == "pb") {
   $hrefdata = $this->getHrefPage($data);
   $style = "font-size:smaller; font-weight:bold;";
   $this->row .= "<span style='$style'> $hrefdata</span>";   
  } else if ($this->parentEl == "pc") {
   // 10-30-2023 Believed to be unused - handled in dispitem.php
   $hrefdata = $this->getHrefPage($data);
   $style = "font-size:normal; color:rgb(160,160,160);";
   $this->row1 .= "<span style='$style'> [Printed book page $hrefdata]</span>";
  } else if ($this->parentEl == 'pcol') {
   // 11-14-2024
   if (! preg_match('|p\. ([0-9]+), col\. ([0-9])|',$data,$matches)) {
    return;
   }
   $page = $matches[1];
   $col  = $matches[2];
   $hrefdata =  $this->getHrefPage($page);
   $pcoldata = "p. $hrefdata, col. $col";
   $style = "font-size:smaller;";
   $this->row .= "<span style='$style'> $pcoldata</span>";
  } else if ($this->parentEl == 'pref') {
   // 11-14-2024
   if (! preg_match('|([0-9]+)|',$data,$matches)) {
    return;
   }
   $page = $matches[1];
   $hrefdata =  $this->getHrefPage($page);
   $pdata = $hrefdata;
   $style = "font-size:smaller;";
   $this->row .= "<span style='$style'> $pdata</span>";
  } else if ($this->parentEl == 'cref') {
   // 11-15-2024
   // dbgprint(true,"basicdisplay cref: data = $data\n");
   if (! preg_match('|([0-9]+) ([1-3])|',$data,$matches)) {
    return;
   }
   $page = $matches[1];
   $col = $matches[2];
   $serve = $this->serve;
   $dict = $this->dict;
   $dictup = strtoupper($dict);
   $args = "dict=" . rawurlencode($dict) . "&page=" . rawurlencode($page);
   $style = "";
   // H1523: escape full href (dict/page from data can break single-quoted attrs)
   $href = $this->htmlspecial("$serve?$args");
   $title = $this->htmlspecial("page $page");
   $target_esc = $this->htmlspecial("_$dictup");
   $col_esc = $this->htmlspecial($col);
   $link = "<a href='$href' target='$target_esc' title='$title'>$col_esc</a>";
   // $this->row .= "<span style='$style'>$ans</span>";
   $this->row .= "<span style='$style'> $link</span>";
  } else if ($this->parentEl == "L") {
   // 10-30-2023 Believed to be unused - handled in dispitem.php
   $style = "font-size:normal; color:rgb(160,160,160);";
   $data_esc = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
   $this->row1 .= "<span style='$style'> [Cologne record ID=$data_esc]</span>";
  } else if ($this->parentEl == "L1") {
    // only applies to MW. L1 tag generated in basicadjust.
    // This code is not used -- somehow over-riddenn by dispitem.php
   
   // $style = "font-size:normal; color:rgb(160,160,160);";
   //$this->row .= "<span class='lnum' style='$style'> [ID=$data]</span>";
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
  } else if ($this->parentEl == 's') {
   // ENT_NOQUOTES escapes <, >, & while preserving SLP1 avagraha (') for transcoding
   $data_sa = htmlspecialchars($data, ENT_NOQUOTES, 'UTF-8');
   $this->row .= "<span class='$sdata'><SA>$data_sa</SA></span>";
  } else if ($this->inSanskrit) {
   // probably not needed
   $data_sa = htmlspecialchars($data, ENT_NOQUOTES, 'UTF-8');
   $this->row .= "<span class='$sdata'><SA>$data_sa</SA></span>";
  } else if ($this->parentEl == "hom") {
   /* for some dictionaries, show hom elements
   if (in_array($this->dict,array('mw','pwkvn','md','gra'))) {
    $this->row .= "<span class='hom' title='Homonym'>$data</span>";
   }
   10-31-2023. For ALL dictionaries, show hom element
   */
    $data_esc = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    $this->row .= "<span class='hom' title='Homonym'>$data_esc</span>";
  } else if ($this->parentEl == 'div') { 
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
  } else if ($this->parentEl == 'pb') { 
   if (in_array($this->dict,array("bur","stc"))) {
    # do nothing
   }else {
    $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
   }
  } else if ($this->parentEl == "alt") {
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
  } else if ($this->parentEl == "lang") {
   // Greek typically uncoded
   //$data = $data . ' (greek)';
   $data_esc = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
   if ($this->dict == "mw") {
    $this->row .= "<i>$data_esc</i>"; # Greek italic for MW
   } else {
    $this->row .= $data_esc;
   }
  } else if ($this->parentEl == "ab") {
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
  }else if ($this->parentEl == "ls") { 
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
  } else if ($this->parentEl == "type") {
    // 08-07-2020: Which dictionaries have 'type' tag?  SCH?
    // prepend to $row1, so it precedes key2
    $data_esc = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    $this->row1 = "<strong>$data_esc</strong> " . $this->row1;
  } else { // Arbitrary other text
   $this->row .= htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
   dbgprint($this->dbg,"chrhdl: data = $data, parentEl = {$this->parentEl}\n");
  }
}
public function is_safe_url($url) {
 $u = trim((string)$url);
 if ($u === '') {
  return false;
 }
 // Strip ASCII control characters and whitespace before scheme inspection
 $u_check = preg_replace('/[\x00-\x20]+/', '', $u);
 if (preg_match('#^(https?://|/|\./|\.\./|\#)#i', $u_check)) {
  return true;
 }
 // Relative path without a scheme prefix (no colon before first / ? #)
 if (!preg_match('#^[^/?#]*:#', $u_check)) {
  return true;
 }
 return false;
}
public function htmlspecial($text) {
 /* H1523: escape dynamic attribute values for single-quoted HTML attrs.
    Mirrors BasicAdjust::htmlspecial — ENT_QUOTES then &#039;→&#8217; so a
    later xml_parser pass does not re-break title='…'.
 */
 $tooltip = htmlspecialchars((string)$text, ENT_QUOTES);
 $tooltip = preg_replace('/&#039;/', '&#8217;', $tooltip);
 return $tooltip;
}
public function getHrefPage_serve() {
 /* 11-14-2024. Previous logic
 */
 include("dictinfowhich.php");
 if ($dictinfowhich == "cologne") {
  // use apidev, even if in basic displays
  $serve = "//www.sanskrit-lexicon.uni-koeln.de/scans/csl-apidev/servepdf.php";
 }
 else { // xampp. previous logic
  if ($this->basicOption) {
   $serve = "../webtc/servepdf.php";
  } else { // local csl-apidev, currently
   $serve = "servepdf.php";
  }
  // $this->serve probably not needed
 }
 return $serve;
 
}
public function getHrefPage($data) {
/* getHrefPage generates markup for the link to a program which displays a pdf, as
 specified by the  input argument '$data'.
 In this implementation, the program which serves the pdf is
 $serve = ../webtc/servepdf.php.
 $data is assumed to be a string with a comma-delimited list of page numbers,
 only the first of which is used to generate a link.
 The markup returned for a given $lnum in the list $data is
   <a href='$serve?page=$lnum' target='_Blank'>$lnum</a>
 It is up to $serve to associate $lnum with a file.
*/
  $ans="";
 //$lnums = preg_split('/[,-]/',$data);
 $serve = $this->serve;
 $lnums = preg_split('/[,]/',$data);  //%{pfx}
 foreach($lnums as $lnum) {
  // list($page,$col) =  preg_split('/[-]/',$lnum);
  $page = $lnum; # this may be dictionary specific.
  if ($ans == "") {
   $dict = $this->dict;
   $args = "dict=" . rawurlencode($dict) . "&page=" . rawurlencode($page);
   #$ans = "<a href='$serve?$args' target='_Blank'>$lnum</a>";
   $dictup = strtoupper($dict);
   $style = "color:rgb(130,130,130);";
   // H1523: escape href attr built from dict/page
   $href = $this->htmlspecial("$serve?$args");
   $target_esc = $this->htmlspecial("_$dictup");
   $lnum_esc = $this->htmlspecial($lnum);
   $ans = "<a href='$href' target='$target_esc' style='$style'>$lnum_esc</a>";
  }else {
   $ans .= "," . $this->htmlspecial($lnum);
  }
 }
 return $ans;
}
public function mw_extra_line($line) {
 /* Currently only used in mw for links to Whitney and Westergaard.
  Based on <info whitneyroots="X"/> or <info westergaard="X"/>
 */
 include("dictinfowhich.php");
 $href0_whit_cologne = "//www.sanskrit-lexicon.uni-koeln.de/scans/csl-whitroot/disp/index.php";
 $href0_west_cologne = "//www.sanskrit-lexicon.uni-koeln.de/scans/csl-westergaard/disp/index.php";

 $href0_whit_xampp = "//localhost/cologne/csl-whitroot/disp/index.php";
 $href0_west_xampp = "//localhost/cologne/csl-westergaard/disp/index.php";
 
 if ($dictinfowhich == "cologne") {
  $href0_whit = $href0_whit_cologne;
  $href0_west = $href0_west_cologne;
 } else {
  // use local module if it exists. Otherwise, use Cologne
  // We are in cologne/xxx/web/webtc OR in cologne/csl-apidev/
  if (preg_match("|webtc$|",__DIR__)) {
   $href0_whit_rel = "../../../csl-whitroot/disp/index.php";
   $href0_west_rel = "../../../csl-westergaard/disp/index.php";
  }else {  
   // assume we are in cologne/csl-apidev
   $href0_whit_rel = "../csl-whitroot/disp/index.php";
   $href0_west_rel = "../csl-westergaard/disp/index.php";
  }
  if (file_exists($href0_whit_rel)) {
   $href0_whit = $href0_whit_xampp;
  } else {
   $href0_whit = $href0_whit_cologne;
  }
  if (file_exists($href0_west_rel)) {
   $href0_west = $href0_west_xampp;
  } else {
   $href0_west = $href0_west_cologne;
  }
 }
 $ans1=""; // whitney
 $ans2=""; // westergaard
 if (preg_match('|<info whitneyroots="(.*?)"/>|',$line,$matches)) {
  $x = $matches[1];
  $href0=$href0_whit;
  $results = preg_split("|;|",$x);
  $elts=array();
  foreach ($results as $rec) {
   list($whitkey,$whitpage) = preg_split("|,|",$rec);
   // H1523: escape Whitney page href (page token from <info whitneyroots>)
   $href = $this->htmlspecial("$href0" . "?page=" . rawurlencode($whitpage));
   $whitkey1 = $whitkey; 
   $whitkey2 = "";
   if (preg_match('|^([^1-9]*)([1-9]*)$|',$whitkey,$matches)) {
    $whitkey1 = $matches[1];
    $whitkey2 = $matches[2];
   }
   $sdata = $this->sdata;
   $wk1_esc = htmlspecialchars($whitkey1, ENT_NOQUOTES, 'UTF-8');
   $wk2_esc = $this->htmlspecial($whitkey2);
   $elt = "<a href='$href' target='_Whitney'><span class='$sdata'><SA>$wk1_esc</SA></span>$wk2_esc</a>";
   $elts[] = $elt;
  }
  $ans1a = join(", ",$elts);
  $ans1 = "<em>Whitney Roots links:</em> " . $ans1a;
  //$ans1 = $ans1 . '  <br/>'; # dbg
  //dbgprint($dbg,"basicdisplay.php mw_extra_line: ans1=$ans1\n");
 }
 if (preg_match('|<info westergaard="(.*?)"/>|',$line,$matches)) {
  $x = $matches[1];
  $href0=$href0_west;
  $results = preg_split("|;|",$x);
  $elts=array();
  foreach ($results as $rec) {
   list($westkey,$westsutra,$madhaviyasutra) = preg_split("|,|",$rec);
   // westsutra is of form (section.rootnum)
   // our links require the section
   list($westsection,$westrootnum) = preg_split("|[.]|",$westsutra);
   // H1523: escape Westergaard section href
   $href = $this->htmlspecial("$href0" . "?section=" . rawurlencode($westsection));
   $ws_esc = $this->htmlspecial($westsutra);
   $elt = "<a href='$href' target='_Westergaard'>$ws_esc</a>";
   $elts[] = $elt;
  }
  $ans2a = join(", ",$elts);
  $ans2 = "<em>Westergaard Dhatupatha links:</em> " . $ans2a;
 }
 if (($ans1 != "") && ($ans2 != "")) {
  $ans = "$ans1&nbsp;&nbsp;&nbsp;&amp;&nbsp;$ans2";
 }else {
  $ans = "$ans1$ans2";
 }
 return $ans;
}
public function mci_extra_line($line) {
 /*
 display section name
 */
 $ans = "";
 if (preg_match('|<info section="(.*?)"/>|',$line,$matches)) {
  $x = $matches[1];
  $section = array();
  $section["1.1"] = "Names of Serpents, Birds, Animals etc.";
  $section["1.2"] = "Names of Missiles, Weapons, Bows etc.";
  $section["1.3"] = "Names of Literary Works, Parts of Works etc.";
  $section["1.4"] = "Names of Divisions of Time, Planets, Nakṣatras etc.";
  $section["1.5"] = "Names of Tīrthas, Rivers, Mountains, Forests etc.";
  $section["1.5A"] = "Names of Āśramas, Villages, Cities etc.";
  $section["1.6"] = "Names of Countries, Peoples, Islands etc.";
  $section["1.7"] =  "Miscellaneous Names";
  if (isset($section[$x])) {
   $name = $section[$x];
   $ans = "<b>$name</b>"; /* first option */
   $ans = "<i>($name)</i>"; /* second option */
   $x1 = substr($x,2);
   $ans = "<i>($x1. $name)</i>"; /* third option */
  }
 }
 return $ans;
}
} ## end of class 
?>
