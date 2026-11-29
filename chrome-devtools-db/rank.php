<?php
  session_start();
  ini_set('session.bug_compat_warn', 0);
  ini_set('session.bug_compat_42', 0);
?>

<?php
  include 'rank_dbfile.php';
  
  $data = new dbfile();
  $list = $data->get('*');
  $result = '';
  header('Content-Type: application/json');  
  // 保存数据
  if (!empty($_GET['uid']) && !empty($_GET['score'])) {
    $uid = ''.$_GET['uid'];
    $nickname = urlencode(substr(''.$_GET['nickname'], 0, 20));
    $score = ''.$_GET['score'];
    if (!preg_match("/^[a-zA-Z0-9\.\-_]+?$/", $uid)) {
      die ('"uid" invalid, need [a-zA-Z0-9\.\-_]');
    }
    if (!preg_match("/^\d\d?\d?\d?\d?\d?\d?$/", $score)) {
      die ('"score" invalid, need [a-zA-Z0-9\.\-_]');
    }
    
    $index = 1;
    $row = array('uid'=>$uid, 'nickname'=>$nickname, 'score'=>$score, 'date'=>date("Y-m-d H:i:s"));
    for ($i=count($list)-1; $i>-1; $i--) {
      $j = $list[$i];
      if ($j['uid'] == $uid) { 
        $row['_id'] = $j['_id'];
        $row['uid'] = $j['uid'];
        $row['nickname'] = $nickname;
        $row['date'] = $score < $j['score'] ? date("Y-m-d H:i:s") : $j['date'];
        $row['score'] = $score < $j['score'] ? $score : $j['score'];
      }
    }
    for ($i=count($list)-1; $i>-1; $i--) {
      $j = $list[$i];
      if ($j['score'] > $row['score']) {
        $index++;
      }
    }
    // $data->set($arr, $key);
    $data->set($row, $row['_id']);
    $result = $result.'{';
    $result = $result.'"uid": "'.$row['uid'].'",';
    $result = $result.'"nickname": "'.$row['nickname'].'",';
    $result = $result.'"score": '.$row['score'].',';
    $result = $result.'"date": "'.$row['date'].'",';
    $result = $result.'"index": '.$index;
    $result = $result.'},';
  }
  if (empty($result)) {
    $result = 'null,';
  }
  echo '{';
  echo '"success": true, "result": '.$result;
  echo '"list": [';
  for ($i=count($list)-1; $i>-1; $i--) {
    $j = $list[$i];
    if (empty($j['_id'])) { continue; }
    $uid = isset($j['uid']) ? $j['uid'] : '';
    echo '{';
    echo '"uid": "'.$uid.'",';
    echo '"nickname": "'.(isset($j['nickname']) ? $j['nickname'] : '').'",';
    echo '"score": "'.(isset($j['score']) ? $j['score'] : '').'",';
    echo '"date": "'.(empty($j['date']) ? '' : date('Y-m-d H:i:s', strtotime($j['date']) + 8*60*60)).'"';
    echo '}'.($i>0 ? ',' : '');
  }
  echo ']}';
  exit;
?>