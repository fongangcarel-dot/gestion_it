<?php
declare(strict_types=1);
function servicePdo(string $prefix): PDO {
 $keys=['HOST'=>'','NAME'=>'','USER'=>'','PASSWORD'=>null,'PORT'=>'3306']; $v=[];
 foreach($keys as $k=>$d){$x=getenv($prefix.'_DB_'.$k);$v[$k]=$x===false?$d:$x;}
 if($v['HOST']===''||$v['NAME']===''||$v['USER']===''||$v['PASSWORD']===null) throw new RuntimeException('Service database is not configured');
 return new PDO("mysql:host={$v['HOST']};port={$v['PORT']};dbname={$v['NAME']};charset=utf8mb4",$v['USER'],$v['PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
