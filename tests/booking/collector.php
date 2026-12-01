<?php
declare(strict_types=1);
define('ROOT',dirname(__DIR__,2));
class UserError extends RuntimeException {}
class TestRedirect extends RuntimeException {}
function require_staff():array {return ['id'=>'collector-test'];}
function input(string $key,string $default=''):string {return is_string($_POST[$key]??null)?trim($_POST[$key]):$default;}
function redirect(string $url):never {throw new TestRedirect($url);}
function flash(string $type,string $message):void {$GLOBALS['flash']=[$type,$message];}
function db_fail_message(Throwable $e):string {return $e->getMessage();}
function flush_notifications(int $limit=10):void {}
class Result {
    public function __construct(private mixed $data){}
    function fetch():mixed {return $this->data;}
    function fetchAll():array {return $this->data;}
    function fetchColumn():mixed {return $this->data;}
}
function q(string $sql,array $params=[]):Result {
    $GLOBALS['queries'][]=[$sql,$params];
    if(str_contains($sql,'collect_cash_and_check_in') || str_contains($sql,'app.check_in'))return new Result(1);
    if(str_starts_with($sql,'select bp.full_name'))return new Result([['full_name'=>'Test Passenger','fare_label'=>'Regular','id_number'=>null]]);
    return new Result(['reference'=>'SC-ABC123','trip_id'=>42,'status'=>'confirmed','trip_status'=>'boarding','total_centavos'=>8000,'net_paid'=>0,'remaining'=>1,'pax_count'=>1]);
}
if(is_file(ROOT.'/src/boarding.php'))require ROOT.'/src/boarding.php';
require ROOT.'/src/handlers/admin.php';
function run(array $post):void {
    $_POST=$post;$GLOBALS['queries']=[];$GLOBALS['flash']=null;
    try {admin_trip_action('42');}catch(TestRedirect $e){}
}
function check(bool $ok,string $message):void {if(!$ok){fwrite(STDERR,"FAIL - $message\n");exit(1);}echo "ok - $message\n";}
$_SESSION=[];
run(['action'=>'checkin','reference'=>'SC-ABC123']);
check(!$GLOBALS['queries'],'Direct check-in cannot bypass scan review and cash confirmation');
run(['action'=>'collect','reference'=>'SC-ABC123','scan_token'=>'forged','cash_received'=>'1']);
check(!$GLOBALS['queries'],'Forged scan confirmation cannot record cash');
run(['action'=>'scan','reference'=>'SC-ABC123']);
$review=$_SESSION['boarding_scans'][42]??null;
check(is_array($review) && strlen($review['token'])>=32,'Scan creates a server-side review token');
check(count(array_filter($GLOBALS['queries'],fn($q)=>str_contains($q[0],'app.check_in')||str_contains($q[0],'collect_cash')))===0,'Scanning does not collect cash or board passengers');
run(['action'=>'collect','reference'=>'SC-ABC123','scan_token'=>$review['token']]);
check(!$GLOBALS['queries'],'Cash receipt checkbox is required on the server');
run(['action'=>'collect','reference'=>'SC-WRONG1','scan_token'=>$review['token'],'cash_received'=>'1']);
check(!$GLOBALS['queries'],'Review cannot be used for another reference');
$_SESSION['boarding_scans'][42]['actor_id']='other-collector';
run(['action'=>'collect','reference'=>'SC-ABC123','scan_token'=>$review['token'],'cash_received'=>'1']);
check(!$GLOBALS['queries'],'Review is tied to the collector');
$_SESSION['boarding_scans'][42]=$review;
run(['action'=>'collect','reference'=>'SC-ABC123','scan_token'=>$review['token'],'cash_received'=>'1']);
check(count($GLOBALS['queries'])===2 && str_contains($GLOBALS['queries'][0][0],'collect_cash_and_check_in') && $GLOBALS['queries'][0][1]===['SC-ABC123',42,'collector-test',8000],'Confirmation forwards the scanned fare to atomic collection and boarding');
check(str_contains($GLOBALS['queries'][1][0],'queue_booking_email') && str_contains($GLOBALS['queries'][1][0],'checked_in'),'After check-in the passenger gets a Checked in notice');
check(!isset($_SESSION['boarding_scans'][42]),'Successful confirmation consumes the scan review');
run(['action'=>'collect','reference'=>'SC-ABC123','scan_token'=>$review['token'],'cash_received'=>'1']);
check(!$GLOBALS['queries'],'Replaying confirmation cannot record a second receipt');
