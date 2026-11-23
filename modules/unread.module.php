<?php declare(strict_types=1);

function unreadDispatchCommand(string $text,int $fromId,int $groupId,string $baseUrl,string $token): ?string
{
    $tokens=bitrixTokenizeCommand($text);
    if (!$tokens || mb_strtolower($tokens[0],'UTF-8')!=='unread') return null;
    if ($baseUrl==='' || $token==='') return 'unread error: VKOMANDER_URL/VKOMANDER_TOKEN missing';
    $payload=['vk_from_id'=>$fromId,'vk_group_id'=>$groupId];
    $query=trim(implode(' ',array_slice($tokens,1)));
    if ($query!=='') $payload['query']=$query;
    $result=telethonApiRequest($baseUrl,$token,'unread_summary',$payload);
    if (empty($result['ok'])) return 'unread error: '.telethonFormatError($result);
    return unreadFormat($result['data'],'Непрочитанные · Telegram + Matrix');
}

function unreadFormat(array $data,string $heading): string
{
    $items=array_values(array_filter($data['items'] ?? [],static fn($r)=>is_array($r) && (int)($r['id'] ?? 0)>0 && (int)($r['unread_count'] ?? 0)>0));
    usort($items,static fn($a,$b)=>((int)$b['unread_count']<=>(int)$a['unread_count']) ?: ((int)$a['id']<=>(int)$b['id']));
    $errors=$data['errors'] ?? [];
    $lines=[$heading.':'];
    if (!$items && !$errors) $lines[]=trim((string)($data['query'] ?? ''))!=='' ? 'Нет непрочитанных сообщений по фильтру.' : 'Нет непрочитанных сообщений.';
    foreach ($items as $item) {
        $name=trim(preg_replace('/\s+/u',' ',(string)($item['name'] ?? '')) ?? '');
        if ($name==='') $name='Без названия';
        if (mb_strlen($name,'UTF-8')>24) $name=mb_substr($name,0,24,'UTF-8').'…';
        $lines[]='['.(int)$item['id'].'] '.$name.' — '.(int)$item['unread_count'];
    }
    foreach ($errors as $error) {
        $source=($error['messenger'] ?? '')==='telegram' ? 'Telegram' : 'Matrix';
        $lines[]=($error['error'] ?? '')==='unread_counts_pending' ? $source.': счётчики части комнат ещё восстанавливаются; повторите unread позже.' : $source.': не удалось получить непрочитанные ('.(string)($error['error'] ?? 'unread_failed').').';
    }
    return implode("\n",$lines);
}

function unreadIsCommand(string $text): bool
{
    $tokens=array_map(static fn($v)=>mb_strtolower($v,'UTF-8'),bitrixTokenizeCommand($text));
    return ($tokens[0] ?? '')==='unread' || (in_array($tokens[0] ?? '',['telethon','matrix'],true) && ($tokens[1] ?? '')==='unread');
}

// Preserve all rows when a summary exceeds VK's per-message text limit.
function unreadResponseParts(string $text,int $limit=3500): array
{
    $parts=[]; $part='';
    $length=static fn(string $v): int=>(int)(strlen(mb_convert_encoding($v,'UTF-16LE','UTF-8'))/2);
    foreach (explode("\n",$text) as $line) {
        while ($length($line)>$limit) {
            if ($part!=='') { $parts[]=$part; $part=''; }
            $take=max(1,(int)floor($limit/2));
            $parts[]=mb_substr($line,0,$take,'UTF-8'); $line=mb_substr($line,$take,null,'UTF-8');
        }
        if ($part!=='' && $length($part."\n".$line)>$limit) { $parts[]=$part; $part=''; }
        $part.=($part!=='' ? "\n" : '').$line;
    }
    if ($part!=='') $parts[]=$part;
    return $parts ?: [''];
}
