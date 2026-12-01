<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__, 2));
require ROOT . '/src/helpers.php';
require ROOT . '/src/auth.php';
require ROOT . '/src/handlers/passenger.php';
define('IS_LOCAL', true);
class PgSessionHandler extends SessionHandler {}
ob_start();
$_SESSION = ['csrf' => 'test'];
$b = [
    'id'=>1,'reference'=>'SC-ABC123','status'=>'confirmed','channel'=>'online','pax_count'=>1,'total_centavos'=>8000,
    'hold_expires_at'=>null,'cancel_type'=>null,'cancel_reason'=>null,'reschedule_count'=>0,'created_at'=>date(DATE_ATOM),
    'departure_at'=>date('c',time()+172800),'arrival_at'=>date('c',time()+176400),'trip_status'=>'scheduled',
    'origin'=>'Caluya','destination'=>'Semirara','via'=>null,'boat_name'=>'Test boat','boat_photo'=>null,'amenities'=>[],
    'net_paid'=>0,'refunded'=>0,'refunds_open'=>0,
    'passengers'=>[['full_name'=>'Test Passenger','fare_type'=>'regular','fare_centavos'=>8000,'boarding_status'=>'not_boarded']],
];
$policy=['cancel_cutoff_hours'=>24,'cancel_fee_percent'=>10];
$v=booking_view($b,$policy);
function check(bool $ok,string $message):void { if(!$ok) {fwrite(STDERR,"FAIL - $message\n");exit(1);} echo "ok - $message\n"; }
check($v['tab']==='upcoming' && $v['label']==='Reserved' && $v['show_ticket'],'Unpaid reservation is upcoming and has its QR ticket');
check(!isset(RESERVATION_TABS['pending']),'No To pay tab');
$b['view']=$v; $paying=false; $fareLabels=['regular'=>'Regular'];
ob_start(); require ROOT . '/views/me/booking.php'; $html=ob_get_clean();
check(str_contains($html,'data-qr="SC-ABC123"'),'Reservation detail renders a QR before payment');
check(!str_contains($html,'Pay within') && !str_contains($html,'/pay"'),'Reservation detail has no payment timer or checkout');
check(str_contains($html,'You can cancel for') && str_contains($html,'Cancel booking'),'New booking shows Cancel with the 15-minute countdown');
check(!preg_match('/<li class="done">(?:(?!<\/li>).)*Cash received/s',$html),'Reserved status does not falsely mark fare as paid');
check(str_contains(strtolower($html),'collector'),'Passenger sees collector instructions');
$list=[$b];$tab='upcoming';$search='';$counts=['upcoming'=>1,'past'=>0,'cancelled'=>0];$total=1;
ob_start();require ROOT . '/views/me/reservations.php';$html=ob_get_clean();
check(!str_contains($html,'To pay') && !str_contains($html,'/pay"'),'Booking list has reservation actions only');
check(str_contains($html,'data-countdown') && str_contains($html,'/me/reservations/cancel'),'Booking list shows Cancel with a countdown inside the window');
$old=$b; $old['created_at']=date(DATE_ATOM,time()-16*60); $ov=booking_view($old,$policy);
check(!$ov['cancellable'] && $ov['show_ticket'],'After 15 minutes the booking stays active but cannot be cancelled');
$old['view']=$ov; $b=$old; $v=$ov;
ob_start(); require ROOT . '/views/me/booking.php'; $html=ob_get_clean();
check(!str_contains($html,'Cancel booking') && str_contains($html,'only be cancelled within 15 minutes'),'Detail page explains the closed cancel window');
$b=$old; $b['view']=$ov; $list=[$b];
ob_start();require ROOT . '/views/me/reservations.php';$html=ob_get_clean();
check(!str_contains($html,'/me/reservations/cancel'),'Booking list hides Cancel after 15 minutes');
$b['status']='cancelled';
check(!booking_view($b,$policy)['show_ticket'],'Cancelled reservation does not show a boarding QR');
ob_end_flush();
