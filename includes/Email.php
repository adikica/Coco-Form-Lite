<?php
// [doc] This file is part of the refactor-pack; logic preserved.

declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class Email {
    public function buildHeaders(string $fromEmail, string $replyTo = '', string $add = ''): array {
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $from = sanitize_email($fromEmail);
        if ($from && !str_contains($from, "\r") && !str_contains($from, "\n")) $headers[] = 'From: '.$from;
        $reply = sanitize_email($replyTo);
        if ($reply && !str_contains($reply, "\r") && !str_contains($reply, "\n")) $headers[] = 'Reply-To: '.$reply;
        $lines = preg_split('/\r\n|\r|\n/', (string)$add);
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line==='') continue;
            if (stripos($line,'bcc:')===0 || stripos($line,'cc:')===0) {
                [$k,$v] = array_pad(explode(':',$line,2),2,'');
                $k = trim($k); $list = array_filter(array_map('trim', explode(',',$v)));
                $valid = []; foreach ($list as $addr){ $addr = sanitize_email($addr); if ($addr) $valid[] = $addr; }
                if ($valid) $headers[] = $k.': '.implode(', ',$valid);
            }
        }
        return $headers;
    }
}
