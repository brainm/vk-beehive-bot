<?php declare(strict_types=1);
require __DIR__ . '/../modules/bitrix.module.php';
require __DIR__ . '/../modules/matrix.module.php';
$calls = [];
$response = ['ok'=>true,'data'=>['logged_in'=>true,'sync_ready'=>true]];
function telethonApiRequest(string $base, string $token, string $action, array $payload): array {
    global $calls,$response;
    $calls[] = ['action'=>$action,'payload'=>$payload];
    return $response;
}
function telethonFormatError(array $result): string { return $result['error'] ?? 'unknown'; }
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function command(string $text, string $nonce='event1'): ?string {
    return matrixDispatchCommand($text,1001,1,$nonce,'https://example.org/vkomander','test-token');
}
check(command('ping')===null && !$calls,'ignore other modules');
check(command('matrix')===matrixUsage(),'usage');
check(strpos(command('matrix status'),'подключён')!==false,'status');
check($calls[0]['payload']===['messenger'=>'matrix','vk_from_id'=>1001,'vk_group_id'=>1],'scope from verified VK event');
$response=['ok'=>true,'data'=>['event_id'=>'$event']];
check(command('matrix send 12 "Привет мир"')==='matrix: sent to contact #12','send command');
$first=$calls[count($calls)-1]['payload'];
check($first['message']==='Привет мир' && $first['contact_id']===12,'send text and numeric contact');
command('matrix send 12 "Привет мир"');
check($calls[count($calls)-1]['payload']['transaction_id']===$first['transaction_id'],'same event uses same transaction');
command('matrix send 12 "Привет мир"','event2');
check($calls[count($calls)-1]['payload']['transaction_id']!==$first['transaction_id'],'new event uses new transaction');
$count=count($calls);command('matrix send !room:example.org text');command('matrix send 0 text');
check(count($calls)===$count,'reject invalid contact before API');
$response=['ok'=>false,'error'=>'forbidden'];
check(command('matrix status')==='matrix error: forbidden','scope errors');
$response=['ok'=>false,'error'=>'send_result_unknown'];
check(strpos(command('matrix send 12 text'),'проверьте комнату')!==false,'unknown result warns against duplicate send');
$response=['ok'=>false,'error'=>'matrix_connection_failed','data'=>['diagnostic'=>['curl_errno'=>28,'reference'=>'aabbccddeeff']]];
check(strpos(command('matrix send 12 text'),'сообщение не отправлено')!==false,'connection failure confirms no send');
check(strpos(command('matrix send 12 text'),'cURL 28')!==false,'safe diagnostic shown');
$response=['ok'=>false,'error'=>'curl_error: connect failed','request_sent'=>false];
check(strpos(command('matrix send 12 text'),'сообщение не отправлено')!==false,'bot-to-gateway connection failure');
$response=['ok'=>true,'data'=>['count'=>2]];
check(strpos(command('matrix sync'),'2')!==false,'sync');
$response=['ok'=>true,'data'=>['items'=>[['id'=>12,'name'=>'Room','room_id'=>'!room:example.org']]]];
check(strpos(command('matrix contacts'),'[12] Room')!==false,'list rooms');
$response=['ok'=>true,'data'=>['relay_enabled'=>true,'profile_relays'=>true]];
check(str_contains(command('matrix send 12 text'),'relay on'),'send activation reported');
check(command('matrix relay 12 off')==='matrix: relay [12] on','relay response');
check($calls[count($calls)-1]['payload']['enabled']===false,'relay off bool');
command('matrix relay 12');
check(!isset($calls[count($calls)-1]['payload']['enabled']),'relay toggle');
$response=['ok'=>true,'data'=>['relays'=>false]];
check(command('matrix relays off')==='matrix: global relays off','global off');
$count=count($calls); command('matrix relay 12 invalid'); command('matrix relays on extra');
check(count($calls)===$count,'reject bad relay flags');
$response=['ok'=>true,'data'=>['relays'=>true,'items'=>[['id'=>12,'name'=>'Room','enabled'=>1]]]];
check(str_contains(command('matrix relays'),'[12] Room — on'),'list relays');
$response=['ok'=>true,'data'=>['relay_error'=>'relay_not_configured']];
check(str_contains(command('matrix send 12 text'),'activation failed'),'send remains successful when relay unavailable');
echo "PASS: Matrix command parsing, VK scope, idempotency and error handling\n";
