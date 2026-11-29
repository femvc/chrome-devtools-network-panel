<?php 
  class dbfile {
    var $keyRule = "/^[a-zA-Z0-9\.\-_]+?$/";
    var $fs = 'rank_data.php';
    
    function __construct($f=null) {
      if ($f!=null) {
        $this->fs = $f;
      }
    }
    
    //@name 创建数据文件
    function opendb($f) {
      $this->fs = $f;
      if (!file_exists($f)) {
        $headInfo = "<?php die('ACCESS  DENIED!');?>";
        $fp = fopen($f, "w");
        fputs($fp, $headInfo);
        fclose($fp);
        chmod($f, 0777);//修改文件的模式，在Unix下也可用
      }
      return file_exists($f);
    }
    
    //@name 保存文章
    function set($arr, $key=NULL){
      $this->opendb($this->fs);
      
      $id = $key;
      //获取唯一id, 即最大数加1
      if (empty($key) || trim(''.$key) == '' ) {
        $f = file($this->fs);
        $maxId = 100000;
        foreach ($f as $v) {
          $v = explode('|', $v);
          $v = $v[0];
          $v = explode(':', $v.':'); 
          if (count($v) > 1) {
            $i = intval($v[1]);
            $maxId = $i > $maxId ? $i : $maxId;
          }
        }
        $id  = $maxId+1;
      }
      
      //检查id的格式
      if (!preg_match($this->keyRule, $id)) {
        echo ('"key" invalid, need [a-zA-Z0-9\.\-_]');
        return;
      }
      
      $arr['_id'] = $id;
      
      //保存数据
      $fp = fopen($this->fs, 'a');
      fputs($fp, "\n".arr2str($arr));
      fclose($fp);

      return $id;
    }
    //@name 根据ID获取文章
    function get($key, $word=null){
      //检查id的格式
      if (empty($key) || trim(''.$key) == '' ) {die('Invalid "id"');}
      if ($key != '*' 
        && ((!is_array($key) && !preg_match($this->keyRule, $key)) 
        || (is_array($key) && !preg_match($this->keyRule, implode('', $key))))) 
      {
        echo ('"key" invalid, need [a-zA-Z0-9\.\-_]');
        return;
      }
      
      $this->opendb($this->fs);
      
      //读取数据
      $fp = fopen($this->fs, 'r');  
      $list = array();
      while (!feof($fp)) {
        $c = fgets($fp);
        $item = explode('|', $c);
        if (count($item)<4) { continue; }
        if (!empty($word)) {
          $title = $item[1];
          $title = explode(':', $title.':');
          $title = $title[1];
          
          $content = $item[2];
          $content = explode(':', $content.':');
          $content = $content[1];
          if (strpos($title.$content, $word) === false) { continue; }
        }
        $id = $item[0];
        $id = explode(':', $id.':');
        $id = $id[1];
        
        if ($key == '*' || $id == $key || (is_array($key) && in_array($id, $key))) {
          if (array_key_exists($id, $list)) {
            unset($list[$id]);
          }
          $list[$id] = $c;
        }
      }
      
      foreach ($list as $key=>$value){
        $list[$key] = str2arr($value);
      }
      
      return array_values($list);
      //return '[{id:1, content:"test"},{id:2, content:"hello"}]'
    }
    //@name 根据ID获取文章历史版本
    function getHistory($key){
      //检查id的格式
      if (empty($key) || trim(''.$key) == '' ) {die('Invalid "id"');}
      if (!preg_match($this->keyRule, $key)) {
        echo ('"key" invalid, need [a-zA-Z0-9\.\-_]');
        return;
      }
      
      $this->opendb($this->fs);

      //读取数据
      $fp = fopen($this->fs, 'r');  
      $list = array();
      while (!feof($fp)) {
        $c = fgets($fp);
        $id = explode('|', $c);
        $id = $id[0];
        if ($id == $key) {
          $list[] = str_replace("\n", "", $c);
        }
      }
      
      foreach ($list as $key=>$value){
        $list[$key] = str2arr($value);
      }
      
      return array_values($list);
    }
  };


  /*
    echo '我的留言本<p>'.
    '<form name="form1" action="#">'.
    'Message:    <textarea cols="30" id="message" name="message" rows="12"></textarea><p>'.
    '<input type="submit" value="提交"></form>';
    
    $list = new dbfile();
    if (!empty($_REQUEST['message'])) {
      //echo $list->set($_REQUEST['message']);
      $list->set($_REQUEST['message'], '+');
    }
    echo '["'.implode('","', $list->get('*')).'"]';
    echo '["'.implode('","', $list->get('1')).'"]';
    echo $list->getHistory('1+');
  */
  /*
  if($_REQUEST){
    //检查参数action
    if (empty($_REQUEST['action'])) {
      die ('Missing "action=.."');
    }
    $action = strtolower($_REQUEST['action']);
    if ($action != 'get' && $action != 'set' ) {
      die ('Incorrect "action=.."');
    }
    $key = null;
    if (!empty($_REQUEST['key'])) {
      $key = ''.$_REQUEST['key'];
      if (!preg_match("/^[a-zA-Z0-9\.\-_]+?$/", $key)) {
        die ('"key" invalid, need [a-zA-Z0-9\.\-_]');
      }
    }
    
    //操作数据
    if ($action == 'get') {
      //检查参数key
      if ($key == null) {
        die ('Missing "key=.."');
      }
      
      //echo $key.'|'.'asddsfafdsafddsafdfs';
      $list = new dbfile();
      echo '<script>var a = {aa: '.'["'.implode('","', $list->get($key)).'"]'.'}; document.write("<textarea>"+a.aa+"</textarea>");</script>';
    }
    
    if ($action == 'set') {
      $value = $_REQUEST['value'];
      //echo $key.'|'.$value;
      $list = new dbfile();
      echo $list->set($value, $key);
    }
  }
  //
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <script>
    window.onload=function(){
      document.getElementById('value').value = new Date().getTime();
    };
    </script>
    我的留言本<p>
    <form name="form1" action="<?php echo $_SERVER['PHP_SELF'];?>">
    action: <select name="action"><option value="get">get</option><option value="set">set</option></select>
    key:    <input type="text" name="key" />
    value:  <textarea cols="30" id="value" name="value" rows="12"></textarea><p>
    <input type="submit" value="提交">
    </form>
  */
  
  function arr2str_encode($c) {
    $c = str_replace('%', '%25', $c);
    $c = str_replace('|', '%7C', $c);
    $c = str_replace(':', '%3A', $c);
    $c = str_replace('"', "%22", $c);
    $c = str_replace("'", '%27', $c);
    $c = str_replace('\\', '%5C', $c);
    $c = str_replace("\n", '\n', $c);
    $c = str_replace("\r", '\n', $c);
    $c = str_replace('\n\n', '\n', $c);
    
    return $c;
  }
  //转换为存储数据库的字符串
  function arr2str($arr){
    $str = array();
    if (!empty($arr) && is_array($arr)) {
      if (array_key_exists('_id', $arr)) {
        $str[] = '_id:'.$arr['_id'];
      }
      foreach ($arr as $key => $value) {
        if ($key == '_id') { continue; }
        
        $str[] = arr2str_encode($key).':'.arr2str_encode($value);
      }
    }
    return implode('|', $str);
  }
  
  //%-%25,:-%3A,|-%7C,\-%5C,'-%27,"-%22
  function str2arr_encode($c) {
    $c = str_replace("\n", '', $c);
    //不能在这里替换换行,输出json时会有问题!
    //$c = str_replace('\n', "\n", $c);
    $c = str_replace('%5C', '\\\\', $c);
    $c = str_replace('%22', '\\"', $c);
    $c = str_replace('%27', "\\'", $c);
    $c = str_replace("/", '\\/', $c);
    $c = str_replace('%7C', '|', $c);
    $c = str_replace('%3A', ':', $c);
    $c = str_replace('%25', '%', $c);
    
    return $c;
  }
  //将数据库字符串转换为数组(可JSON直接输出,不可直接输出为HTML[单双引号])
  //qq%5Cnqq\nww'"ww\neeeeee
  function str2arr($str){
    $arr = array();
    if (!empty($str) && is_string($str)) {
      $list = explode('|', $str);
      
      for ($i=0,$len=count($list); $i<$len; $i++) {
        $j = explode(':', $list[$i]);
        if (count($j)!=2) { continue; }
        $key = $j[0];
        $value = $j[1];
        
        $arr[str2arr_encode($key)] = str2arr_encode($value);
      }
      if ($len>0) {
        $j = explode(':', $list[0]);
        if (count($j) == 2 && '_id' == $j[0]) {
          $arr['_id'] = $j[1];
        }
      }
    }
    
    return $arr;
  }
  //输出单双引号
  function str2value($str) {
    $c = $str;
    $c = str_replace('%', "%25", $c);
    $c = str_replace('\\\\', "%%", $c);
    $c = str_replace('\n', "\n", $c);
    $c = str_replace("\\'", "&#39;", $c);
    $c = str_replace('\\"', '&#34;', $c);
    $c = str_replace("'", "&#39;", $c);
    $c = str_replace('"', '&#34;', $c);
    $c = str_replace('<', "&lt;", $c);
    $c = str_replace('>', '&gt;', $c);
    $c = str_replace('\\/', '/', $c);
    $c = str_replace('%%', "\\\\", $c);
    $c = str_replace('%25', "%", $c);
    $c = str_replace('\\\\', "\\", $c);
    return $c;
  }
  //print_r(str2arr('_id:12|name:xxx|age:32|_id:33'));
  //print_r(arr2str(array('_id'=>12,'name'=>'xxx','age'=>32)));
?>