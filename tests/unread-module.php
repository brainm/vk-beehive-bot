<?php declare(strict_types=1);
require __DIR__.'/../modules/bitrix.module.php';
// Load the real parser while replacing its HTTP transport with the stub below.
$telegramSource=file_get_contents(__DIR__.'/../modules/telethon.module.php');
$telegramSource=str_replace('function telethonApiRequest(', 'function unusedUnreadHttpRequest(', $telegramSource);
$telegramSource=str_replace("require_once __DIR__ . '/unread.module.php';",'', $telegramSource);
eval(substr($telegramSource,5));
require __DIR__.'/../modules/matrix.module.php';
$calls=[]; $response=['ok'=>true,'data'=>['items'=>[
 ['id'=>3,'name'=>'АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧ','unread_count'=>3],
 ['id'=>2,'name'=>'Очень длинное название Telegram канала','unread_count'=>27],
 ['id'=>1,'name'=>"Комната\nMatrix",'unread_count'=>10],
 ['id'=>4,'name'=>'Read','unread_count'=>0],
]]];
function telethonApiRequest(string $base,string $token,string $action,array $payload): array { global $calls,$response; $calls[]=[$action,$payload]; return $response; }
function check(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); }
$reply=unreadDispatchCommand('unread',1001,1,'https://example.org','token');
$lines=explode("\n",$reply);
check(str_starts_with($lines[1],'[2] ') && str_starts_with($lines[2],'[1] ') && str_starts_with($lines[3],'[3] '),'numeric descending order');
check(str_contains($lines[1],mb_substr('Очень длинное название Telegram канала',0,24,'UTF-8').'… — 27'),'24 Unicode characters then ellipsis');
check($lines[3]==='[3] АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧ — 3','24 characters are not truncated');
check(count($lines)===4 && str_contains($lines[2],'Комната Matrix'),'hide read items and normalize newlines');
check($calls[0]===['unread_summary',['vk_from_id'=>1001,'vk_group_id'=>1]],'combined summary uses VK binding scope');
check(unreadDispatchCommand('matrix unread',1001,1,'url','token')===null,'bare command only');
telethonDispatchCommand('telethon unread',1001,[1001=>7],'url','token');
check(end($calls)===['unread',['telethon_id'=>7,'vk_from_id'=>1001]],'Telegram unread scope');
matrixDispatchCommand('matrix unread',1001,1,'event','url','token');
check(end($calls)===['unread',['messenger'=>'matrix','vk_from_id'=>1001,'vk_group_id'=>1]],'Matrix unread scope');
unreadDispatchCommand('unread Рабочая группа',1001,1,'url','token');
check(end($calls)===['unread_summary',['vk_from_id'=>1001,'vk_group_id'=>1,'query'=>'Рабочая группа']],'combined filter forwarded to vkomander');
matrixDispatchCommand('matrix unread "Комната поддержки"',1001,1,'event','url','token');
check(end($calls)===['unread',['messenger'=>'matrix','vk_from_id'=>1001,'vk_group_id'=>1,'query'=>'Комната поддержки']],'Matrix filter handles quotes');
telethonDispatchCommand('telethon unread рабочий канал',1001,[1001=>7],'url','token');
check(end($calls)===['unread',['telethon_id'=>7,'vk_from_id'=>1001,'query'=>'рабочий канал']],'Telegram filter handles multiple words');
check(str_contains(unreadFormat(['items'=>[],'query'=>'missing'],'Unread'),'по фильтру'),'filtered empty state');
check(unreadIsCommand('unread Рабочая группа') && unreadIsCommand('matrix unread поддержка') && unreadIsCommand('telethon unread канал'),'filtered responses are split when long');
check(str_contains(unreadFormat(['items'=>[]],'Unread'),'Нет непрочитанных'),'empty summary');
$partial=unreadFormat(['items'=>[],'errors'=>[['messenger'=>'matrix','error'=>'sync_not_ready']]],'Unread');
check(!str_contains($partial,'Нет непрочитанных') && str_contains($partial,'не удалось получить'),'failed source must not appear as zero');
check(unreadIsCommand('unread') && unreadIsCommand('MATRIX UNREAD') && !unreadIsCommand('matrix send 1 unread'),'identify summary responses only');
$rows=[]; for ($n=0;$n<250;$n++) $rows[]='['.$n.'] '.str_repeat('Я',24).'… — 100';
$text=implode("\n",$rows); $parts=unreadResponseParts($text);
check(count($parts)>1 && implode("\n",$parts)===$text,'split long summaries without losing rows');
foreach ($parts as $part) check(mb_strlen($part,'UTF-8')<=3500,'VK length bound');
$emoji=unreadResponseParts(implode("\n",array_fill(0,250,str_repeat('😀',24).' — 50')));
foreach ($emoji as $part) check(strlen(mb_convert_encoding($part,'UTF-16LE','UTF-8'))/2<=3500,'emoji-safe VK length bound');
$pending=unreadFormat(['items'=>[],'errors'=>[['messenger'=>'matrix','error'=>'unread_counts_pending']]],'Unread');
check(str_contains($pending,'восстанавливаются') && !str_contains($pending,'Нет непрочитанных'),'incomplete Matrix counts are explicit');
echo "PASS: combined/Telegram/Matrix unread, scope, Unicode truncation, sorting, partial errors and splitting\n";
