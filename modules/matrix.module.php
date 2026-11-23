<?php declare(strict_types=1);

require_once __DIR__ . '/unread.module.php';

function matrixUsage(): string
{
    return "matrix status\nmatrix unread [поиск]\nmatrix sync\nmatrix contacts [поиск]\nmatrix relay <contact_id> [on|off]\nmatrix relays [on|off]\nmatrix send <contact_id> <текст>\ncontact_id — номер контакта vkomander, комнаты загружаются командой matrix sync.";
}

function matrixDispatchCommand(string $text, int $fromId, int $groupId, string $eventKey, string $baseUrl, string $token): ?string
{
    $tokens = bitrixTokenizeCommand($text);
    if (!$tokens || mb_strtolower($tokens[0], 'UTF-8') !== 'matrix') return null;
    if ($baseUrl === '' || $token === '') return 'matrix error: VKOMANDER_URL/VKOMANDER_TOKEN missing';
    if ($fromId <= 0 || $groupId <= 0) return 'matrix error: VK user/group missing';
    $command = mb_strtolower($tokens[1] ?? '', 'UTF-8');
    $payload = ['messenger'=>'matrix','vk_from_id'=>$fromId,'vk_group_id'=>$groupId];
    if ($command === 'contacts' || $command === 'rooms') {
        $action = 'contacts_search';
        $payload['query'] = trim(implode(' ',array_slice($tokens,2)));
    } elseif ($command === 'unread') {
        $action='unread';
        $query=trim(implode(' ',array_slice($tokens,2)));
        if ($query!=='') $payload['query']=$query;
    } elseif ($command === 'status' || $command === 'sync') {
        if (count($tokens)!==2) return matrixUsage();
        $action = $command;
    } elseif ($command === 'relay' || $command === 'relays') {
        $flagIndex = $command === 'relay' ? 3 : 2;
        if ($command === 'relay') {
            if (!isset($tokens[2]) || !ctype_digit($tokens[2]) || (int)$tokens[2]<=0) return matrixUsage();
            $payload['contact_id']=(int)$tokens[2];
        }
        if (count($tokens)>$flagIndex+1) return matrixUsage();
        if (isset($tokens[$flagIndex])) {
            $flag=mb_strtolower($tokens[$flagIndex],'UTF-8');
            if (!in_array($flag,['on','off','true','false'],true)) return matrixUsage();
            $payload['enabled']=in_array($flag,['on','true'],true);
        }
        $action=$command==='relay' ? 'relay' : (isset($payload['enabled']) ? 'profile_relays' : 'relays_list');
    } elseif ($command === 'send') {
        if (!isset($tokens[2]) || !ctype_digit($tokens[2]) || (int)$tokens[2]<=0) return matrixUsage();
        $payload['contact_id'] = (int)$tokens[2];
        $payload['message'] = trim(implode(' ',array_slice($tokens,3)));
        if ($payload['message']==='') return 'matrix error: message required';
        // Repeated delivery of the same VK event uses the same Matrix transaction.
        $payload['transaction_id'] = 'vk-' . hash('sha256',$groupId.':'.$fromId.':'.$eventKey.':'.$payload['contact_id']);
        $action = 'send';
    } else return matrixUsage();
    $result = telethonApiRequest($baseUrl,$token,$action,$payload);
    if (empty($result['ok'])) {
        $error = telethonFormatError($result);
        $diagnostic = $result['data']['diagnostic'] ?? [];
        $details = [];
        if (!empty($diagnostic['http'])) $details[] = 'HTTP ' . (int)$diagnostic['http'];
        if (!empty($diagnostic['curl_errno'])) $details[] = 'cURL ' . (int)$diagnostic['curl_errno'];
        if (preg_match('/^[0-9a-f]{12}$/D', (string)($diagnostic['reference'] ?? ''))) $details[] = 'ref ' . $diagnostic['reference'];
        $suffix = $details ? ' (' . implode(', ',$details) . ')' : '';
        if ($error === 'matrix_connection_failed') return ($action==='send' ? 'matrix: соединение с my-matrix не установлено; сообщение не отправлено.' : 'matrix: соединение с my-matrix не установлено.') . $suffix;
        if (str_starts_with($error,'curl_error:') && ($result['request_sent'] ?? true) === false) return $action==='send' ? 'matrix: соединение с vkomander не установлено; сообщение не отправлено.' : 'matrix: соединение с vkomander не установлено.';
        if ($action === 'send' && ($error === 'send_result_unknown' || str_starts_with($error,'curl_error:'))) return 'matrix: результат запроса не подтверждён. Для отправки возможна доставка; проверьте комнату перед повтором.' . $suffix;
        return 'matrix error: ' . $error . $suffix;
    }
    $data = $result['data'];
    if ($action === 'unread') return unreadFormat($data,'Matrix · непрочитанные');
    if ($action === 'send') {
        $reply='matrix: sent to contact #' . $payload['contact_id'];
        if (!empty($data['relay_enabled'])) $reply.=', relay on';
        if (!empty($data['relay_error'])) $reply.=', relay activation failed: '.$data['relay_error'].'; use matrix relay '.$payload['contact_id'].' on';
        if (isset($data['profile_relays']) && !$data['profile_relays']) $reply.='; global relays off — use matrix relays on';
        return $reply;
    }
    if ($action === 'relay') return 'matrix: relay ['.$payload['contact_id'].'] '.(!empty($data['relay_enabled']) ? 'on' : 'off');
    if ($action === 'profile_relays') return 'matrix: global relays '.(!empty($data['relays']) ? 'on' : 'off');
    if ($action === 'relays_list') {
        $lines=['matrix relays (global '.(!empty($data['relays']) ? 'on' : 'off').'):'];
        foreach ($data['items'] ?? [] as $c) $lines[]='['.$c['id'].'] '.$c['name'].' — '.(!empty($c['enabled']) ? 'on' : 'off');
        return implode("\n",$lines);
    }
    if ($action === 'sync') return 'matrix: комнат синхронизировано: ' . (int)($data['count'] ?? 0);
    if ($action === 'status') return 'matrix: ' . (empty($data['logged_in']) ? 'вход не выполнен' : (empty($data['sync_ready']) ? 'ожидание синхронизации' : 'подключён, синхронизация работает'));
    $lines = ['matrix contacts:'];
    foreach ($data['items'] ?? [] as $contact) $lines[] = '[' . $contact['id'] . '] ' . $contact['name'] . ' — ' . $contact['room_id'];
    return count($lines)===1 ? 'matrix contacts: пусто; выполните matrix sync' : implode("\n",$lines);
}
